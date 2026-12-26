<?php

namespace App\Http\Controllers;

use App\Http\Responses\ApiResponse;
use App\Models\Shop;
use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ChatController
{
    public function __construct(private ProductCatalog $catalog) {}

    private function actor(): User
    {
        $user = request()->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function threads(): Builder
    {
        return DB::table('conversations as c')->join('shops as s', 's.id', '=', 'c.shop_id')
            ->join('users as u', 'u.id', '=', 'c.customer_id');
    }

    private function participant(string $conversation): stdClass
    {
        $row = $this->threads()->where('c.id', $conversation)->firstOrFail(['c.*', 's.owner_user_id']);
        $customer = $this->actor()->id === (int) $row->customer_id && $this->actor()->hasRole('CUSTOMER');
        $owner = $this->actor()->id === (int) $row->owner_user_id && $this->actor()->hasRole('SHOP_OWNER');
        abort_unless($customer || $owner, 404);

        return $row;
    }

    public function customer(Request $request): JsonResponse
    {
        return $this->listing($request, false);
    }

    public function owner(Request $request): JsonResponse
    {
        return $this->listing($request, true);
    }

    private function listing(Request $request, bool $owner): JsonResponse
    {
        $request->validate(['page' => 'sometimes|integer|min:1']);
        $query = $this->threads()->where($owner ? 's.owner_user_id' : 'c.customer_id', $this->actor()->id)
            ->select('c.id', 'c.shop_id', 'c.last_message_at', $owner ? 'u.name as name' : 's.shop_name as name')
            ->selectSub(DB::table('messages')->selectRaw('count(*)')->whereColumn('conversation_id', 'c.id')
                ->where('sender_id', '<>', $this->actor()->id)->where('is_read', false), 'unread')
            ->orderByRaw('coalesce(c.last_message_at,c.created_at) desc')->orderByDesc('c.id');

        return ApiResponse::success('Danh sách hội thoại.', $query->paginate(25));
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['shopId' => 'required|uuid']);
        $id = DB::transaction(function () use ($data) {
            $shop = Shop::query()->openForSales()->whereKey($data['shopId'])->lockForUpdate()->firstOrFail();
            abort_if($shop->owner_user_id === $this->actor()->id, 403);
            $pair = ['customer_id' => $this->actor()->id, 'shop_id' => $shop->id];
            $existing = DB::table('conversations')->where($pair)->value('id');
            if ($existing !== null) {
                return $existing;
            }
            $id = (string) Str::uuid();
            DB::table('conversations')->insert($pair + ['id' => $id, 'created_at' => now()]);

            return $id;
        });

        return ApiResponse::success('Đã mở hội thoại.', ['id' => $id]);
    }

    private const PAGE_SIZE = 50;

    public function messages(Request $request, string $conversation): JsonResponse
    {
        $this->participant($conversation);
        $data = $request->validate(['before' => 'sometimes|integer|min:1']);
        $rows = DB::table('messages')->where('conversation_id', $conversation)
            ->when(isset($data['before']), fn (Builder $q) => $q->where('sequence', '<', $data['before']))
            ->orderByDesc('sequence')->limit(self::PAGE_SIZE + 1)->get();
        $page = $rows->take(self::PAGE_SIZE)->reverse()->values();
        $products = $page->where('message_type', 'PRODUCT')->pluck('content');
        $visible = $products->isEmpty() ? collect() : $this->catalog->listed()->whereIn('products.id', $products)
            ->get(['products.id', 'products.name', 'products.slug'])->keyBy('id');
        $items = $page->map(function (stdClass $row) use ($visible, $conversation) {
            return [
                'id' => $row->id, 'sequence' => $row->sequence, 'type' => $row->message_type,
                'mine' => (int) $row->sender_id === $this->actor()->id, 'read' => (bool) $row->is_read, 'createdAt' => $row->created_at,
                'text' => $row->message_type === 'TEXT' ? $row->content : null,
                'product' => $row->message_type === 'PRODUCT' ? $visible->get($row->content) : null,
                'file' => in_array($row->message_type, ['IMAGE', 'VIDEO'], true) ? route('chat.file', [$conversation, $row->id], false) : null,
            ];
        });

        return ApiResponse::success('Tin nhắn.', ['items' => $items, 'more' => $rows->count() > self::PAGE_SIZE]);
    }

    public function read(Request $request, string $conversation): JsonResponse
    {
        $this->participant($conversation);
        $data = $request->validate(['through' => 'required|uuid']);
        $messages = DB::table('messages')->where('conversation_id', $conversation);
        $last = (clone $messages)->where('id', $data['through'])->firstOrFail();
        // A page only contains messages ending at the displayed watermark.
        $ids = (clone $messages)->where('sequence', '<=', $last->sequence)
            ->orderByDesc('sequence')->limit(self::PAGE_SIZE)->pluck('id');
        $messages->whereIn('id', $ids)->where('sender_id', '<>', $this->actor()->id)
            ->where('is_read', false)->update(['is_read' => true]);

        return ApiResponse::success('Đã đọc tin nhắn.');
    }

    public function send(Request $request, string $conversation): JsonResponse
    {
        $thread = $this->participant($conversation);
        $data = $request->validate(['type' => 'required|in:TEXT,PRODUCT', 'content' => 'required|string|max:2000', 'clientId' => 'nullable|uuid']);
        $content = $data['content'];
        if ($data['type'] === 'PRODUCT') {
            $product = $this->catalog->listed()->where('products.shop_id', $thread->shop_id)
                ->where('products.slug', basename((string) parse_url($content, PHP_URL_PATH)))->first(['products.id']);
            if (! $product) {
                throw ValidationException::withMessages(['content' => 'Hãy nhập liên kết sản phẩm đang bán của cửa hàng này.']);
            }
            $content = $product->id;
        }

        return $this->record($thread, $data['type'], $content, $data['clientId'] ?? null);
    }

    public function upload(Request $request, string $conversation): JsonResponse
    {
        $thread = $this->participant($conversation);
        $data = $request->validate(['file' => 'required|file|mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm|max:10240', 'clientId' => 'nullable|uuid']);
        $file = $request->file('file');
        $type = str_starts_with((string) $file->getMimeType(), 'image/') ? 'IMAGE' : 'VIDEO';
        if ($type === 'IMAGE') {
            $request->validate(['file' => 'image|dimensions:max_width=8192,max_height=8192']);
        }
        $path = $file->store('chat', 'local');
        abort_if($path === false, 500);
        try {
            $result = $this->record($thread, $type, $path, $data['clientId'] ?? null);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        if ($result->getStatusCode() !== 201) {
            Storage::disk('local')->delete($path);
        }

        return $result;
    }

    private function record(stdClass $thread, string $type, string $content, ?string $clientId): JsonResponse
    {
        return DB::transaction(function () use ($thread, $type, $content, $clientId) {
            $shop = Shop::query()->openForSales()->whereKey($thread->shop_id)->lockForUpdate()->first();
            abort_unless($shop !== null, 403);
            $this->participant($thread->id);
            $key = ['conversation_id' => $thread->id, 'sender_id' => $this->actor()->id, 'client_id' => $clientId];
            if ($clientId !== null && ($existing = DB::table('messages')->where($key)->value('id'))) {
                return ApiResponse::success('Tin nhắn đã gửi.', ['id' => $existing]);
            }
            $id = (string) Str::uuid();
            $now = now();
            DB::table('messages')->insert($key + ['id' => $id, 'content' => $content, 'message_type' => $type, 'created_at' => $now]);
            DB::table('conversations')->where('id', $thread->id)->update(['last_message_at' => $now]);

            return ApiResponse::success('Đã gửi tin nhắn.', ['id' => $id], 201);
        }, 3);
    }

    public function file(string $conversation, string $message): BinaryFileResponse
    {
        $this->participant($conversation);
        $row = DB::table('messages')->where('conversation_id', $conversation)->where('id', $message)
            ->whereIn('message_type', ['IMAGE', 'VIDEO'])->firstOrFail();
        $disk = Storage::disk('local');
        abort_unless($disk->exists($row->content), 404);

        return response()->file($disk->path($row->content), [
            'Content-Type' => $disk->mimeType($row->content), 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ])->setPrivate();
    }
}
