import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    action,
    CommerceShell,
    field,
    Pager,
    useCommerce,
} from '@/components/commerce';
import type { Page } from '@/components/commerce';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import { formatPrice } from '@/lib/storefront';

type Order = {
    id: string;
    order_code: string;
    status: string;
    shop_name: string;
    total: string;
    address: {
        recipient_name: string;
        address_detail: string;
        ward: string;
        province_city: string;
    };
    lines: {
        id: string;
        product_id: string;
        product_name: string;
        quantity: number;
    }[];
    reviews: { product_id: string; status: string }[];
};
const labels: Record<string, string> = {
    PENDING: 'Chờ xác nhận',
    CONFIRMED: 'Đã xác nhận',
    SHIPPING: 'Đang giao',
    COMPLETED: 'Hoàn tất',
    CANCELLED: 'Đã hủy',
    RETURNED: 'Đã hoàn toàn bộ',
};

export default function Orders({ management }: { management: boolean }) {
    const [page, setPage] = useState(1);
    const { auth } = usePage().props;
    const admin = auth.roles.includes('ADMIN');
    const base = management ? '/api/manage/orders' : '/api/customer/purchases';
    const { data, error, load } = useCommerce<Page<Order>>(
        `${base}?page=${page}`,
    );
    const [message, setMessage] = useState('');
    const [busy, setBusy] = useState(false);
    const change = async (id: string, status: string) => {
        setBusy(true);
        try {
            await cartRequest(`${base}/${id}`, 'PATCH', { status });
            await load();
            setMessage('Đã cập nhật đơn.');
        } catch (caught) {
            setMessage(errorMessage(caught));
        } finally {
            setBusy(false);
        }
    };
    return (
        <>
            <Head title="Đơn hàng" />
            <CommerceShell
                title={management ? 'Quản lý đơn hàng' : 'Đơn mua của tôi'}
            >
                <p role="status">{error || message}</p>
                {!data && !error && <p>Đang tải…</p>}
                <div className="space-y-5">
                    {data?.data.map((order) => (
                        <article
                            key={order.id}
                            className="space-y-3 rounded-xl bg-white p-5"
                        >
                            <h2 className="font-bold">
                                {order.shop_name} — {labels[order.status]}
                            </h2>
                            <p className="text-xs break-all">
                                {order.order_code}
                            </p>
                            <p>
                                {order.address.recipient_name}:{' '}
                                {order.address.address_detail},{' '}
                                {order.address.ward},{' '}
                                {order.address.province_city}
                            </p>
                            {order.lines.map((line) => (
                                <p key={line.id}>
                                    {line.product_name} × {line.quantity}
                                </p>
                            ))}
                            <p className="font-semibold">
                                {formatPrice(order.total)} · COD
                            </p>
                            <div className="flex flex-wrap gap-2">
                                {((management &&
                                    ['PENDING', 'CONFIRMED'].includes(
                                        order.status,
                                    )) ||
                                    (!management &&
                                        order.status === 'PENDING')) && (
                                    <button
                                        disabled={busy}
                                        className={action}
                                        onClick={() =>
                                            void change(order.id, 'CANCELLED')
                                        }
                                    >
                                        Hủy đơn
                                    </button>
                                )}
                                {management && order.status === 'PENDING' && (
                                    <button
                                        disabled={busy}
                                        className={action}
                                        onClick={() =>
                                            void change(order.id, 'CONFIRMED')
                                        }
                                    >
                                        Xác nhận
                                    </button>
                                )}
                                {management && order.status === 'CONFIRMED' && (
                                    <button
                                        disabled={busy}
                                        className={action}
                                        onClick={() =>
                                            void change(order.id, 'SHIPPING')
                                        }
                                    >
                                        Giao hàng
                                    </button>
                                )}
                                {management && order.status === 'SHIPPING' && (
                                    <button
                                        disabled={busy}
                                        className={action}
                                        onClick={() =>
                                            void change(order.id, 'COMPLETED')
                                        }
                                    >
                                        Hoàn tất
                                    </button>
                                )}
                                {management &&
                                    admin &&
                                    order.status === 'COMPLETED' && (
                                        <button
                                            disabled={busy}
                                            className={action}
                                            onClick={() =>
                                                void change(
                                                    order.id,
                                                    'RETURNED',
                                                )
                                            }
                                        >
                                            Xác nhận nhận lại toàn bộ hàng
                                        </button>
                                    )}
                            </div>
                            {!management &&
                                order.status === 'COMPLETED' &&
                                [
                                    ...new Map(
                                        order.lines.map((line) => [
                                            line.product_id,
                                            line,
                                        ]),
                                    ).values(),
                                ].map((line) =>
                                    order.reviews.some(
                                        (review) =>
                                            review.product_id ===
                                            line.product_id,
                                    ) ? (
                                        <p
                                            key={line.product_id}
                                            className="text-sm"
                                        >
                                            Đã gửi đánh giá {line.product_name}.
                                        </p>
                                    ) : (
                                        <Review
                                            key={line.product_id}
                                            suborder={order.id}
                                            product={line.product_id}
                                            name={line.product_name}
                                            onSaved={load}
                                        />
                                    ),
                                )}
                        </article>
                    ))}
                </div>
                {data?.data.length === 0 && <p>Chưa có đơn hàng.</p>}
                {data && (
                    <Pager page={page} last={data.last_page} onPage={setPage} />
                )}
            </CommerceShell>
        </>
    );
}

function Review({
    suborder,
    product,
    name,
    onSaved,
}: {
    suborder: string;
    product: string;
    name: string;
    onSaved: () => Promise<void>;
}) {
    const [rating, setRating] = useState(5);
    const [body, setBody] = useState('');
    const [message, setMessage] = useState('');
    const [busy, setBusy] = useState(false);
    return (
        <form
            className="space-y-2 border-t pt-3"
            onSubmit={async (event) => {
                event.preventDefault();
                setBusy(true);
                try {
                    await cartRequest(
                        `/api/customer/purchases/${suborder}/reviews`,
                        'POST',
                        { productId: product, rating, body },
                    );
                    await onSaved();
                } catch (caught) {
                    setMessage(errorMessage(caught));
                } finally {
                    setBusy(false);
                }
            }}
        >
            <h3>Đánh giá {name}</h3>
            <label className="block">
                Số sao
                <select
                    className={field}
                    value={rating}
                    onChange={(event) => setRating(Number(event.target.value))}
                >
                    {[5, 4, 3, 2, 1].map((star) => (
                        <option key={star} value={star}>
                            {star} sao
                        </option>
                    ))}
                </select>
            </label>
            <label className="block">
                Nội dung
                <textarea
                    className={field}
                    required
                    minLength={5}
                    maxLength={2000}
                    value={body}
                    onChange={(event) => setBody(event.target.value)}
                />
            </label>
            <p role="status">{message}</p>
            <button className={action} disabled={busy}>
                Gửi đánh giá
            </button>
        </form>
    );
}
