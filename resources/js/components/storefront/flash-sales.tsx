import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { action, Pager } from '@/components/commerce';
import type { Page } from '@/components/commerce';
import { usePublicApi } from '@/hooks/use-public-api';
import { formatPrice } from '@/lib/storefront';
import type { FlashCampaign, FlashOffer } from '@/types/flash-sale';

export function Countdown({
    target,
    serverNow,
    onEnd,
}: {
    target: string;
    serverNow?: string;
    onEnd?: () => void;
}) {
    const [seconds, setSeconds] = useState<number | null>(null);
    const callback = useRef(onEnd);
    callback.current = onEnd;
    useEffect(() => {
        const offset = serverNow ? Date.parse(serverNow) - Date.now() : 0;
        let called = false;
        const tick = () => {
            const remaining = Math.max(
                0,
                Math.ceil((Date.parse(target) - Date.now() - offset) / 1000),
            );
            setSeconds(remaining);
            if (remaining === 0 && !called) {
                called = true;
                callback.current?.();
            }
        };
        tick();
        const timer = window.setInterval(tick, 1000);
        return () => window.clearInterval(timer);
    }, [target, serverNow]);
    if (seconds === null) return <span>Đang đồng bộ thời gian…</span>;
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const rest = seconds % 60;
    return (
        <time
            dateTime={target}
            aria-label={`Còn ${hours} giờ ${minutes} phút ${rest} giây`}
            className="font-mono font-semibold tabular-nums"
        >
            {String(hours).padStart(2, '0')}:{String(minutes).padStart(2, '0')}:
            {String(rest).padStart(2, '0')}
        </time>
    );
}

export function OfferStatus({
    offer,
    serverNow,
    onEnd,
}: {
    offer: FlashOffer;
    serverNow?: string;
    onEnd?: () => void;
}) {
    return (
        <div className="space-y-1 text-sm">
            <p>
                Kết thúc sau{' '}
                <Countdown
                    target={offer.endAt}
                    serverNow={serverNow ?? offer.serverNow}
                    onEnd={onEnd}
                />
            </p>
            <p>
                Còn {offer.remainingQuota} / {offer.quota} suất · Tối đa{' '}
                {offer.perCustomerLimit} mỗi khách
            </p>
            <progress
                className="h-2 w-full accent-rose-500"
                max={offer.quota}
                value={offer.quota - offer.remainingQuota}
                aria-label="Tiến độ quota Flash Sale"
            />
        </div>
    );
}

export function FlashSaleSection({ compact = false }: { compact?: boolean }) {
    const [when, setWhen] = useState('all');
    const [page, setPage] = useState(1);
    const api = usePublicApi<{
        serverNow: string;
        campaigns: Page<FlashCampaign>;
    }>(`/api/public/flash-sales?when=${when}&page=${page}`);
    useEffect(() => {
        const timer = window.setInterval(api.retry, 30000);
        return () => window.clearInterval(timer);
    }, [api.retry]);
    return (
        <section
            aria-labelledby="flash-sale-heading"
            className="space-y-4 rounded-xl bg-rose-50 p-5"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2
                    id="flash-sale-heading"
                    className="text-2xl font-bold text-rose-700"
                >
                    Flash Sale
                </h2>
                {compact ? (
                    <Link href="/flash-sales" className="text-kala-blue">
                        Xem tất cả
                    </Link>
                ) : (
                    <label>
                        Thời gian
                        <select
                            className="ml-2 rounded border bg-white p-2"
                            value={when}
                            onChange={(event) => {
                                setWhen(event.target.value);
                                setPage(1);
                            }}
                        >
                            <option value="all">Hiện tại và sắp diễn ra</option>
                            <option value="live">Đang diễn ra</option>
                            <option value="upcoming">Sắp diễn ra</option>
                        </select>
                    </label>
                )}
            </div>
            {api.loading && !api.data && <p>Đang tải Flash Sale…</p>}
            {api.error && (
                <div role="alert">
                    <p>{api.error.message}</p>
                    <button className={action} onClick={api.retry}>
                        Thử lại
                    </button>
                </div>
            )}
            {api.data?.campaigns.data.length === 0 && (
                <p>Chưa có chiến dịch phù hợp.</p>
            )}
            {(compact
                ? api.data?.campaigns.data.slice(0, 2)
                : api.data?.campaigns.data
            )?.map((campaign) => (
                <div key={campaign.id} className="space-y-3">
                    <h3 className="font-semibold">
                        {campaign.name} ·{' '}
                        {campaign.state === 'LIVE'
                            ? 'Đang diễn ra'
                            : 'Sắp diễn ra'}
                    </h3>
                    <p className="text-sm">
                        {new Date(campaign.startAt).toLocaleString('vi-VN', {
                            timeZone: 'Asia/Ho_Chi_Minh',
                        })}{' '}
                        →{' '}
                        {new Date(campaign.endAt).toLocaleString('vi-VN', {
                            timeZone: 'Asia/Ho_Chi_Minh',
                        })}{' '}
                        (giờ Việt Nam)
                    </p>
                    {campaign.state === 'SCHEDULED' && (
                        <p>
                            Bắt đầu sau{' '}
                            <Countdown
                                target={campaign.startAt}
                                serverNow={api.data?.serverNow}
                                onEnd={api.retry}
                            />
                        </p>
                    )}
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {(compact
                            ? campaign.items.slice(0, 3)
                            : campaign.items
                        ).map((offer) => (
                            <OfferCard
                                key={offer.offerId}
                                offer={offer}
                                live={campaign.state === 'LIVE'}
                                serverNow={api.data?.serverNow}
                                onEnd={api.retry}
                            />
                        ))}
                    </div>
                </div>
            ))}
            {!compact && api.data && (
                <Pager
                    page={page}
                    last={api.data.campaigns.last_page}
                    onPage={setPage}
                />
            )}
        </section>
    );
}

function OfferCard({
    offer,
    live,
    serverNow,
    onEnd,
}: {
    offer: FlashOffer;
    live: boolean;
    serverNow?: string;
    onEnd: () => void;
}) {
    return (
        <article className="space-y-3 rounded-xl bg-white p-4">
            {offer.thumbnailUrl && (
                <img
                    className="aspect-square w-full rounded object-cover"
                    src={offer.thumbnailUrl}
                    alt=""
                    loading="lazy"
                />
            )}
            <h4 className="font-semibold">
                <Link
                    href={`/products/${encodeURIComponent(offer.productSlug)}`}
                >
                    {offer.productName}
                </Link>
            </h4>
            <p className="text-xs text-kala-muted">
                {offer.shopName} · {offer.sku}
            </p>
            <p>
                <strong className="text-xl text-rose-700">
                    {formatPrice(offer.salePrice)}
                </strong>{' '}
                <del className="text-sm text-kala-muted">
                    {formatPrice(offer.originalPrice)}
                </del>
            </p>
            {live ? (
                <OfferStatus
                    offer={offer}
                    serverNow={serverNow}
                    onEnd={onEnd}
                />
            ) : (
                <p className="text-sm">
                    Quota {offer.quota} · Tối đa {offer.perCustomerLimit} mỗi
                    khách
                </p>
            )}
            <Link
                className="inline-block rounded bg-kala-blue px-4 py-2 text-sm text-white"
                href={`/products/${encodeURIComponent(offer.productSlug)}`}
            >
                {live
                    ? offer.purchasableQuantity > 0
                        ? 'Chọn biến thể để mua'
                        : 'Xem sản phẩm · Hết suất mua'
                    : 'Xem sản phẩm'}
            </Link>
        </article>
    );
}
