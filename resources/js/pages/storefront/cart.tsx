import { Head, Link, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { ImageOff, ShoppingBag, Store, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { CartVoucherBox } from '@/components/storefront/cart-voucher-box';
import { QuantityStepper } from '@/components/storefront/quantity-stepper';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { Checkbox } from '@/components/ui/checkbox';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import {
    MAX_CHECKOUT_ITEMS,
    selectedLines,
    toggleAll,
    toggleLine,
} from '@/lib/cart-selection';
import { mergeRechecked } from '@/lib/cart-vouchers';
import { createSerialQueue } from '@/lib/serial-queue';
import type { SerialQueue } from '@/lib/serial-queue';
import { formatNumber, formatPrice } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import { products } from '@/routes';
import { show } from '@/routes/api/customer/cart';
import { destroy, update } from '@/routes/api/customer/cart/items';
import { select as selectForCheckout } from '@/routes/checkout';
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
    // Dòng khách tự chọn để đặt; null = chưa tự chọn (mặc định chọn tối đa 200 dòng mua được đầu tiên).
    const [picked, setPicked] = useState<string[] | null>(null);
    const [starting, setStarting] = useState(false);
    // Trong lúc kiểm tra lại voucher, không hiện số tiền giảm cũ.
    const [rechecking, setRechecking] = useState(false);
    // Sửa số lượng, xóa dòng và áp dụng voucher chạy lần lượt trong một hàng: phản hồi luôn về đúng thứ tự,
    // giỏ cũ không ghi đè giỏ mới, và voucher luôn được kiểm tra trên giỏ mới nhất.
    const [queue] = useState(createSerialQueue);

    // Trang có thể được khôi phục từ lịch sử trình duyệt (nút Back sau khi đặt hàng, tab khác vừa sửa giỏ):
    // luôn tải lại giỏ hiện tại thay vì tin vào props cũ. Chạy trong cùng hàng đợi để không ghi đè thao tác mới hơn.
    useEffect(() => {
        void queue.run(() =>
            cartRequest<Cart>(show.url())
                .then((current) => router.replaceProp('cart', current))
                .catch(() => undefined),
        );
    }, [queue]);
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
        void queue.run(async () => {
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

    const purchasable = cart.shops.flatMap((group) =>
        group.items.filter((item) => item.purchasable).map((item) => item.id),
    );
    const chosen = selectedLines(purchasable, picked);
    const chosenSet = new Set(chosen);
    const selectionFull = chosen.length >= MAX_CHECKOUT_ITEMS;
    const chosenItems = cart.shops.flatMap((group) =>
        group.items.filter((item) => chosenSet.has(item.id)),
    );
    const chosenSubtotal = chosenItems.reduce(
        (sum, item) => sum + toCents(item.lineTotal),
        0,
    );
    const chosenCount = chosenItems.reduce(
        (sum, item) => sum + item.quantity,
        0,
    );
    // Voucher được kiểm tra theo tạm tính cả shop: chỉ cộng tiền giảm cho shop chọn đủ mọi dòng mua được.
    // Shop chỉ chọn một phần thì voucher được tính lại theo các dòng đã chọn ở bước đặt hàng.
    const shopSelection = new Map(
        cart.shops.map((group) => {
            const own = group.items.filter((item) => item.purchasable);
            const inShop = own.filter((item) => chosenSet.has(item.id));

            return [
                group.shop.id,
                inShop.length === 0
                    ? 'none'
                    : inShop.length === own.length
                      ? 'all'
                      : 'some',
            ] as const;
        }),
    );
    const orderedVouchers = Object.values(vouchers).filter(
        (voucher) => (shopSelection.get(voucher.shopId) ?? 'none') !== 'none',
    );
    const discount = orderedVouchers
        .filter((voucher) => shopSelection.get(voucher.shopId) === 'all')
        .reduce((sum, voucher) => sum + toCents(voucher.discountAmount), 0);
    const voucherRecalculated = orderedVouchers.some(
        (voucher) => shopSelection.get(voucher.shopId) === 'some',
    );
    const total = Math.max(0, chosenSubtotal - discount);

    // Gửi lựa chọn bằng POST (200 mã dòng quá dài cho URL); server lưu vào session rồi mở trang thanh toán.
    const startCheckout = () =>
        router.post(
            selectForCheckout.url(),
            {
                items: chosen,
                coupons: Object.fromEntries(
                    orderedVouchers.map((voucher) => [
                        voucher.shopId,
                        voucher.code,
                    ]),
                ),
            },
            {
                onStart: () => setStarting(true),
                onFinish: () => setStarting(false),
                onError: (errors) =>
                    toast.error(
                        Object.values(errors)[0] ??
                            'Không mở được trang thanh toán.',
                    ),
            },
        );
    const selectableCount = Math.min(purchasable.length, MAX_CHECKOUT_ITEMS);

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
                                {purchasable.length > 0 && (
                                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white px-4 py-3 text-sm">
                                        <label className="flex items-center gap-3 font-medium text-kala-navy">
                                            <Checkbox
                                                checked={
                                                    chosen.length > 0 &&
                                                    chosen.length >=
                                                        selectableCount
                                                }
                                                onCheckedChange={() =>
                                                    setPicked(
                                                        toggleAll(
                                                            purchasable,
                                                            chosen,
                                                        ),
                                                    )
                                                }
                                            />
                                            Chọn tất cả
                                        </label>
                                        <span className="text-kala-muted">
                                            Đã chọn{' '}
                                            {formatNumber(chosen.length)}/
                                            {formatNumber(purchasable.length)}{' '}
                                            dòng
                                            {purchasable.length >
                                                MAX_CHECKOUT_ITEMS &&
                                                ` · tối đa ${formatNumber(MAX_CHECKOUT_ITEMS)} dòng mỗi lần đặt`}
                                        </span>
                                    </div>
                                )}
                                {cart.shops.map((group) => (
                                    <ShopGroup
                                        key={group.shop.id}
                                        group={group}
                                        selected={chosenSet}
                                        selectionFull={selectionFull}
                                        onSelect={(item) =>
                                            setPicked(
                                                toggleLine(chosen, item.id),
                                            )
                                        }
                                        busyItems={busyItems}
                                        queue={queue}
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
                                            {formatNumber(chosenCount)} sản
                                            phẩm)
                                        </dt>
                                        <dd className="text-kala-navy">
                                            {formatPrice(chosenSubtotal / 100)}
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
                                {voucherRecalculated && (
                                    <p className="text-xs leading-5 text-amber-700">
                                        Voucher của shop chỉ chọn một phần sản
                                        phẩm sẽ được tính lại theo các dòng đã
                                        chọn ở bước đặt hàng.
                                    </p>
                                )}
                                <Button
                                    type="button"
                                    onClick={startCheckout}
                                    disabled={
                                        chosen.length === 0 ||
                                        rechecking ||
                                        starting
                                    }
                                    className="h-11 w-full rounded-full bg-kala-blue text-white hover:bg-kala-blue-hover"
                                >
                                    {chosen.length > 0
                                        ? `Mua hàng (${formatNumber(chosenCount)})`
                                        : 'Mua hàng'}
                                </Button>
                                <p className="text-xs leading-5 text-kala-muted">
                                    Chỉ đặt các dòng đã chọn; dòng chưa chọn vẫn
                                    ở lại giỏ. Giá, tồn kho và voucher được kiểm
                                    tra lại khi đặt hàng.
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
    selected,
    selectionFull,
    onSelect,
    busyItems,
    queue,
    onQuantity,
    onRemove,
    voucher,
    onVoucher,
    onVoucherRemoved,
}: {
    group: CartShop;
    selected: Set<string>;
    selectionFull: boolean;
    onSelect: (item: CartItem) => void;
    busyItems: string[];
    queue: SerialQueue;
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
                        selected={selected.has(item.id)}
                        selectable={
                            item.purchasable &&
                            (selected.has(item.id) || !selectionFull)
                        }
                        onSelect={() => onSelect(item)}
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
                    queue={queue}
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
    selected,
    selectable,
    onSelect,
    busy,
    onQuantity,
    onRemove,
}: {
    item: CartItem;
    selected: boolean;
    selectable: boolean;
    onSelect: () => void;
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
            <Checkbox
                checked={selected}
                disabled={!selectable}
                onCheckedChange={onSelect}
                aria-label={`Chọn ${item.productName} để đặt hàng`}
                className="mt-8 shrink-0"
            />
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
