import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';
import type { PublicBanner } from '@/types';

const INTERVAL_MS = 5000;

const arrow =
    'absolute top-1/2 flex size-9 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-kala-navy shadow outline-none hover:bg-white focus-visible:ring-2 focus-visible:ring-kala-blue';

export function BannerCarousel({ banners }: { banners: PublicBanner[] }) {
    const [index, setIndex] = useState(0);
    const [paused, setPaused] = useState(false);
    const count = banners.length;

    useEffect(() => {
        const reduced = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        ).matches;
        if (count < 2 || paused || reduced) {
            return;
        }
        const timer = window.setTimeout(
            () => setIndex((i) => (i + 1) % count),
            INTERVAL_MS,
        );

        return () => window.clearTimeout(timer);
    }, [count, paused, index]);

    if (count === 0) {
        return null;
    }
    const current = index % count;
    const go = (step: number) => setIndex((current + step + count) % count);

    return (
        <section
            aria-roledescription="carousel"
            aria-label="Banner khuyến mãi"
            className="relative aspect-[3/1] overflow-hidden rounded-2xl bg-kala-panel dark:bg-muted"
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
            onFocus={() => setPaused(true)}
            onBlur={() => setPaused(false)}
        >
            {banners.map((banner, i) => (
                <img
                    key={banner.id}
                    src={banner.imageUrl}
                    alt={banner.title ?? ''}
                    aria-hidden={i !== current}
                    loading={i === 0 ? 'eager' : 'lazy'}
                    className={cn(
                        'absolute inset-0 size-full object-cover transition-opacity duration-500',
                        i === current ? 'opacity-100' : 'opacity-0',
                    )}
                />
            ))}
            {count > 1 && (
                <>
                    <button
                        type="button"
                        aria-label="Banner trước"
                        onClick={() => go(-1)}
                        className={cn(arrow, 'left-3')}
                    >
                        <ChevronLeft className="size-5" />
                    </button>
                    <button
                        type="button"
                        aria-label="Banner sau"
                        onClick={() => go(1)}
                        className={cn(arrow, 'right-3')}
                    >
                        <ChevronRight className="size-5" />
                    </button>
                    <div className="absolute bottom-3 left-1/2 flex -translate-x-1/2 items-center gap-1.5">
                        {banners.map((banner, i) => (
                            <button
                                key={banner.id}
                                type="button"
                                aria-label={`Banner ${i + 1}`}
                                aria-current={i === current}
                                onClick={() => setIndex(i)}
                                className={cn(
                                    'h-1.5 rounded-full bg-white/60 transition-all outline-none focus-visible:ring-2 focus-visible:ring-white',
                                    i === current ? 'w-5 bg-white' : 'w-1.5',
                                )}
                            />
                        ))}
                    </div>
                    <span
                        aria-live="polite"
                        className="absolute right-3 bottom-3 rounded-full bg-black/40 px-2 py-0.5 text-xs text-white"
                    >
                        {current + 1} / {count}
                    </span>
                </>
            )}
        </section>
    );
}

export function BannerSkeleton() {
    return <Skeleton className="aspect-[3/1] w-full rounded-2xl" />;
}
