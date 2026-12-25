import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    action,
    CommerceShell,
    field,
    useCommerce,
} from '@/components/commerce';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import { formatPrice } from '@/lib/storefront';
import type { Cart } from '@/types/cart';

type Address = {
    id: string;
    recipient_name: string;
    address_detail: string;
    ward: string;
    province_city: string;
};
type Quote = {
    quoteId: string;
    total: string;
    expiresAt: string;
    shops: {
        shopId: string;
        subtotal: string;
        couponDiscount: string;
        total: string;
        pointsUsed?: number;
        pointsDiscount?: string;
        lines: {
            itemId: string;
            productName: string;
            quantity: number;
            price: string;
        }[];
    }[];
};

export default function Checkout({
    cart,
    addresses,
}: {
    cart: Cart;
    addresses: Address[];
}) {
    const [address, setAddress] = useState(addresses[0]?.id ?? '');
    const [points, setPoints] = useState(0);
    const balance = useCommerce<{ balance: number; available: number }>(
        '/api/customer/kala-xu',
    );
    const [coupons, setCoupons] = useState<Record<string, string>>({});
    const [quote, setQuote] = useState<Quote | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [selected, setSelected] = useState(() =>
        cart.shops
            .flatMap((shop) => shop.items)
            .filter((item) => item.purchasable)
            .slice(0, 100)
            .map((item) => item.id),
    );
    const key = useRef('');
    const items = cart.shops.flatMap((shop) => shop.items);
    const calculate = async () => {
        setBusy(true);
        setError('');
        setQuote(null);
        try {
            const next = await cartRequest<Quote>(
                '/api/customer/checkout/quote',
                'POST',
                {
                    addressId: address,
                    points,
                    itemIds: selected,
                    couponIds: Object.fromEntries(
                        Object.entries(coupons).filter(([, id]) => id),
                    ),
                },
            );
            key.current = crypto.randomUUID();
            setQuote(next);
        } catch (caught) {
            setError(errorMessage(caught));
        } finally {
            setBusy(false);
        }
    };
    const place = async () => {
        if (!quote) return;
        setBusy(true);
        setError('');
        try {
            await cartRequest(
                '/api/customer/checkout',
                'POST',
                { quoteId: quote.quoteId },
                { 'Idempotency-Key': key.current },
            );
            router.visit('/orders');
        } catch (caught) {
            setError(errorMessage(caught));
        } finally {
            setBusy(false);
        }
    };
    return (
        <>
            <Head title="Thanh toán" />
            <CommerceShell title="Thanh toán COD">
                <fieldset
                    disabled={busy}
                    className="mx-auto max-w-2xl space-y-4 rounded-xl bg-white p-5"
                >
                    {addresses.length === 0 ? (
                        <Link
                            href="/account/addresses"
                            className="text-kala-blue"
                        >
                            Thêm địa chỉ giao hàng
                        </Link>
                    ) : (
                        <label className="block">
                            Địa chỉ
                            <select
                                className={field}
                                value={address}
                                onChange={(event) => {
                                    setAddress(event.target.value);
                                    setQuote(null);
                                }}
                            >
                                {addresses.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.recipient_name} —{' '}
                                        {item.address_detail}, {item.ward},{' '}
                                        {item.province_city}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {cart.shops.map((shop) => (
                        <section
                            key={shop.shop.id}
                            className="space-y-2 border-b pb-3"
                        >
                            <h2 className="font-semibold">{shop.shop.name}</h2>
                            {shop.items.map((item) => (
                                <label
                                    key={item.id}
                                    className="flex items-start gap-2"
                                >
                                    <input
                                        type="checkbox"
                                        checked={selected.includes(item.id)}
                                        disabled={
                                            !item.purchasable ||
                                            (!selected.includes(item.id) &&
                                                selected.length >= 100)
                                        }
                                        onChange={(event) => {
                                            setSelected((current) =>
                                                event.target.checked
                                                    ? [...current, item.id]
                                                    : current.filter(
                                                          (id) =>
                                                              id !== item.id,
                                                      ),
                                            );
                                            setQuote(null);
                                        }}
                                    />
                                    <span>
                                        {item.productName} × {item.quantity}
                                        {!item.purchasable && (
                                            <span className="block text-sm text-red-700">
                                                {item.issueMessage}
                                            </span>
                                        )}
                                    </span>
                                </label>
                            ))}
                            {coupons[shop.shop.id] && (
                                <button
                                    className="text-sm text-kala-blue"
                                    onClick={() => {
                                        setCoupons({
                                            ...coupons,
                                            [shop.shop.id]: '',
                                        });
                                        setQuote(null);
                                    }}
                                >
                                    Đã chọn voucher · Bỏ chọn
                                </button>
                            )}
                            <CouponOptions
                                shopId={shop.shop.id}
                                onSelect={(id) => {
                                    setCoupons({
                                        ...coupons,
                                        [shop.shop.id]: id,
                                    });
                                    setQuote(null);
                                }}
                            />
                        </section>
                    ))}
                    <label className="block">
                        Kala Xu muốn dùng ({balance.data?.available ?? 0} Xu khả
                        dụng)
                        <input
                            className={field}
                            type="number"
                            min={0}
                            max={balance.data?.available ?? 0}
                            step={1}
                            value={points}
                            onChange={(event) => {
                                setPoints(Number(event.target.value));
                                setQuote(null);
                            }}
                        />
                    </label>
                    <p className="text-xs">
                        1 Xu = 100đ. Tối đa 20% tiền hàng sau voucher shop.{' '}
                        <Link className="text-kala-blue" href="/kala-xu">
                            Xem lịch sử và quy tắc Xu
                        </Link>
                    </p>
                    {balance.error && <p role="alert">{balance.error}</p>}
                    <p className="text-sm">
                        Thanh toán khi nhận hàng. Phí vận chuyển: 0đ.
                    </p>
                    {error && (
                        <p role="alert" className="text-red-700">
                            {error}
                        </p>
                    )}
                    <button
                        className={action}
                        disabled={
                            busy ||
                            !address ||
                            selected.length === 0 ||
                            items.length === 0
                        }
                        onClick={() => void calculate()}
                    >
                        {busy ? 'Đang xử lý…' : 'Tính lại giá và ưu đãi'}
                    </button>
                    {quote && (
                        <section className="space-y-3 border-t pt-4">
                            {quote.shops.map((shop) => (
                                <div key={shop.shopId}>
                                    {shop.lines.map((line) => (
                                        <p key={line.itemId}>
                                            {line.productName} × {line.quantity}
                                            : {formatPrice(line.price)}
                                        </p>
                                    ))}
                                    <p>
                                        Voucher: −
                                        {formatPrice(shop.couponDiscount)}
                                    </p>
                                    <p>
                                        Thanh toán shop:{' '}
                                        {formatPrice(shop.total)}
                                    </p>
                                    <p>
                                        Kala Xu: {shop.pointsUsed ?? 0} Xu · −
                                        {formatPrice(
                                            shop.pointsDiscount ?? '0.00',
                                        )}
                                    </p>
                                </div>
                            ))}
                            <p className="text-xl font-bold">
                                Tổng cộng: {formatPrice(quote.total)}
                            </p>
                            <p className="text-xs">
                                Báo giá hết hạn lúc{' '}
                                {new Date(quote.expiresAt).toLocaleTimeString(
                                    'vi-VN',
                                )}
                                .
                            </p>
                            <button
                                disabled={busy}
                                className={action}
                                onClick={() => void place()}
                            >
                                Xác nhận đặt hàng
                            </button>
                        </section>
                    )}
                </fieldset>
            </CommerceShell>
        </>
    );
}

function CouponOptions({
    shopId,
    onSelect,
}: {
    shopId: string;
    onSelect: (id: string) => void;
}) {
    const [options, setOptions] = useState<{ id: string; code: string }[]>([]);
    const [message, setMessage] = useState('');
    const load = async () => {
        try {
            const result = await cartRequest<
                | {
                      items?: { id: string; code: string }[];
                      coupons?: { id: string; code: string }[];
                  }
                | { id: string; code: string }[]
            >(`/api/customer/coupons?shopId=${shopId}`);
            setOptions(
                Array.isArray(result)
                    ? result
                    : (result.items ?? result.coupons ?? []),
            );
        } catch (caught) {
            setMessage(errorMessage(caught));
        }
    };
    return (
        <div className="flex flex-wrap gap-2 text-sm">
            <button className="text-kala-blue" onClick={() => void load()}>
                Xem voucher shop
            </button>
            {options.map((coupon) => (
                <button
                    key={coupon.id}
                    className="rounded border px-2"
                    onClick={() => onSelect(coupon.id)}
                >
                    {coupon.code}
                </button>
            ))}
            {message && <span role="alert">{message}</span>}
        </div>
    );
}
