import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { action, Pager, useCommerce } from '@/components/commerce';
import type { Page } from '@/components/commerce';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import { formatPrice } from '@/lib/storefront';

type Offer = {
    id: string;
    variant_id: string;
    product_name: string;
    sku: string;
    current_price: string;
    sale_price: string;
    quota: number;
    per_customer_limit: number;
    allocated_quantity: number;
};
type Campaign = {
    id: string;
    shop_id: string;
    shop_name: string;
    name: string;
    startAt: string;
    endAt: string;
    state: string;
    approval_status: string;
    revision: number;
    review_note: string | null;
    items: Offer[];
};
type Item = {
    variantId: string;
    name: string;
    currentPrice: string;
    salePrice: string;
    quota: number;
    perCustomerLimit: number;
};
type Variant = { id: string; sku: string; price: string; product_name: string };
const field = 'w-full rounded border border-input bg-background p-2 text-sm';
const labels: Record<string, string> = {
    DRAFT: 'Nháp',
    PENDING: 'Chờ duyệt',
    REJECTED: 'Bị từ chối',
    APPROVED: 'Đã duyệt',
    SCHEDULED: 'Đã lên lịch',
    LIVE: 'Đang diễn ra',
    ENDED: 'Đã kết thúc',
};
const localTime = (iso: string) =>
    new Date(iso)
        .toLocaleString('sv-SE', { timeZone: 'Asia/Ho_Chi_Minh' })
        .slice(0, 16)
        .replace(' ', 'T');
const displayTime = (iso: string) =>
    new Date(iso).toLocaleString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh' });

export default function Manage() {
    const { auth } = usePage().props;
    const admin = auth.roles.includes('ADMIN');
    const [page, setPage] = useState(1);
    const [approval, setApproval] = useState('');
    const [editing, setEditing] = useState<Campaign | 'new' | null>(null);
    const { data, error, load } = useCommerce<Page<Campaign>>(
        `/api/manage/flash-sales?page=${page}${approval ? `&approval=${approval}` : ''}`,
    );
    return (
        <>
            <Head title="Quản lý Flash Sale" />
            <div className="space-y-5 p-4">
                <h1 className="text-2xl font-bold">Quản lý Flash Sale</h1>
                <div className="mb-5 flex flex-wrap gap-4">
                    <button
                        className={action}
                        onClick={() => setEditing('new')}
                    >
                        Tạo chiến dịch
                    </button>
                    <label>
                        Trạng thái duyệt
                        <select
                            className={field}
                            value={approval}
                            onChange={(event) => {
                                setApproval(event.target.value);
                                setPage(1);
                            }}
                        >
                            <option value="">Tất cả</option>
                            {['DRAFT', 'PENDING', 'APPROVED', 'REJECTED'].map(
                                (state) => (
                                    <option key={state} value={state}>
                                        {labels[state]}
                                    </option>
                                ),
                            )}
                        </select>
                    </label>
                </div>
                <p role="alert">{error}</p>
                {editing && (
                    <Editor
                        key={
                            editing === 'new'
                                ? 'new'
                                : `${editing.id}-${editing.revision}`
                        }
                        campaign={editing === 'new' ? null : editing}
                        onClose={() => setEditing(null)}
                        onSaved={async () => {
                            setEditing(null);
                            await load();
                        }}
                    />
                )}
                {!data && !error && <p>Đang tải chiến dịch…</p>}
                {data?.data.map((campaign) => (
                    <CampaignCard
                        key={`${campaign.id}-${campaign.revision}`}
                        campaign={campaign}
                        admin={admin}
                        onEdit={() => setEditing(campaign)}
                        onSaved={load}
                    />
                ))}
                {data?.data.length === 0 && <p>Chưa có chiến dịch phù hợp.</p>}
                {data && (
                    <Pager page={page} last={data.last_page} onPage={setPage} />
                )}
            </div>
        </>
    );
}

