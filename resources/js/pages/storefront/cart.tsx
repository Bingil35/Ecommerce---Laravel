import { Head, Link, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { ImageOff, ShoppingBag, Store, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { CartVoucherBox } from '@/components/storefront/cart-voucher-box';
import { QuantityStepper } from '@/components/storefront/quantity-stepper';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import { mergeRechecked } from '@/lib/cart-vouchers';
import { formatNumber, formatPrice } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import { checkout, products } from '@/routes';
import { show } from '@/routes/api/customer/cart';
import { destroy, update } from '@/routes/api/customer/cart/items';
import { validate } from '@/routes/api/customer/coupons';
import { show as productPage } from '@/routes/products';
import type { Cart, CartItem, CartShop, CheckedVoucher } from '@/types';

/** Giới hạn số lượng một dòng giỏ, khớp CustomerCart::MAX_QUANTITY. */
const MAX_QUANTITY = 999;

const toCents = (value: string) => Math.round(Number(value) * 100);

export default function CartPage({ cart }: { cart: Cart }) {
    // Voucher đã kiểm tra theo shop; chỉ là tính thử, checkout sẽ tính lại ở backend.
    const [vouchers, setVouchers] = useState<Record<string, CheckedVoucher>>(
        {},
    );
    const [busyItems, setBusyItems] = useState<string[]>([]);
    // Trong lúc kiểm tra lại voucher, không hiện số tiền giảm cũ.
    const [rechecking, setRechecking] = useState(false);
    // Thao tác sửa/xóa chạy lần lượt: phản hồi luôn về đúng thứ tự, giỏ cũ không ghi đè giỏ mới.
    const queue = useRef<Promise<void>>(Promise.resolve());

    // Trang có thể được khôi phục từ lịch sử trình duyệt (nút Back sau khi đặt hàng, tab khác vừa sửa giỏ):
    // luôn tải lại giỏ hiện tại thay vì tin vào props cũ. Chạy trong cùng hàng đợi để không ghi đè thao tác mới hơn.
    useEffect(() => {
        queue.current = queue.current.then(() =>
            cartRequest<Cart>(show.url())
                .then((current) => router.replaceProp('cart', current))
                .catch(() => undefined),
        );
    }, []);
    // Voucher đang chọn mới nhất, để kiểm tra lại không dùng danh sách cũ lúc bắt đầu thao tác.
    const selected = useRef(vouchers);
    useEffect(() => {
        selected.current = vouchers;
    }, [vouchers]);

    /**
     * Kiểm tra lại voucher đang chọn với giỏ mới. Chỉ ghi kết quả cho mã vẫn đang được chọn;
     * mã khách vừa chọn hoặc bỏ trong lúc chờ thì giữ nguyên lựa chọn mới hơn.
     */
    const recheckVouchers = async (next: Cart) => {
        const shops = new Set(next.shops.map((group) => group.shop.id));
        const applied = Object.values(selected.current).filter((voucher) =>
            shops.has(voucher.shopId),
        );

        setRechecking(applied.length > 0);
        const results = await Promise.all(
            applied.map(async (voucher) => {
                try {
                    return {
                        sent: voucher,
                        checked: await cartRequest<CheckedVoucher>(
                            validate.url(),
                            'POST',
                            { shopId: voucher.shopId, code: voucher.code },
                        ),
                        error: null,
                    };
                } catch (caught) {
                    return {
                        sent: voucher,
                        checked: null,
                        error: errorMessage(caught),
                    };
                }
            }),
        );

        const { vouchers: merged, dropped } = mergeRechecked(
            selected.current,
            shops,
            results,
        );
        for (const { sent, error } of dropped) {
            toast.warning(`Đã bỏ voucher ${sent.code}: ${error}`);
        }
        selected.current = merged;
        setVouchers(merged);
        setRechecking(false);
    };

    const change = (item: CartItem, request: () => Promise<Cart>) => {
        setBusyItems((ids) => [...ids, item.id]);
        queue.current = queue.current.then(async () => {
            try {
                const next = await request();
                // Giữ props trong lịch sử trình duyệt khớp giỏ mới (quay lại trang không hiện giỏ cũ).
                router.replaceProp('cart', next);
                router.flushAll();
                await recheckVouchers(next);
            } catch (caught) {
                toast.error(errorMessage(caught));
            } finally {
                setBusyItems((ids) => ids.filter((id) => id !== item.id));
            }
        });
    };

    const setQuantity = (item: CartItem, quantity: number) =>
        change(item, () =>
            cartRequest<Cart>(update.url(item.id), 'PATCH', { quantity }),
        );
    const remove = (item: CartItem) =>
        change(item, () => cartRequest<Cart>(destroy.url(item.id), 'DELETE'));

    const discount = Object.values(vouchers).reduce(
        (sum, voucher) => sum + toCents(voucher.discountAmount),
        0,
    );
    const total = Math.max(0, toCents(cart.subtotal) - discount);
    const purchasable = cart.shops.flatMap((group) =>
        group.items.filter((item) => item.purchasable).map((item) => item.id),
    );

    return (
        <>
            <Head title="Giỏ hàng" />
            <StorefrontShell>
                <section aria-labelledby="cart-title" className="space-y-5">
                    <h1
                        id="cart-title"
                        className="text-2xl font-bold text-kala-navy"
                    >
                        Giỏ hàng
                    </h1>

                    {cart.shops.length === 0 ? (
                        <EmptyCart />
                    ) : (
                        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
                            <div className="space-y-4">
                                {cart.shops.map((group) => (
                                    <ShopGroup
                                        key={group.shop.id}
                                        group={group}
                                        busyItems={busyItems}
                                        onQuantity={setQuantity}
                                        onRemove={remove}
                                        voucher={vouchers[group.shop.id]}
                                        onVoucher={(voucher) => {
                                            const next = {
                                                ...selected.current,
                                                [voucher.shopId]: voucher,
                                            };
                                            selected.current = next;
                                            setVouchers(next);
                                        }}
                                        onVoucherRemoved={() => {
                                            const next = {
                                                ...selected.current,
                                            };
                                            delete next[group.shop.id];
                                            selected.current = next;
                                            setVouchers(next);
                                        }}
                                    />
                                ))}
                            </div>

                            <aside
                                aria-label="Tóm tắt giỏ hàng"
                                className="space-y-3 rounded-xl bg-white p-5 lg:sticky lg:top-24"
                            >
                                <dl className="space-y-2 text-sm">
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-kala-muted">
                                            Tạm tính (
                                            {formatNumber(cart.itemCount)} sản
                                            phẩm)
                                        </dt>
                                        <dd className="text-kala-navy">
                                            {formatPrice(cart.subtotal)}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-kala-muted">
                                            Voucher shop
                                        </dt>
                                        <dd className="text-emerald-700">
                                            {rechecking
                                                ? 'Đang kiểm tra lại...'
                                                : `−${formatPrice(discount / 100)}`}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-4 border-t border-kala-field-border/70 pt-3 text-base font-semibold">
                                        <dt className="text-kala-navy">
                                            Tổng cộng
                                        </dt>
                                        <dd className="text-kala-blue">
                                            {rechecking
                                                ? '…'
                                                : formatPrice(total / 100)}
                                        </dd>
                                    </div>
                                </dl>
                                <Button
                                    asChild={
                                        purchasable.length > 0 && !rechecking
                                    }
                                    disabled={
                                        purchasable.length === 0 || rechecking
                                    }
                                    className="h-11 w-full rounded-full bg-kala-blue text-white hover:bg-kala-blue-hover"
                                >
                                    {purchasable.length > 0 && !rechecking ? (
                                        <Link
                                            href={checkout({
                                                query: {
                                                    items: purchasable,
                                                    coupons: Object.fromEntries(
                                                        Object.values(
                                                            vouchers,
                                                        ).map((voucher) => [
                                                            voucher.shopId,
                                                            voucher.code,
                                                        ]),
                                                    ),
                                                },
                                            })}
                                        >
                                            Mua hàng (
                                            {formatNumber(cart.itemCount)})
                                        </Link>
                                    ) : (
                                        <span>Mua hàng</span>
                                    )}
                                </Button>
                                <p className="text-xs leading-5 text-kala-muted">
                                    Chỉ đặt các sản phẩm còn mua được. Giá, tồn
                                    kho và voucher được kiểm tra lại khi đặt
                                    hàng.
                                </p>
                            </aside>
                        </div>
                    )}
                </section>
            </StorefrontShell>
        </>
    );
}

function ShopGroup({
    group,
    busyItems,
    onQuantity,
    onRemove,
    voucher,
    onVoucher,
    onVoucherRemoved,
}: {
    group: CartShop;
    busyItems: string[];
    onQuantity: (item: CartItem, quantity: number) => void;
    onRemove: (item: CartItem) => void;
    voucher: CheckedVoucher | undefined;
    onVoucher: (voucher: CheckedVoucher) => void;
    onVoucherRemoved: () => void;
}) {
    return (
        <section
            aria-label={`Cửa hàng ${group.shop.name}`}
            className="overflow-hidden rounded-xl bg-white"
        >
            <header className="flex items-center justify-between gap-3 border-b border-kala-field-border/60 px-4 py-3">
                <Link
                    href={products({ query: { shop: group.shop.slug } })}
                    className="flex min-w-0 items-center gap-2 font-semibold text-kala-navy hover:text-kala-blue"
                >
                    <Store className="size-4 shrink-0" aria-hidden="true" />
                    <span className="truncate">{group.shop.name}</span>
                </Link>
                <span className="shrink-0 text-sm text-kala-muted">
                    {formatPrice(group.subtotal)}
                </span>
            </header>

            <ul className="divide-y divide-kala-field-border/60">
                {group.items.map((item) => (
                    <CartLine
                        key={item.id}
                        item={item}
                        busy={busyItems.includes(item.id)}
                        onQuantity={(quantity) => onQuantity(item, quantity)}
                        onRemove={() => onRemove(item)}
                    />
                ))}
            </ul>

            <div className="border-t border-kala-field-border/60 px-4 py-3">
                <CartVoucherBox
                    shopId={group.shop.id}
                    subtotal={group.subtotal}
                    applied={voucher}
                    onApplied={onVoucher}
                    onRemoved={onVoucherRemoved}
                />
            </div>
        </section>
    );
}

function CartLine({
    item,
    busy,
    onQuantity,
    onRemove,
}: {
    item: CartItem;
    busy: boolean;
    onQuantity: (quantity: number) => void;
    onRemove: () => void;
}) {
    const [imageFailed, setImageFailed] = useState(false);
    const unavailable = item.issue === 'UNAVAILABLE';

    return (
        <li
            aria-busy={busy}
            className={cn('flex gap-3 px-4 py-4', busy && 'opacity-60')}
        >
            <Link
                href={productPage(item.productSlug)}
                className="size-20 shrink-0 overflow-hidden rounded-lg border border-kala-field-border/70 bg-kala-page"
            >
                {item.thumbnailUrl && !imageFailed ? (
                    <img
                        src={item.thumbnailUrl}
                        alt=""
                        loading="lazy"
                        onError={() => setImageFailed(true)}
                        className={cn(
                            'size-full object-cover',
                            unavailable && 'grayscale',
                        )}
                    />
                ) : (
                    <ImageOff
                        className="m-auto mt-7 size-6 text-kala-muted"
                        aria-hidden="true"
                    />
                )}
            </Link>

            <div className="min-w-0 flex-1 space-y-2">
                <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <Link
                            href={productPage(item.productSlug)}
                            className="line-clamp-2 text-sm font-medium text-kala-navy hover:text-kala-blue"
                        >
                            {item.productName}
                        </Link>
                        {item.options.length > 0 && (
                            <p className="text-xs text-kala-muted">
                                {item.options
                                    .map(
                                        (option) =>
                                            `${option.name}: ${option.value}`,
                                    )
                                    .join(' · ')}
                            </p>
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={onRemove}
                        disabled={busy}
                        aria-label={`Xóa ${item.productName} khỏi giỏ`}
                        className="shrink-0 rounded p-1 text-kala-muted outline-none hover:text-rose-600 focus-visible:ring-2 focus-visible:ring-kala-blue disabled:opacity-40"
                    >
                        <Trash2 className="size-4" />
                    </button>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <QuantityStepper
                        value={item.quantity}
                        max={Math.min(
                            MAX_QUANTITY,
                            Math.max(item.availableStock, item.quantity),
                        )}
                        onChange={onQuantity}
                        disabled={busy}
                        label={`Số lượng ${item.productName}`}
                    />
                    <p className="text-right">
                        <span
                            className={cn(
                                'block text-sm font-semibold',
                                item.purchasable
                                    ? 'text-kala-blue'
                                    : 'text-kala-muted line-through',
                            )}
                        >
                            {formatPrice(item.lineTotal)}
                        </span>
                        <span className="block text-xs text-kala-muted">
                            {formatPrice(item.price)} / sản phẩm
                        </span>
                    </p>
                </div>

                {item.issueMessage && (
                    <p
                        role="status"
                        className="text-xs font-medium text-rose-600"
                    >
                        {item.issueMessage}
                    </p>
                )}
            </div>
        </li>
    );
}

function EmptyCart() {
    return (
        <div className="flex flex-col items-center gap-3 rounded-xl bg-white px-6 py-14 text-center">
            <ShoppingBag
                className="size-10 text-kala-muted"
                aria-hidden="true"
            />
            <p className="text-kala-navy">Giỏ hàng của bạn đang trống.</p>
            <Link
                href={products()}
                className="rounded-full bg-kala-blue px-5 py-2 text-sm font-medium text-white hover:bg-kala-blue-hover"
            >
                Tiếp tục mua sắm
            </Link>
        </div>
    );
}
