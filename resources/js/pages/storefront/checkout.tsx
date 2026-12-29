import { Head, Link, router } from '@inertiajs/react';
import { useCommerce } from '@/components/commerce';
import {
    CircleAlert,
    LoaderCircle,
    MapPin,
    RotateCw,
    Store,
    Truck,
} from 'lucide-react';
import { useState } from 'react';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { Button } from '@/components/ui/button';
import { CartApiError, cartRequest, errorMessage } from '@/lib/cart-api';
import { formatNumber, formatPrice } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import { cart } from '@/routes';
import { addresses as addressBook } from '@/routes/account';
import { store } from '@/routes/api/customer/orders';
import { placed } from '@/routes/orders';
import type { CheckoutPreview, PlacedOrder } from '@/types';
import type { CustomerAddress } from '@/types/address';

export default function CheckoutPage({
    preview,
    error,
    addresses,
}: {
    preview: CheckoutPreview | null;
    error: string | null;
    addresses: CustomerAddress[];
}) {
    return (
        <>
            <Head title="Thanh toán" />
            <StorefrontShell>
                <section aria-labelledby="checkout-title" className="space-y-5">
                    <h1
                        id="checkout-title"
                        className="text-2xl font-bold text-kala-navy"
                    >
                        Thanh toán
                    </h1>
                    {preview ? (
                        <CheckoutForm
                            key={JSON.stringify(preview)}
                            preview={preview}
                            addresses={addresses}
                        />
                    ) : (
                        <div
                            role="alert"
                            className="flex flex-col items-center gap-3 rounded-xl bg-white px-6 py-12 text-center"
                        >
                            <CircleAlert className="size-9 text-rose-500" />
                            <p className="text-kala-navy">{error}</p>
                            <Link
                                href={cart()}
                                className="rounded-full bg-kala-blue px-5 py-2 text-sm font-medium text-white hover:bg-kala-blue-hover"
                            >
                                Về giỏ hàng
                            </Link>
                        </div>
                    )}
                </section>
            </StorefrontShell>
        </>
    );
}