function CampaignCard({
    campaign,
    admin,
    onEdit,
    onSaved,
}: {
    campaign: Campaign;
    admin: boolean;
    onEdit: () => void;
    onSaved: () => Promise<void>;
}) {
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState('');
    const [message, setMessage] = useState('');
    const decide = async (value: string) => {
        setBusy(true);
        try {
            await cartRequest(
                `/api/manage/flash-sales/${campaign.id}/actions`,
                'POST',
                { action: value, revision: campaign.revision, note },
            );
            await onSaved();
        } catch (caught) {
            setMessage(errorMessage(caught));
        } finally {
            setBusy(false);
        }
    };
    const draft = ['DRAFT', 'REJECTED'].includes(campaign.approval_status);
    return (
        <article className="mb-5 space-y-3 rounded-xl bg-card p-5 text-card-foreground">
            <h2 className="text-lg font-bold">
                {campaign.name} · {campaign.shop_name}
            </h2>
            <p>
                {labels[campaign.state]} · {labels[campaign.approval_status]}
            </p>
            <p className="text-sm">
                {displayTime(campaign.startAt)} → {displayTime(campaign.endAt)}
            </p>
            {campaign.review_note && (
                <p className="text-amber-800 dark:text-amber-300">
                    {campaign.review_note}
                </p>
            )}
            <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th className="p-2">Biến thể</th>
                            <th className="p-2">Giá hiện tại / sale</th>
                            <th className="p-2">Đã giữ hoặc bán / quota</th>
                            <th className="p-2">Mỗi khách</th>
                        </tr>
                    </thead>
                    <tbody>
                        {campaign.items.map((item) => (
                            <tr key={item.id} className="border-t">
                                <td className="p-2">
                                    {item.product_name} · {item.sku}
                                </td>
                                <td className="p-2">
                                    {formatPrice(item.current_price)} /{' '}
                                    {formatPrice(item.sale_price)}
                                </td>
                                <td className="p-2">
                                    {item.allocated_quantity} / {item.quota}
                                </td>
                                <td className="p-2">
                                    {item.per_customer_limit}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {admin && campaign.approval_status === 'PENDING' && (
                <label className="block">
                    Lý do từ chối
                    <input
                        className={field}
                        maxLength={1000}
                        value={note}
                        onChange={(event) => setNote(event.target.value)}
                    />
                </label>
            )}
            <div className="flex flex-wrap gap-3">
                {draft && (
                    <>
                        <button
                            disabled={busy}
                            className={action}
                            onClick={onEdit}
                        >
                            Sửa nháp
                        </button>
                        <button
                            disabled={busy}
                            className={action}
                            onClick={() => void decide('submit')}
                        >
                            {admin ? 'Duyệt và lên lịch' : 'Gửi duyệt'}
                        </button>
                    </>
                )}
                {admin && campaign.approval_status === 'PENDING' && (
                    <>
                        <button
                            disabled={busy}
                            className={action}
                            onClick={() => void decide('approve')}
                        >
                            Duyệt
                        </button>
                        <button
                            disabled={busy || !note.trim()}
                            className={action}
                            onClick={() => void decide('reject')}
                        >
                            Từ chối
                        </button>
                    </>
                )}
                {['PENDING', 'APPROVED'].includes(campaign.approval_status) &&
                    new Date(campaign.startAt).getTime() > Date.now() && (
                        <button
                            disabled={busy}
                            className={action}
                            onClick={() => void decide('withdraw')}
                        >
                            Rút về nháp
                        </button>
                    )}
                {campaign.state === 'LIVE' && (
                    <button
                        disabled={busy}
                        className={action}
                        onClick={() => void decide('end')}
                    >
                        Kết thúc sớm
                    </button>
                )}
            </div>
            {message && <p role="alert">{message}</p>}
        </article>
    );
}

function Editor({
    campaign,
    onClose,
    onSaved,
}: {
    campaign: Campaign | null;
    onClose: () => void;
    onSaved: () => Promise<void>;
}) {
    const [shopPage, setShopPage] = useState(1);
    const shops = useCommerce<Page<{ id: string; shop_name: string }>>(
        `/api/manage/flash-sales/shops?page=${shopPage}`,
    );
    const [shop, setShop] = useState(campaign?.shop_id ?? '');
    const [name, setName] = useState(campaign?.name ?? '');
    const [start, setStart] = useState(
        campaign ? localTime(campaign.startAt) : '',
    );
    const [end, setEnd] = useState(campaign ? localTime(campaign.endAt) : '');
    const [items, setItems] = useState<Item[]>(
        campaign?.items.map((item) => ({
            variantId: item.variant_id,
            name: `${item.product_name} · ${item.sku}`,
            currentPrice: String(item.current_price),
            salePrice: String(item.sale_price),
            quota: item.quota,
            perCustomerLimit: item.per_customer_limit,
        })) ?? [],
    );
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const changeItem = (index: number, values: Partial<Item>) =>
        setItems((previous) =>
            previous.map((item, i) =>
                i === index ? { ...item, ...values } : item,
            ),
        );
    const save = async () => {
        setBusy(true);
        setError('');
        try {
            await cartRequest(
                campaign
                    ? `/api/manage/flash-sales/${campaign.id}`
                    : '/api/manage/flash-sales',
                campaign ? 'PUT' : 'POST',
                {
                    shopId: shop,
                    name,
                    startAt: new Date(`${start}:00+07:00`).toISOString(),
                    endAt: new Date(`${end}:00+07:00`).toISOString(),
                    items: items.map(
                        ({
                            variantId,
                            salePrice,
                            quota,
                            perCustomerLimit,
                        }) => ({
                            variantId,
                            salePrice,
                            quota,
                            perCustomerLimit,
                        }),
                    ),
                    ...(campaign ? { revision: campaign.revision } : {}),
                },
            );
            await onSaved();
        } catch (caught) {
            setError(errorMessage(caught));
        } finally {
            setBusy(false);
        }
    };
    return (
        <form
            className="mb-6 rounded-xl border border-kala-blue bg-card p-5 text-card-foreground"
            onSubmit={(event) => {
                event.preventDefault();
                void save();
            }}
        >
            <fieldset className="space-y-4" disabled={busy}>
                <h2 className="text-lg font-semibold">
                    {campaign ? 'Sửa chiến dịch' : 'Chiến dịch mới'}
                </h2>
                <label className="block">
                    Cửa hàng
                    <select
                        className={field}
                        required
                        disabled={campaign !== null}
                        value={shop}
                        onChange={(event) => {
                            setShop(event.target.value);
                            setItems([]);
                        }}
                    >
                        <option value="">Chọn cửa hàng</option>
                        {campaign &&
                            !shops.data?.data.some(
                                (item) => item.id === campaign.shop_id,
                            ) && (
                                <option value={campaign.shop_id}>
                                    {campaign.shop_name}
                                </option>
                            )}
                        {shops.data?.data.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.shop_name}
                            </option>
                        ))}
                    </select>
                </label>
                {shops.error && <p role="alert">{shops.error}</p>}
                {shops.data && shops.data.last_page > 1 && (
                    <Pager
                        page={shopPage}
                        last={shops.data.last_page}
                        onPage={setShopPage}
                    />
                )}
                <label className="block">
                    Tên chiến dịch
                    <input
                        required
                        className={field}
                        maxLength={150}
                        value={name}
                        onChange={(event) => setName(event.target.value)}
                    />
                </label>
                <div className="grid gap-4 sm:grid-cols-2">
                    <label>
                        Bắt đầu
                        <input
                            required
                            className={field}
                            type="datetime-local"
                            value={start}
                            onChange={(event) => setStart(event.target.value)}
                        />
                    </label>
                    <label>
                        Kết thúc
                        <input
                            required
                            className={field}
                            type="datetime-local"
                            value={end}
                            onChange={(event) => setEnd(event.target.value)}
                        />
                    </label>
                </div>
                {shop && (
                    <VariantPicker
                        key={shop}
                        shop={shop}
                        selected={items.map((item) => item.variantId)}
                        onAdd={(variant) =>
                            setItems((previous) => [
                                ...previous,
                                {
                                    variantId: variant.id,
                                    name: `${variant.product_name} · ${variant.sku}`,
                                    currentPrice: String(variant.price),
                                    salePrice: '',
                                    quota: 1,
                                    perCustomerLimit: 1,
                                },
                            ])
                        }
                    />
                )}
                {items.map((item, index) => (
                    <section
                        key={item.variantId}
                        className="space-y-2 rounded border p-3"
                    >
                        <h3 className="font-semibold">{item.name}</h3>
                        <p className="text-sm">
                            Giá hiện tại: {formatPrice(item.currentPrice)}
                        </p>
                        <div className="grid gap-3 sm:grid-cols-3">
                            <label>
                                Giá sale (đ)
                                <input
                                    required
                                    className={field}
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    value={item.salePrice}
                                    onChange={(event) =>
                                        changeItem(index, {
                                            salePrice: event.target.value,
                                        })
                                    }
                                />
                            </label>
                            <label>
                                Quota
                                <input
                                    required
                                    className={field}
                                    type="number"
                                    min={1}
                                    max={100000000}
                                    value={item.quota}
                                    onChange={(event) =>
                                        changeItem(index, {
                                            quota: Number(event.target.value),
                                        })
                                    }
                                />
                            </label>
                            <label>
                                Giới hạn mỗi khách
                                <input
                                    required
                                    className={field}
                                    type="number"
                                    min={1}
                                    max={item.quota}
                                    value={item.perCustomerLimit}
                                    onChange={(event) =>
                                        changeItem(index, {
                                            perCustomerLimit: Number(
                                                event.target.value,
                                            ),
                                        })
                                    }
                                />
                            </label>
                        </div>
                        <button
                            type="button"
                            className="text-sm text-red-700 dark:text-red-400"
                            onClick={() =>
                                setItems((previous) =>
                                    previous.filter(
                                        (entry) =>
                                            entry.variantId !== item.variantId,
                                    ),
                                )
                            }
                        >
                            Bỏ biến thể
                        </button>
                    </section>
                ))}
                {error && <p role="alert">{error}</p>}
                <div className="flex gap-3">
                    <button
                        className={action}
                        disabled={busy || items.length === 0}
                    >
                        Lưu nháp
                    </button>
                    <button
                        type="button"
                        className="rounded border px-4 py-2"
                        onClick={onClose}
                    >
                        Đóng
                    </button>
                </div>
            </fieldset>
        </form>
    );
}

