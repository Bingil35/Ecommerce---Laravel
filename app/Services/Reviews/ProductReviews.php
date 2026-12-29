<?php

namespace App\Services\Reviews;

use App\Enums\OrderStatus;
use App\Models\Shop;
use App\Models\User;
use App\Services\Admin\ModerationNotifications;
use App\Services\Catalog\ProductCatalog;
use App\Services\Orders\Checkout;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Đánh giá sản phẩm (SCRUM-98): khách đánh giá sản phẩm đã nhận, thích/bỏ thích đánh giá, chủ shop trả lời.
 *
 * - Chỉ đánh giá được dòng hàng của đơn con đã giao, mỗi biến thể trong mỗi đơn con một lần.
 * - Điểm trung bình và số lượt đánh giá của sản phẩm và shop được tính lại ngay trong cùng transaction.
 * - Thông báo cho chủ shop khi có đánh giá mới và cho khách khi shop trả lời (bảng notifications dùng chung).
 */
class ProductReviews
{
    public const PER_PAGE = 10;

    public const SORTS = ['newest', 'helpful'];

    public const SHOP_FILTERS = ['unreplied', 'replied'];

    /** Loại tham chiếu trong bảng notifications; reference_id là mã đánh giá. */
    public const NOTIFICATION_TYPE = 'REVIEW';

    public function __construct(
        private readonly ProductCatalog $catalog,
        private readonly ModerationNotifications $notifications,
    ) {}

    /**
     * Đánh giá công khai của một sản phẩm đang bán: tổng quan theo số sao và một trang đánh giá.
     *
     * @return array{summary: array{average: string, count: int, distribution: list<array{rating: int, count: int}>}, items: list<array<string, mixed>>, pagination: array{page: int, perPage: int, total: int, lastPage: int}}
     */
    public function forProduct(string $slug, ?int $rating, string $sort, int $page): array
    {
        $productId = $this->catalog->listed()->where('products.slug', $slug)->value('products.id');
        abort_if($productId === null, 404, 'Không tìm thấy sản phẩm.');

        $counts = DB::table('productreviews')->where('status', 'APPROVED')->where('product_id', $productId)
            ->groupBy('rating')->selectRaw('rating, count(*) as total')->pluck('total', 'rating');
        $distribution = [];
        $count = 0;
        $points = 0;
        foreach ([5, 4, 3, 2, 1] as $star) {
            $stars = (int) ($counts[$star] ?? 0);
            $distribution[] = ['rating' => $star, 'count' => $stars];
            $count += $stars;
            $points += $star * $stars;
        }

        $query = $this->reviews()->where('r.product_id', $productId)
            ->when($rating !== null, fn (Builder $q) => $q->where('r.rating', $rating));

        return [
            'summary' => ['average' => $this->average($count === 0 ? 0 : $points / $count), 'count' => $count, 'distribution' => $distribution],
            ...$this->page($query, $sort, $page, fn (stdClass $row) => $this->item($row)),
        ];
    }

    /**
     * Những đánh giá (trong danh sách cho trước) mà khách đang thích, để hiện đúng trạng thái nút thích.
     *
     * @param  list<string>  $reviewIds
     * @return list<string>
     */
    public function likedIds(User $user, array $reviewIds): array
    {
        return array_values(DB::table('productreviewlikes')->where('user_id', $user->id)->whereIn('review_id', $reviewIds)
            ->pluck('review_id')->map(fn ($id) => (string) $id)->all());
    }

