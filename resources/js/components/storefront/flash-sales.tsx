import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { action, Pager } from '@/components/commerce';
import type { Page } from '@/components/commerce';
import { ProductCarousel } from '@/components/storefront/product-carousel';
import { usePublicApi } from '@/hooks/use-public-api';
import { formatPrice } from '@/lib/storefront';
import { cn } from '@/lib/utils';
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
    const [when, setWhen] = useState<'live' | 'upcoming'>('live');
    const [page, setPage] = useState(1);
    const api = usePublicApi<{
        serverNow: string;
        campaigns: Page<FlashCampaign>;
    }>(`/api/public/flash-sales?when=${when}&page=${page}`);
    useEffect(() => {
        const timer = window.setInterval(api.retry, 30000);
        return () => window.clearInterval(timer);
    }, [api.retry]);
    const state = when === 'live' ? 'LIVE' : 'SCHEDULED';
    const previous = api.previousData;
    const data =
        api.data ??
        (previous?.campaigns.current_page === page &&
        previous.campaigns.data.length > 0 &&
        previous.campaigns.data.every((campaign) => campaign.state === state)
            ? previous
            : null);
    const campaigns = data?.campaigns.data.filter(
        (campaign) => campaign.state === state,
    );
    return (
        <section
            aria-labelledby="flash-sale-heading"
            className={cn(
                'min-w-0 space-y-4 rounded-xl bg-rose-50',
                compact ? 'p-3 sm:p-4' : 'p-5',
            )}
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2
                    id="flash-sale-heading"
                    className={cn(
                        'font-bold text-rose-700',
                        compact ? 'text-xl' : 'text-2xl',
                    )}
                >
                    Flash Sale
                </h2>
                {compact ? (
                    <Link
                        href="/flash-sales"
                        className="text-sm text-kala-blue"
                    >
                        Xem tất cả
                    </Link>
                ) : (
                    <div
                        role="group"
                        aria-label="Thời gian Flash Sale"
                        className="flex gap-1 rounded-lg bg-white p-1"
                    >
                        {(
                            [
                                { value: 'live', label: 'Đang diễn ra' },
                                { value: 'upcoming', label: 'Sắp diễn ra' },
                            ] as const
                        ).map((tab) => (
                            <button
                                key={tab.value}
                                type="button"
                                aria-pressed={when === tab.value}
                                onClick={() => {
                                    setWhen(tab.value);
                                    setPage(1);
                                }}
                                className={cn(
                                    'rounded-md px-3 py-2 text-sm font-medium transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-kala-blue',
                                    when === tab.value
                                        ? 'bg-rose-600 text-white'
                                        : 'text-kala-muted hover:bg-rose-50 hover:text-rose-700',
                                )}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </div>
                )}
            </div>
            {api.loading && !data && <p>Đang tải Flash Sale…</p>}
            {api.error && (
                <div role="alert">
                    <p>{api.error.message}</p>
                    <button className={action} onClick={api.retry}>
                        Thử lại
                    </button>
                </div>
            )}
            {campaigns?.length === 0 && (
                <p className="text-sm text-kala-muted">
                    {when === 'live'
                        ? 'Chưa có Flash Sale đang diễn ra.'
                        : 'Chưa có Flash Sale sắp diễn ra.'}
                </p>
            )}
            {compact && data && !!campaigns?.length && (
                <ProductCarousel label="Flash Sale đang diễn ra">
                    {campaigns
                        .flatMap((campaign) => campaign.items)
                        .map((offer) => (
                            <CompactOfferCard
                                key={offer.offerId}
                                offer={offer}
                                live
                                serverNow={data.serverNow}
                                onEnd={api.retry}
                            />
                        ))}
                </ProductCarousel>
            )}
            {!compact &&
                data &&
                campaigns?.map((campaign) => (
                    <div key={campaign.id} className="space-y-3">
                        <h3 className="font-semibold">
                            {campaign.name} ·{' '}
                            {campaign.state === 'LIVE'
                                ? 'Đang diễn ra'
                                : 'Sắp diễn ra'}
                        </h3>
                        <p className="text-sm">
                            {new Date(campaign.startAt).toLocaleString(
                                'vi-VN',
                                {
                                    timeZone: 'Asia/Ho_Chi_Minh',
                                },
                            )}{' '}
                            →{' '}
                            {new Date(campaign.endAt).toLocaleString('vi-VN', {
                                timeZone: 'Asia/Ho_Chi_Minh',
                            })}{' '}
                        </p>
                        {campaign.state === 'SCHEDULED' && (
                            <p>
                                Bắt đầu sau{' '}
                                <Countdown
                                    target={campaign.startAt}
                                    serverNow={data.serverNow}
                                    onEnd={api.retry}
                                />
                            </p>
                        )}
                        <ProductCarousel label={campaign.name}>
                            {campaign.items.map((offer) => (
                                <CompactOfferCard
                                    key={offer.offerId}
                                    offer={offer}
                                    live={campaign.state === 'LIVE'}
                                    serverNow={data.serverNow}
                                    onEnd={api.retry}
                                />
                            ))}
                        </ProductCarousel>
                    </div>
                ))}
            {!compact && data && (
                <Pager
                    page={page}
                    last={data.campaigns.last_page}
                    onPage={setPage}
                />
            )}
        </section>
    );
}

function CompactOfferCard({
    offer,
    live,
    serverNow,
    onEnd,
}: {
    offer: FlashOffer;
    live: boolean;
    serverNow: string;
    onEnd: () => void;
}) {
    const discount = Math.round(
        (1 - Number(offer.salePrice) / Number(offer.originalPrice)) * 100,
    );
    const soldOut = live && offer.purchasableQuantity === 0;
    return (
        <article className="relative flex h-full flex-col rounded-lg bg-white p-2 text-kala-navy">
            <span
                className={cn(
                    'absolute top-3 left-3 z-10 rounded px-1.5 py-0.5 text-[10px] font-semibold text-white',
                    live ? 'bg-rose-600' : 'bg-kala-blue',
                )}
            >
                {live ? 'Flash Sale' : 'Sắp diễn ra'}
            </span>
            {discount > 0 && (
                <span className="absolute top-3 right-3 z-10 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-rose-700">
                    -{discount}%
                </span>
            )}
            <div className="aspect-square overflow-hidden rounded-md bg-kala-page">
                {offer.thumbnailUrl && (
                    <img
                        className="size-full object-cover"
                        src={offer.thumbnailUrl}
                        alt=""
                        loading="lazy"
                    />
                )}
            </div>
            <h4 className="mt-2 min-h-9 text-xs leading-[18px] font-medium">
                <Link
                    href={`/products/${encodeURIComponent(offer.productSlug)}`}
                    className="line-clamp-2 outline-none after:absolute after:inset-0 after:rounded-lg hover:text-kala-blue focus-visible:after:ring-2 focus-visible:after:ring-kala-blue"
                >
                    {offer.productName}
                </Link>
            </h4>
            <div className="mt-1 flex flex-wrap items-baseline gap-x-1">
                <strong className="text-base font-bold text-rose-700">
                    {formatPrice(offer.salePrice)}
                </strong>
                <del className="text-[10px] text-kala-muted">
                    {formatPrice(offer.originalPrice)}
                </del>
            </div>
            <p className="mt-auto pt-1 text-[10px] text-kala-muted">
                {live ? 'Còn ' : 'Bắt đầu sau '}
                <Countdown
                    target={live ? offer.endAt : offer.startAt}
                    serverNow={serverNow}
                    onEnd={onEnd}
                />
            </p>
            <div
                className="relative mt-1.5 h-4 overflow-hidden rounded-full bg-rose-100"
                role="progressbar"
                aria-label={`Quota Flash Sale, tối đa ${offer.perCustomerLimit} mỗi khách`}
                aria-valuemin={0}
                aria-valuemax={offer.quota}
                aria-valuenow={offer.quota - offer.remainingQuota}
                aria-valuetext={`Còn ${offer.remainingQuota} / ${offer.quota} suất`}
            >
                <div
                    aria-hidden="true"
                    className="absolute inset-y-0 left-0 bg-rose-500"
                    style={{
                        width: `${((offer.quota - offer.remainingQuota) / offer.quota) * 100}%`,
                    }}
                />
                <span className="absolute inset-0 text-center text-[10px] leading-4 font-semibold text-rose-950">
                    {soldOut
                        ? 'Hết suất mua'
                        : live
                          ? `Còn ${offer.remainingQuota} / ${offer.quota} suất`
                          : `${offer.quota} suất ưu đãi`}
                </span>
            </div>
        </article>
    );
}