function CheckoutForm({
    preview: initialPreview,
    addresses,
}: {
    preview: CheckoutPreview;
    addresses: CustomerAddress[];
}) {
    const [preview, setPreview] = useState(initialPreview);
    const [points, setPoints] = useState(
        String(initialPreview.pointsUsed ?? 0),
    );
    const [calculating, setCalculating] = useState(false);
    const [pointsChanged, setPointsChanged] = useState(false);
    const balance = useCommerce<{ available: number }>('/api/customer/kala-xu');
    const [addressId, setAddressId] = useState<string | null>(
        (addresses.find((address) => address.isDefault) ?? addresses[0])?.id ??
            null,
    );
    const [placing, setPlacing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    // Giá/tồn/voucher đổi sau khi xem: cho tải lại phần xem trước thay vì đặt theo số cũ.
    const [stale, setStale] = useState(false);
    const blocked = preview.shops.some((shop) => shop.voucherError !== null);

    const place = async () => {
        if (!addressId || placing || pointsChanged || calculating) {
            return;
        }

        setPlacing(true);
        setError(null);
        try {
            const order = await cartRequest<PlacedOrder>(store.url(), 'POST', {
                items: preview.shops.flatMap((shop) =>
                    shop.items.map((item) => item.id),
                ),
                coupons: Object.fromEntries(
                    preview.shops
                        .filter((shop) => shop.voucher)
                        .map((shop) => [shop.shop.id, shop.voucher?.code]),
                ),
                addressId,
                points: Number(points),
                expectedTotal: preview.total,
            });
            router.flushAll();
            router.visit(placed(order.orderId), { replace: true });
        } catch (caught) {
            setError(errorMessage(caught));
            setStale(
                caught instanceof CartApiError &&
                    ('expectedTotal' in caught.errors ||
                        'items' in caught.errors ||
                        Object.keys(caught.errors).some((key) =>
                            key.startsWith('coupons.'),
                        )),
            );
            setPlacing(false);
        }
    };

    return (
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
            <div className="space-y-4">
                <section
                    aria-labelledby="address-title"
                    className="rounded-xl bg-white p-4"
                >
                    <h2
                        id="address-title"
                        className="mb-3 flex items-center gap-2 font-semibold text-kala-navy"
                    >
                        <MapPin className="size-4" aria-hidden="true" />
                        Địa chỉ nhận hàng
                    </h2>
                    {addresses.length === 0 ? (
                        <p className="text-sm text-kala-muted">
                            Bạn chưa có địa chỉ nhận hàng.{' '}
                            <Link
                                href={addressBook()}
                                className="font-medium text-kala-blue hover:underline"
                            >
                                Thêm địa chỉ
                            </Link>{' '}
                            rồi quay lại trang này.
                        </p>
                    ) : (
                        <fieldset className="space-y-2">
                            <legend className="sr-only">
                                Chọn địa chỉ nhận hàng
                            </legend>
                            {addresses.map((address) => (
                                <label
                                    key={address.id}
                                    className={cn(
                                        'flex cursor-pointer gap-3 rounded-lg border p-3 text-sm',
                                        addressId === address.id
                                            ? 'border-kala-blue bg-kala-panel/60'
                                            : 'border-kala-field-border',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="address"
                                        value={address.id}
                                        checked={addressId === address.id}
                                        onChange={() =>
                                            setAddressId(address.id)
                                        }
                                        className="mt-1 accent-kala-blue"
                                    />
                                    <span className="min-w-0">
                                        <span className="block font-medium text-kala-navy">
                                            {address.recipientName} ·{' '}
                                            {address.recipientPhone}
                                            {address.isDefault && (
                                                <span className="ml-2 rounded bg-kala-panel px-1.5 py-0.5 text-[11px] text-kala-blue">
                                                    Mặc định
                                                </span>
                                            )}
                                        </span>
                                        <span className="block text-kala-muted">
                                            {[
                                                address.addressDetail,
                                                address.ward,
                                                address.provinceCity,
                                            ]
                                                .filter(Boolean)
                                                .join(', ')}
                                        </span>
                                    </span>
                                </label>
                            ))}
                            <Link
                                href={addressBook()}
                                className="inline-block text-xs font-medium text-kala-blue hover:underline"
                            >
                                Quản lý sổ địa chỉ
                            </Link>
                        </fieldset>
                    )}
                </section>

                {preview.shops.map((shop) => (
                    <section
                        key={shop.shop.id}
                        aria-label={`Cửa hàng ${shop.shop.name}`}
                        className="overflow-hidden rounded-xl bg-white"
                    >
                        <header className="flex items-center gap-2 border-b border-kala-field-border/60 px-4 py-3 font-semibold text-kala-navy">
                            <Store className="size-4" aria-hidden="true" />
                            {shop.shop.name}
                        </header>
                        <ul className="divide-y divide-kala-field-border/60">
                            {shop.items.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-center justify-between gap-3 px-4 py-3 text-sm"
                                >
                                    <span className="min-w-0">
                                        <span className="block truncate text-kala-navy">
                                            {item.productName}
                                        </span>
                                        <span className="block text-xs text-kala-muted">
                                            {item.options
                                                .map(
                                                    (option) =>
                                                        `${option.name}: ${option.value}`,
                                                )
                                                .join(' · ')}
                                            {item.options.length > 0 && ' · '}
                                            {formatPrice(item.price)} ×{' '}
                                            {item.quantity}
                                        </span>
                                    </span>
                                    <span className="shrink-0 font-medium text-kala-navy">
                                        {formatPrice(item.lineTotal)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <dl className="space-y-1 border-t border-kala-field-border/60 px-4 py-3 text-sm">
                            {shop.voucher && (
                                <div className="flex justify-between text-emerald-700">
                                    <dt>Voucher {shop.voucher.code}</dt>
                                    <dd>
                                        −
                                        {formatPrice(
                                            shop.voucher.discountAmount,
                                        )}
                                    </dd>
                                </div>
                            )}
                            {shop.voucherError && (
                                <p
                                    role="alert"
                                    className="text-xs text-rose-600"
                                >
                                    Voucher không dùng được: {shop.voucherError}{' '}
                                    <Link
                                        href={cart()}
                                        className="font-medium underline"
                                    >
                                        Đổi voucher trong giỏ hàng
                                    </Link>
                                </p>
                            )}
                            <div className="flex justify-between font-medium text-kala-navy">
                                <dt>Tổng của shop</dt>
                                <dd>{formatPrice(shop.total)}</dd>
                            </div>
                        </dl>
                    </section>
                ))}
            </div>

            <aside
                aria-label="Tóm tắt đơn hàng"
                className="space-y-3 rounded-xl bg-white p-5 lg:sticky lg:top-24"
            >
                <p className="flex items-center gap-2 rounded-lg bg-kala-panel px-3 py-2 text-sm text-kala-navy">
                    <Truck className="size-4 shrink-0" aria-hidden="true" />
                    Thanh toán khi nhận hàng (COD)
                </p>
                <div className="space-y-2 rounded-lg border border-kala-field-border p-3">
                    <label
                        className="block text-sm font-medium"
                        htmlFor="checkout-points"
                    >
                        Dùng Kala Xu ({balance.data?.available ?? 0} Xu khả
                        dụng)
                    </label>
                    <div className="flex gap-2">
                        <input
                            id="checkout-points"
                            type="text"
                            inputMode="numeric"
                            pattern="[0-9]*"
                            maxLength={10}
                            value={points}
                            disabled={placing || calculating}
                            onChange={(event) => {
                                const value = event.target.value;
                                if (/^\d*$/.test(value)) {
                                    setPoints(value);
                                    setPointsChanged(true);
                                }
                            }}
                            className="min-w-0 flex-1 rounded border border-kala-field-border p-2 text-sm"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            disabled={placing || calculating || !pointsChanged}
                            onClick={async () => {
                                setCalculating(true);
                                setError(null);
                                try {
                                    const next =
                                        await cartRequest<CheckoutPreview>(
                                            '/api/customer/checkout/preview',
                                            'POST',
                                            {
                                                items: preview.shops.flatMap(
                                                    (shop) =>
                                                        shop.items.map(
                                                            (item) => item.id,
                                                        ),
                                                ),
                                                coupons: Object.fromEntries(
                                                    preview.shops
                                                        .filter(
                                                            (shop) =>
                                                                shop.voucher,
                                                        )
                                                        .map((shop) => [
                                                            shop.shop.id,
                                                            shop.voucher?.code,
                                                        ]),
                                                ),
                                                points: Number(points),
                                            },
                                        );
                                    setPreview(next);
                                    setPointsChanged(false);
                                } catch (caught) {
                                    setError(errorMessage(caught));
                                } finally {
                                    setCalculating(false);
                                }
                            }}
                        >
                            {calculating ? 'Đang tính…' : 'Áp dụng'}
                        </Button>
                    </div>
                    <p className="text-xs leading-5 text-kala-muted">
                        1 Xu = 100đ, tối đa 20% tiền hàng sau voucher.
                    </p>
                    {balance.error && (
                        <p role="alert" className="text-xs text-rose-700">
                            {balance.error}
                        </p>
                    )}
                </div>
                <dl className="space-y-2 text-sm">
                    <div className="flex justify-between gap-4">
                        <dt className="text-kala-muted">
                            Tiền hàng ({formatNumber(preview.itemCount)} sản
                            phẩm)
                        </dt>
                        <dd>{formatPrice(preview.subtotal)}</dd>
                    </div>
                    <div className="flex justify-between gap-4">
                        <dt className="text-kala-muted">Voucher shop</dt>
                        <dd className="text-emerald-700">
                            −{formatPrice(preview.discountAmount)}
                        </dd>
                    </div>
                    {Number(preview.pointsDiscount ?? 0) > 0 && (
                        <div className="flex justify-between gap-4">
                            <dt className="text-kala-muted">Kala Xu</dt>
                            <dd className="text-emerald-700">
                                −{formatPrice(preview.pointsDiscount ?? '0')}
                            </dd>
                        </div>
                    )}
                    <div className="flex justify-between gap-4 border-t border-kala-field-border/70 pt-3 text-base font-semibold">
                        <dt>Tổng thanh toán</dt>
                        <dd className="text-kala-blue">
                            {formatPrice(preview.total)}
                        </dd>
                    </div>
                </dl>
                {error && (
                    <div
                        role="alert"
                        className="space-y-2 rounded-lg bg-rose-50 p-3 text-sm text-rose-700"
                    >
                        <p>{error}</p>
                        {stale && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    router.reload({
                                        onSuccess: () => {
                                            setError(null);
                                            setStale(false);
                                        },
                                    })
                                }
                                className="rounded-full"
                            >
                                <RotateCw aria-hidden="true" />
                                Tính lại đơn hàng
                            </Button>
                        )}
                    </div>
                )}
                <Button
                    type="button"
                    onClick={() => void place()}
                    disabled={
                        !addressId ||
                        placing ||
                        blocked ||
                        calculating ||
                        pointsChanged
                    }
                    className="h-11 w-full rounded-full bg-kala-blue text-white hover:bg-kala-blue-hover"
                >
                    {placing && (
                        <LoaderCircle
                            className="animate-spin"
                            aria-hidden="true"
                        />
                    )}
                    {placing ? 'Đang đặt hàng...' : 'Đặt hàng'}
                </Button>
                {!addressId && (
                    <p className="text-xs text-kala-muted">
                        Cần có địa chỉ nhận hàng để đặt.
                    </p>
                )}
                {blocked && (
                    <p className="text-xs text-kala-muted">
                        Hãy bỏ hoặc đổi voucher không dùng được trước khi đặt.
                    </p>
                )}
            </aside>
        </div>
    );
}
