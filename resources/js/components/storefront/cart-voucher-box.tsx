import { ChevronDown, LoaderCircle, TicketPercent, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import type { SerialQueue } from '@/lib/serial-queue';
import { formatPrice } from '@/lib/storefront';
import { index as vouchersApi, validate } from '@/routes/api/customer/coupons';
import type { CartVoucher, CheckedVoucher } from '@/types';

function describe(voucher: CartVoucher): string {
    const value =
        voucher.discountType === 'PERCENTAGE'
            ? `Giảm ${voucher.discountValue}%`
            : `Giảm ${formatPrice(voucher.discountValue)}`;
    const cap =
        voucher.discountType === 'PERCENTAGE' && voucher.maximumDiscount
            ? ` tối đa ${formatPrice(voucher.maximumDiscount)}`
            : '';
    const minimum = voucher.minimumOrder
        ? ` · Đơn từ ${formatPrice(voucher.minimumOrder)}`
        : '';

    return value + cap + minimum;
}

/**
 * Nhập hoặc chọn voucher của một shop; chỉ tính thử, lượt dùng trừ khi đặt hàng.
 * Danh sách voucher tải lại mỗi khi tạm tính của shop đổi, để điều kiện và số tiền giảm luôn đúng với giỏ hiện tại.
 */
export function CartVoucherBox({
    shopId,
    subtotal,
    queue,
    applied,
    onApplied,
    onRemoved,
}: {
    shopId: string;
    subtotal: string;
    queue: SerialQueue;
    applied: CheckedVoucher | undefined;
    onApplied: (voucher: CheckedVoucher) => void;
    onRemoved: () => void;
}) {
    const [code, setCode] = useState('');
    const [checking, setChecking] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [open, setOpen] = useState(false);
    // Danh sách và tạm tính lúc tải: tạm tính đổi thì danh sách cũ không còn đúng.
    const [loaded, setLoaded] = useState<{
        subtotal: string;
        list: CartVoucher[];
    } | null>(null);
    const [listError, setListError] = useState<string | null>(null);
    const list = loaded?.subtotal === subtotal ? loaded.list : null;

    useEffect(() => {
        if (!open || loaded?.subtotal === subtotal) {
            return;
        }

        let active = true;
        cartRequest<CartVoucher[]>(vouchersApi.url({ query: { shopId } })).then(
            (items) => {
                if (active) {
                    setListError(null);
                    setLoaded({ subtotal, list: items });
                }
            },
            (caught: unknown) => {
                if (active) {
                    setListError(errorMessage(caught));
                }
            },
        );

        return () => {
            active = false;
        };
    }, [open, subtotal, loaded, shopId]);

    const apply = async (value: string) => {
        if (!value.trim() || checking) {
            return;
        }

        setChecking(true);
        setError(null);
        try {
            // Chạy chung hàng với sửa/xóa dòng giỏ: chờ các thao tác đang chạy xong rồi mới kiểm tra mã
            // trên giỏ mới nhất, và ghi nhận mã ngay trong lượt của mình để thao tác giỏ sau đó kiểm tra lại mã này.
            await queue.run(async () => {
                onApplied(
                    await cartRequest<CheckedVoucher>(validate.url(), 'POST', {
                        shopId,
                        code: value,
                    }),
                );
            });
            setCode('');
            setOpen(false);
        } catch (caught) {
            setError(errorMessage(caught));
        } finally {
            setChecking(false);
        }
    };

    const toggleList = () => {
        setListError(null);
        setOpen(!open);
    };

    if (applied) {
        return (
            <div className="flex items-center gap-2 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800">
                <TicketPercent className="size-4 shrink-0" aria-hidden="true" />
                <span className="min-w-0 flex-1">
                    Mã <strong>{applied.code}</strong>: giảm{' '}
                    {formatPrice(applied.discountAmount)}
                </span>
                <button
                    type="button"
                    onClick={onRemoved}
                    aria-label={`Bỏ voucher ${applied.code}`}
                    className="rounded p-1 outline-none hover:bg-emerald-100 focus-visible:ring-2 focus-visible:ring-emerald-600"
                >
                    <X className="size-4" />
                </button>
            </div>
        );
    }

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        void apply(code);
    };

    return (
        <div className="space-y-2">
            <form onSubmit={submit} className="flex gap-2">
                <label className="sr-only" htmlFor={`voucher-${shopId}`}>
                    Mã voucher của shop
                </label>
                <input
                    id={`voucher-${shopId}`}
                    value={code}
                    onChange={(event) => {
                        setCode(event.target.value);
                        setError(null);
                    }}
                    maxLength={30}
                    placeholder="Nhập mã voucher của shop"
                    aria-invalid={Boolean(error)}
                    aria-describedby={`voucher-${shopId}-error`}
                    className="h-9 min-w-0 flex-1 rounded-lg border border-kala-field-border bg-white px-3 text-sm uppercase outline-none placeholder:normal-case focus-visible:border-kala-blue"
                />
                <Button
                    type="submit"
                    variant="outline"
                    disabled={checking || !code.trim()}
                    className="h-9 rounded-lg"
                >
                    {checking && (
                        <LoaderCircle
                            className="animate-spin"
                            aria-hidden="true"
                        />
                    )}
                    Áp dụng
                </Button>
            </form>
            {error && (
                <p
                    id={`voucher-${shopId}-error`}
                    role="alert"
                    className="text-xs text-rose-600"
                >
                    {error}
                </p>
            )}
            <button
                type="button"
                onClick={toggleList}
                aria-expanded={open}
                className="flex items-center gap-1 text-xs font-medium text-kala-blue outline-none hover:underline focus-visible:ring-2 focus-visible:ring-kala-blue"
            >
                Xem voucher của shop
                <ChevronDown
                    className={`size-3.5 transition-transform ${open ? 'rotate-180' : ''}`}
                    aria-hidden="true"
                />
            </button>
            {open && (
                <div className="space-y-2">
                    {listError && (
                        <p role="alert" className="text-xs text-rose-600">
                            {listError}
                        </p>
                    )}
                    {list === null && !listError && (
                        <p className="text-xs text-kala-muted">Đang tải...</p>
                    )}
                    {list?.length === 0 && (
                        <p className="text-xs text-kala-muted">
                            Shop chưa có voucher nào đang phát hành.
                        </p>
                    )}
                    {list && list.length > 0 && (
                        <ul className="space-y-2">
                            {list.map((voucher) => (
                                <li key={voucher.id}>
                                    <button
                                        type="button"
                                        disabled={!voucher.eligible || checking}
                                        onClick={() => void apply(voucher.code)}
                                        className="flex w-full items-center gap-3 rounded-lg border border-dashed border-kala-blue/40 bg-kala-panel/60 px-3 py-2 text-left text-sm outline-none hover:border-kala-blue focus-visible:ring-2 focus-visible:ring-kala-blue disabled:cursor-not-allowed disabled:opacity-60"
                                    >
                                        <TicketPercent
                                            className="size-5 shrink-0 text-kala-blue"
                                            aria-hidden="true"
                                        />
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-semibold text-kala-navy">
                                                {voucher.code}
                                            </span>
                                            <span className="block text-xs text-kala-muted">
                                                {describe(voucher)}
                                            </span>
                                            {voucher.reason && (
                                                <span className="block text-xs text-amber-700">
                                                    {voucher.reason}
                                                </span>
                                            )}
                                        </span>
                                        {voucher.estimatedDiscount && (
                                            <span className="shrink-0 text-xs font-semibold text-emerald-700">
                                                −
                                                {formatPrice(
                                                    voucher.estimatedDiscount,
                                                )}
                                            </span>
                                        )}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}