    /**
     * Khách đánh giá một sản phẩm đã mua và đã nhận.
     *
     * @return array<string, mixed>
     */
    public function create(User $user, string $suborderId, string $variantId, int $rating, ?string $content): array
    {
        $target = $this->ratingTarget($variantId);
        $reviewId = DB::transaction(function () use ($user, $target, $suborderId, $variantId, $rating, $content): string {
            if (DB::getDriverName() === 'sqlite') {
                Checkout::lockBuyer($user->id);
            }
            // Khóa cả hai tài khoản được tham chiếu trước shop, kể cả khi khách đang xóa tài khoản.
            $this->lockReviewUsers([$user->id, $target?->owner_user_id]);
            $this->lockForReview($target, $variantId);

            $line = DB::table('orderdetails as d')
                ->join('suborders as s', 's.id', '=', 'd.suborder_id')
                ->join('orders as o', 'o.id', '=', 's.order_id')
                ->leftJoin('product_variants as v', 'v.id', '=', 'd.variant_id')
                ->leftJoin('products as p', 'p.id', '=', 'v.product_id')
                ->leftJoin('shops as sh', 'sh.id', '=', 'p.shop_id')
                ->where('d.suborder_id', $suborderId)->where('d.variant_id', $variantId)->where('o.user_id', $user->id)
                ->first(['s.status', 'v.product_id', 'p.shop_id', 'd.product_name', 'sh.owner_user_id']);
            abort_if($line === null, 404, 'Không tìm thấy sản phẩm này trong đơn hàng của bạn.');

            if ($line->status !== OrderStatus::Delivered->value) {
                throw ValidationException::withMessages(['suborderId' => 'Bạn chỉ có thể đánh giá sau khi đã nhận hàng.']);
            }
            if ($line->product_id === null) {
                throw ValidationException::withMessages(['variantId' => 'Sản phẩm này không còn được bán nên không thể đánh giá.']);
            }
            $id = (string) Str::uuid();
            $now = now();
            try {
                DB::table('productreviews')->insert([
                    'id' => $id, 'rating' => $rating, 'product_id' => $line->product_id, 'variant_id' => $variantId,
                    'user_id' => $user->id, 'suborder_id' => $suborderId, 'status' => 'PENDING', 'content' => $content, 'created_at' => $now, 'updated_at' => $now,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['variantId' => 'Bạn đã đánh giá sản phẩm này trong đơn hàng này.']);
            }
            $this->refreshRatings((string) $line->product_id, $line->shop_id === null ? null : (string) $line->shop_id);

            if ($line->owner_user_id !== null) {
                $this->notifications->send((int) $line->owner_user_id, self::NOTIFICATION_TYPE, $id,
                    "Đánh giá mới $rating sao cho {$line->product_name}",
                    $content === null ? 'Khách chỉ chấm điểm, không viết nhận xét.' : Str::limit($content, 200));
            }

            return $id;
        }, 5);

        return $this->item($this->reviews(false)->where('r.id', $reviewId)->sole());
    }

    /**
     * Thích một đánh giá. Gọi lại nhiều lần vẫn chỉ tính một lượt.
     *
     * @return array{liked: bool, likes: int}
     */
    public function like(User $user, string $reviewId): array
    {
        $review = $this->visibleReview($reviewId);
        if ((int) $review->user_id === $user->id) {
            throw ValidationException::withMessages(['review' => 'Bạn không thể thích đánh giá của chính mình.']);
        }

        DB::table('productreviewlikes')->insertOrIgnore([
            'id' => (string) Str::uuid(), 'review_id' => $reviewId, 'user_id' => $user->id, 'created_at' => now(),
        ]);

        return $this->likeState($user, $reviewId);
    }

    /**
     * Bỏ thích một đánh giá. Gọi lại khi chưa thích cũng không lỗi.
     *
     * @return array{liked: bool, likes: int}
     */
    public function unlike(User $user, string $reviewId): array
    {
        $this->visibleReview($reviewId);
        DB::table('productreviewlikes')->where('review_id', $reviewId)->where('user_id', $user->id)->delete();

        return $this->likeState($user, $reviewId);
    }

    /**
     * Đánh giá sản phẩm của shop cho trang quản lý: lọc chưa/đã trả lời và theo số sao.
     *
     * @return array{summary: array{average: string, count: int, unreplied: int}, items: list<array<string, mixed>>, pagination: array{page: int, perPage: int, total: int, lastPage: int}}
     */
    public function forShop(Shop $shop, ?string $filter, ?int $rating, int $page): array
    {
        $all = DB::table('productreviews as r')->where('r.status', 'APPROVED')->join('products as p', 'p.id', '=', 'r.product_id')->where('p.shop_id', $shop->id);
        $stats = (clone $all)->selectRaw('count(*) as total, avg(r.rating) as average')->first();
        $unreplied = (clone $all)->whereNotExists(fn (Builder $q) => $q->from('reviewreplies as x')->whereColumn('x.review_id', 'r.id'))->count();

        $query = $this->shopReviews($shop)
            ->when($filter === 'unreplied', fn (Builder $q) => $q->whereNull('rr.id'))
            ->when($filter === 'replied', fn (Builder $q) => $q->whereNotNull('rr.id'))
            ->when($rating !== null, fn (Builder $q) => $q->where('r.rating', $rating));

        return [
            'summary' => ['average' => $this->average((float) ($stats->average ?? 0)), 'count' => (int) ($stats->total ?? 0), 'unreplied' => $unreplied],
            ...$this->page($query, 'newest', $page, fn (stdClass $row) => $this->shopItem($row)),
        ];
    }

    /**
     * Chủ shop trả lời một đánh giá sản phẩm của shop mình (mỗi đánh giá một lần) và báo cho khách.
     *
     * @return array<string, mixed>
     */
    public function reply(Shop $shop, string $reviewId, string $content): array
    {
        abort_unless(Str::isUuid($reviewId), 404, 'Không tìm thấy đánh giá của shop.');
        $reviewQuery = DB::table('productreviews as r')->where('r.status', 'APPROVED')->join('products as p', 'p.id', '=', 'r.product_id')
            ->where('r.id', $reviewId)->where('p.shop_id', $shop->id);
        $target = (clone $reviewQuery)->first(['r.user_id']);
        abort_if($target === null, 404, 'Không tìm thấy đánh giá của shop.');

        DB::transaction(function () use ($shop, $reviewId, $content, $reviewQuery, $target): void {
            $this->lockReviewUsers([$target->user_id]);
            DB::table('shops')->where('id', $shop->id)->lockForUpdate()->first(['id']);
            $review = (clone $reviewQuery)->lockForUpdate()->first(['r.user_id', 'p.name']);
            abort_if($review === null, 404, 'Không tìm thấy đánh giá của shop.');

            $replied = fn () => ValidationException::withMessages(['content' => 'Đánh giá này đã được trả lời.']);
            if (DB::table('reviewreplies')->where('review_id', $reviewId)->exists()) {
                throw $replied();
            }
            try {
                DB::table('reviewreplies')->insert([
                    'id' => (string) Str::uuid(), 'review_id' => $reviewId, 'shop_id' => $shop->id, 'content' => $content, 'created_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw $replied();
            }

            if ($review->user_id !== null) {
                $this->notifications->send((int) $review->user_id, self::NOTIFICATION_TYPE, $reviewId,
                    "{$shop->shop_name} đã trả lời đánh giá của bạn", "Sản phẩm {$review->name}: ".Str::limit($content, 200));
            }
        }, 5);

        return $this->shopItem($this->shopReviews($shop)->where('r.id', $reviewId)->sole());
    }

    /**
     * Thông báo đánh giá gần nhất của một người: khách thấy shop đã trả lời đánh giá của mình, chủ shop (truyền $shop) thấy
     * đánh giá mới của shop. Cùng bảng notifications nên trung tâm thông báo (SCRUM-102) cũng đọc được các dòng này.
     *
     * @return list<array{id: string, title: string, content: string, createdAt: string|null, product: array{name: string, slug: string|null}}>
     */
    public function recentNotifications(User $user, ?Shop $shop = null, int $limit = 5): array
    {
        $rows = DB::table('notifications as n')->join('productreviews as r', 'r.id', '=', 'n.reference_id')
            ->join('products as p', 'p.id', '=', 'r.product_id')
            ->leftJoin('notification_sequences as seq', 'seq.notification_id', '=', 'n.id')
            ->where('n.reference_type', self::NOTIFICATION_TYPE)->where('n.user_id', $user->id)
            ->when($shop === null,
                fn (Builder $q) => $q->where('r.user_id', $user->id),
                fn (Builder $q) => $q->where('p.shop_id', $shop?->id))
            ->orderByDesc('n.created_at')->orderByRaw('COALESCE(seq.id, 0) DESC')->orderByDesc('n.id')->limit($limit)
            ->get(['n.id', 'n.title', 'n.content', 'n.created_at', 'p.id as product_id', 'p.name as product_name', 'p.slug']);
        $listed = $this->catalog->listed()->whereIn('products.id', $rows->pluck('product_id'))->pluck('products.id')
            ->map(fn (mixed $id) => (string) $id)->all();

        return array_values($rows->map(fn (stdClass $row) => [
            'id' => (string) $row->id,
            'title' => (string) $row->title,
            'content' => (string) $row->content,
            'createdAt' => $this->time($row->created_at),
            // Chỉ dẫn tới trang sản phẩm khi sản phẩm còn hiện trên storefront.
            'product' => [
                'name' => (string) $row->product_name,
                'slug' => in_array((string) $row->product_id, $listed, true) ? (string) $row->slug : null,
            ],
        ])->all());
    }

    /** Che tên người đánh giá: "Nguyễn Văn An" → "N***n". */
    public static function maskName(?string $name): string
    {
        $name = trim((string) $name);
        $length = mb_strlen($name);
        if ($length === 0) {
            return 'Khách hàng';
        }

        return mb_substr($name, 0, 1).'***'.($length > 2 ? mb_substr($name, -1) : '');
    }

    /** Đánh giá kèm người viết, phân loại đã mua (lưu lúc đặt), phản hồi của shop và số lượt thích. */
    private function reviews(bool $approvedOnly = true): Builder
    {
        return DB::table('productreviews as r')->when($approvedOnly, fn (Builder $query) => $query->where('r.status', 'APPROVED'))
            ->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->leftJoin('orderdetails as d', fn (JoinClause $join) => $join->on('d.suborder_id', '=', 'r.suborder_id')->on('d.variant_id', '=', 'r.variant_id'))
            ->leftJoin('reviewreplies as rr', 'rr.review_id', '=', 'r.id')
            ->leftJoin('shops as s', 's.id', '=', 'rr.shop_id')
            ->select([
                'r.id', 'r.rating', 'r.content', 'r.created_at', 'r.user_id', 'u.name as author_name', 'd.variant_options',
                'rr.content as reply_content', 'rr.created_at as replied_at', 's.shop_name as reply_shop',
            ])
            ->selectSub(fn (Builder $q) => $q->from('productreviewlikes as l')->whereColumn('l.review_id', 'r.id')->selectRaw('count(*)'), 'likes');
    }

    private function shopReviews(Shop $shop): Builder
    {
        return $this->reviews()->join('products as p', 'p.id', '=', 'r.product_id')->where('p.shop_id', $shop->id)
            ->addSelect(['p.name as product_name', 'p.slug as product_slug']);
    }

    /**
     * @param  callable(stdClass): array<string, mixed>  $map
     * @return array{items: list<array<string, mixed>>, pagination: array{page: int, perPage: int, total: int, lastPage: int}}
     */
    private function page(Builder $query, string $sort, int $page, callable $map): array
    {
        $total = (clone $query)->count();
        $rows = $query->when($sort === 'helpful', fn (Builder $q) => $q->orderByDesc('likes'))
            ->orderByDesc('r.created_at')->orderByDesc('r.id')->forPage($page, self::PER_PAGE)->get();

        return [
            'items' => array_values($rows->map(fn (stdClass $row) => $map($row))->all()),
            'pagination' => ['page' => $page, 'perPage' => self::PER_PAGE, 'total' => $total, 'lastPage' => max(1, (int) ceil($total / self::PER_PAGE))],
        ];
    }

    /** @return array<string, mixed> */
    private function item(stdClass $row): array
    {
        return [
            'id' => (string) $row->id,
            'rating' => (int) $row->rating,
            'content' => is_string($row->content) ? $row->content : null,
            'createdAt' => $this->time($row->created_at),
            'author' => $row->user_id === null ? 'Người dùng đã xóa' : self::maskName(is_string($row->author_name) ? $row->author_name : null),
            'variant' => $this->variantLabel($row->variant_options),
            'likes' => (int) $row->likes,
            'reply' => $row->reply_content === null ? null : [
                'content' => (string) $row->reply_content,
                'createdAt' => $this->time($row->replied_at),
                'shopName' => is_string($row->reply_shop) ? $row->reply_shop : null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function shopItem(stdClass $row): array
    {
        return [...$this->item($row), 'product' => ['name' => (string) $row->product_name, 'slug' => (string) $row->product_slug]];
    }

    /** Đánh giá của sản phẩm còn bán công khai; đánh giá của sản phẩm đã ẩn không thích được. */
    private function visibleReview(string $reviewId): stdClass
    {
        $review = ! Str::isUuid($reviewId) ? null : DB::table('productreviews')->where('status', 'APPROVED')->where('id', $reviewId)->first(['id', 'user_id', 'product_id']);
        abort_if($review === null || $review->product_id === null || ! $this->catalog->visible((string) $review->product_id), 404, 'Không tìm thấy đánh giá.');

        return $review;
    }

    /** @return array{liked: bool, likes: int} */
    private function likeState(User $user, string $reviewId): array
    {
        $likes = DB::table('productreviewlikes')->where('review_id', $reviewId);

        return ['liked' => (clone $likes)->where('user_id', $user->id)->exists(), 'likes' => $likes->count()];
    }

    /**
     * Xác định các dòng cần khóa trước khi mở giao dịch. Dữ liệu để kiểm tra và tính điểm được đọc lại sau khi đã khóa.
     */
    private function ratingTarget(string $variantId): ?stdClass
    {
        return DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('shops as sh', 'sh.id', '=', 'p.shop_id')
            ->where('v.id', $variantId)->first(['v.product_id', 'p.shop_id', 'sh.owner_user_id']);
    }

    /**
     * Khóa chia sẻ trước shop để ghi khóa ngoại không chờ giao dịch quản trị, nhập danh mục hoặc xóa tài khoản.
     * Các luồng đánh giá vẫn dùng khóa chia sẻ tương thích với nhau; ràng buộc duy nhất ngăn gửi trùng.
     *
     * @param  list<int|null>  $ids
     */
    private function lockReviewUsers(array $ids): void
    {
        $ids = array_filter($ids, fn (?int $id) => $id !== null);
        if ($ids !== []) {
            DB::table('users')->whereIn('id', $ids)->orderBy('id')->sharedLock()->get(['id']);
        }
    }

    /**
     * Giữ thứ tự shop -> sản phẩm -> biến thể giống luồng lưu sản phẩm.
     * Trên MySQL, câu đọc thường đầu tiên phải diễn ra sau khóa shop để tính điểm từ dữ liệu mới nhất.
     */
    private function lockForReview(?stdClass $target, string $variantId): void
    {
        if ($target === null) {
            return;
        }
        if ($target->shop_id !== null) {
            $shop = DB::table('shops')->where('id', $target->shop_id)->lockForUpdate()->first(['owner_user_id']);
            abort_if($shop?->owner_user_id !== null && $shop->owner_user_id !== $target->owner_user_id, 409,
                'Chủ cửa hàng đã thay đổi. Vui lòng thử lại.');
        }
        DB::table('products')->where('id', $target->product_id)->lockForUpdate()->first(['id']);
        DB::table('product_variants')->where('id', $variantId)->lockForUpdate()->first(['id']);
    }

    /** Tính lại điểm trung bình và số lượt đánh giá đã lưu sẵn ở sản phẩm và shop. */
    public function refreshRatings(string $productId, ?string $shopId): void
    {
        $product = DB::table('productreviews')->where('status', 'APPROVED')->where('product_id', $productId)->selectRaw('count(*) as total, avg(rating) as average')->first();
        DB::table('products')->where('id', $productId)->update([
            'rating_average' => round((float) ($product->average ?? 0), 2), 'rating_count' => (int) ($product->total ?? 0),
        ]);

        if ($shopId !== null) {
            $shop = DB::table('productreviews as r')->where('r.status', 'APPROVED')->join('products as p', 'p.id', '=', 'r.product_id')->where('p.shop_id', $shopId)
                ->selectRaw('count(*) as total, avg(r.rating) as average')->first();
            DB::table('shops')->where('id', $shopId)->update([
                'rating_average' => round((float) ($shop->average ?? 0), 2), 'rating_count' => (int) ($shop->total ?? 0),
            ]);
        }
    }

    /** Phân loại đã mua, lấy từ lúc đặt hàng: "Màu: Đỏ, Size: S". Đơn cũ không lưu phân loại thì để trống. */
    private function variantLabel(mixed $options): ?string
    {
        $decoded = is_string($options) ? json_decode($options, true) : null;
        if (! is_array($decoded)) {
            return null;
        }

        $parts = [];
        foreach ($decoded as $option) {
            if (is_array($option) && is_string($option['name'] ?? null) && is_string($option['value'] ?? null)) {
                $parts[] = "{$option['name']}: {$option['value']}";
            }
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    private function average(float $value): string
    {
        return number_format(round($value, 2), 2, '.', '');
    }

    private function time(mixed $value): ?string
    {
        return $value === null ? null : (string) Carbon::parse((string) $value)->toIso8601String();
    }
}