function VariantPicker({
    shop,
    selected,
    onAdd,
}: {
    shop: string;
    selected: string[];
    onAdd: (variant: Variant) => void;
}) {
    const [page, setPage] = useState(1);
    const [q, setQ] = useState('');
    const [search, setSearch] = useState('');
    const { data, error } = useCommerce<Page<Variant>>(
        `/api/manage/flash-sales/variants?shopId=${shop}&page=${page}&q=${encodeURIComponent(search)}`,
    );
    return (
        <section className="space-y-2 border-t pt-4">
            <h3 className="font-semibold">Chọn biến thể đang bán</h3>
            <div className="flex gap-2">
                <input
                    aria-label="Tên sản phẩm hoặc SKU"
                    className={field}
                    maxLength={100}
                    value={q}
                    onChange={(event) => setQ(event.target.value)}
                />
                <button
                    type="button"
                    className={action}
                    onClick={() => {
                        setSearch(q);
                        setPage(1);
                    }}
                >
                    Tìm
                </button>
            </div>
            {error && <p role="alert">{error}</p>}
            <div className="max-h-64 space-y-2 overflow-y-auto">
                {data?.data.map((variant) => (
                    <div
                        key={variant.id}
                        className="flex items-center justify-between gap-3 border-b py-2 text-sm"
                    >
                        <span>
                            {variant.product_name} · {variant.sku} ·{' '}
                            {formatPrice(variant.price)}
                        </span>
                        <button
                            type="button"
                            disabled={
                                selected.includes(variant.id) ||
                                selected.length >= 100
                            }
                            className={action}
                            onClick={() => onAdd(variant)}
                        >
                            {selected.includes(variant.id) ? 'Đã chọn' : 'Thêm'}
                        </button>
                    </div>
                ))}
            </div>
            {data && data.last_page > 1 && (
                <Pager page={page} last={data.last_page} onPage={setPage} />
            )}
        </section>
    );
}
