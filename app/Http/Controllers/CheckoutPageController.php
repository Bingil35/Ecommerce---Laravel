<?php

namespace App\Http\Controllers;

use App\Http\Requests\Checkout\CheckoutRequest;
use App\Http\Resources\CustomerAddressResource;
use App\Models\User;
use App\Services\Checkout\Checkout;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trang thanh toán và trang đặt hàng thành công (SCRUM-92). Dùng giao diện storefront nên luôn sáng.
 */
class CheckoutPageController extends Controller
{
    /**
     * Khóa cache giữ các lựa chọn thanh toán của một tài khoản: mỗi lần bấm "Mua hàng" một mã riêng, nên mỗi tab giữ lựa chọn
     * của mình. Không để trong session: Laravel ghi lại cả session cuối mỗi request, nên hai request chạy cùng lúc sẽ ghi đè nhau.
     */
    public const SELECTIONS = 'checkout-selections:';

    /** Chỉ giữ bấy nhiêu lựa chọn gần nhất (mỗi lựa chọn tối đa 200 dòng), trong ngần ấy giờ. */
    public const MAX_SELECTIONS = 10;

    private const SELECTION_HOURS = 24;

    public function __construct(private readonly Checkout $checkout) {}

    /**
     * Trang giỏ gửi các dòng đã chọn (tối đa 200) bằng POST rồi mở trang thanh toán.
     * Không đưa danh sách lên URL: 200 mã dòng dài gần 10.000 ký tự, vượt giới hạn URL mặc định của Apache/nginx (8 KB).
     */
    public function select(CheckoutRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $token = Str::random(20);
        $key = self::SELECTIONS.$user->id;
        $selection = ['items' => $request->itemIds(), 'coupons' => $request->validated('coupons', [])];

        // Đọc, thêm rồi ghi lại danh sách dưới khóa của tài khoản: hai lượt mở thanh toán cùng lúc chạy lần lượt,
        // lượt sau đọc được lựa chọn lượt trước vừa ghi nên không lượt nào bị mất.
        Cache::lock($key.':lock', 10)->block(5, function () use ($key, $token, $selection): void {
            $selections = Cache::get($key);
            $selections = is_array($selections) ? $selections : [];
            $selections[$token] = $selection;
            Cache::put($key, array_slice($selections, -self::MAX_SELECTIONS, null, true), now()->addHours(self::SELECTION_HOURS));
        });

        return to_route('checkout', ['selection' => $token]);
    }

    /**
     * /checkout?selection=...: xem lại các dòng đã chọn ở trang giỏ hàng. Lựa chọn lưu theo tài khoản và mã trên URL:
     * tải lại trang vẫn giữ, và mở thanh toán ở tab khác không ghi đè lựa chọn của tab này.
     */
    public function show(Request $request, #[CurrentUser] User $user): Response
    {
        $token = $request->query('selection');
        $selections = Cache::get(self::SELECTIONS.$user->id);
        $selection = is_string($token) && is_array($selections) && is_array($selections[$token] ?? null) ? $selections[$token] : [];
        $input = Validator::make($selection, (new CheckoutRequest)->rules());
        $preview = null;
        $error = null;

        if ($input->fails()) {
            $error = 'Không có sản phẩm hợp lệ để đặt. Vui lòng chọn lại trong giỏ hàng.';
        } else {
            $items = array_values(array_map('strval', (array) ($selection['items'] ?? [])));
            $coupons = array_filter(array_map(fn ($code) => is_string($code) ? $code : '', (array) ($selection['coupons'] ?? [])));
            try {
                $preview = $this->checkout->preview($user, $items, $coupons);
            } catch (ValidationException $e) {
                $error = (string) collect($e->errors())->flatten()->first();
            }
        }

        $addresses = $user->addresses()->orderByDesc('is_default')->latest()->orderByDesc('id')->get();

        return $this->render('storefront/checkout', [
            'preview' => $preview,
            'error' => $error,
            'addresses' => CustomerAddressResource::collection($addresses)->resolve($request),
        ]);
    }

    /** Trang xác nhận ngay sau khi đặt; chỉ chủ đơn xem được. */
    public function placed(#[CurrentUser] User $user, string $order): Response
    {
        $row = DB::table('orders as o')->join('payments as p', 'p.id', '=', 'o.payment_id')
            ->where('o.id', $order)->where('o.user_id', $user->id)
            ->first(['o.id', 'o.order_code', 'o.subtotal', 'o.discount_amount', 'o.total_amount', 'o.created_at', 'p.payment_method']);
        abort_if($row === null, 404, 'Không tìm thấy đơn hàng.');

        $suborders = DB::table('suborders as s')->join('shops as sh', 'sh.id', '=', 's.shop_id')
            ->where('s.order_id', $row->id)->orderBy('sh.shop_name')->orderBy('s.id')
            ->get(['s.id', 's.order_code', 's.status', 's.subtotal', 's.total_amount', 's.discount_amount', 's.order_address_id', 'sh.shop_name']);
        $details = DB::table('orderdetails')->whereIn('suborder_id', $suborders->pluck('id'))->orderBy('product_name')
            ->get(['suborder_id', 'product_name', 'price', 'quantity'])->groupBy('suborder_id');
        $address = DB::table('orderaddresses')->where('id', $suborders->first()?->order_address_id)
            ->first(['recipient_name', 'recipient_phone', 'recipient_city', 'ward', 'address_detail']);
        $money = fn ($value) => number_format((float) $value, 2, '.', '');

        return $this->render('storefront/order-placed', ['order' => [
            'id' => $row->id,
            'orderCode' => $row->order_code,
            'createdAt' => (string) $row->created_at,
            'paymentMethod' => $row->payment_method,
            'subtotal' => $money($row->subtotal),
            'discountAmount' => $money($row->discount_amount),
            'total' => $money($row->total_amount),
            'address' => $address === null ? null : [
                'recipientName' => $address->recipient_name, 'recipientPhone' => $address->recipient_phone,
                'line' => implode(', ', array_filter([$address->address_detail, $address->ward, $address->recipient_city])),
            ],
            'suborders' => $suborders->map(fn ($suborder) => [
                'id' => $suborder->id,
                'orderCode' => $suborder->order_code,
                'shopName' => $suborder->shop_name,
                'status' => $suborder->status,
                'subtotal' => $money($suborder->subtotal),
                'discountAmount' => $money($suborder->discount_amount),
                'total' => $money($suborder->total_amount),
                // Thành tiền trước voucher; phần giảm hiện riêng ở dòng voucher của shop.
                'items' => $details->get($suborder->id, collect())->map(fn ($item) => [
                    'productName' => $item->product_name, 'price' => $money($item->price),
                    'quantity' => (int) $item->quantity, 'total' => $money((float) $item->price * (int) $item->quantity),
                ])->values()->all(),
            ])->values()->all(),
        ]]);
    }

    /** @param array<string, mixed> $props */
    private function render(string $component, array $props): Response
    {
        return Inertia::render($component, $props)->withViewData(['appearance' => 'light', 'lightOnly' => true]);
    }
}
