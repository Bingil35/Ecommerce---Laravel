import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Children, useEffect, useId, useRef, useState } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';

const arrow =
    'absolute top-1/2 z-10 flex size-8 -translate-y-1/2 items-center justify-center rounded-full border border-kala-field-border bg-white text-kala-navy shadow-sm transition hover:border-kala-blue hover:text-kala-blue focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-kala-blue disabled:cursor-default disabled:opacity-35';

export function ProductCarousel({
    children,
    label,
}: {
    children: ReactNode;
    label: string;
}) {
    const id = useId();
    const track = useRef<HTMLDivElement>(null);
    const count = Children.count(children);
    const [position, setPosition] = useState({ previous: false, next: false });

    useEffect(() => {
        const element = track.current;
        if (!element) return;
        const update = () => {
            const previous = element.scrollLeft > 1;
            const next =
                element.scrollLeft + element.clientWidth <
                element.scrollWidth - 1;
            setPosition((current) =>
                current.previous === previous && current.next === next
                    ? current
                    : { previous, next },
            );
        };
        update();
        element.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        const observer =
            typeof ResizeObserver === 'undefined'
                ? null
                : new ResizeObserver(update);
        observer?.observe(element);
        return () => {
            element.removeEventListener('scroll', update);
            window.removeEventListener('resize', update);
            observer?.disconnect();
        };
    }, [count]);

    const move = (direction: number) => {
        const element = track.current;
        const first = element?.firstElementChild;
        if (!element || !first) return;
        const gap = Number.parseFloat(getComputedStyle(element).columnGap) || 0;
        const step = first.getBoundingClientRect().width + gap;
        if (step <= 0) return;
        const visible = Math.max(
            1,
            Math.round((element.clientWidth + gap) / step),
        );
        element.scrollBy({
            left: direction * visible * step,
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)')
                .matches
                ? 'instant'
                : 'smooth',
        });
    };

    const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
        if (event.target !== event.currentTarget) return;
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            move(event.key === 'ArrowLeft' ? -1 : 1);
        }
    };

    return (
        <div className="relative min-w-0">
            <div
                id={id}
                ref={track}
                role="region"
                aria-roledescription="carousel"
                aria-label={label}
                tabIndex={0}
                onKeyDown={onKeyDown}
                className="grid snap-x snap-mandatory [scrollbar-width:none] auto-cols-[calc((100%_-_0.75rem)/2)] grid-flow-col gap-3 overflow-x-auto overscroll-x-contain rounded-lg pb-1 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-kala-blue sm:auto-cols-[calc((100%_-_1.5rem)/3)] lg:auto-cols-[calc((100%_-_3rem)/5)] [&::-webkit-scrollbar]:hidden"
            >
                {Children.map(children, (child, index) => (
                    <div
                        role="group"
                        aria-roledescription="slide"
                        aria-label={`${index + 1} / ${count}`}
                        className="min-w-0 snap-start"
                    >
                        {child}
                    </div>
                ))}
            </div>
            {(position.previous || position.next) && (
                <>
                    <button
                        type="button"
                        aria-label="Xem nhóm sản phẩm trước"
                        aria-controls={id}
                        disabled={!position.previous}
                        className={`${arrow} -left-3`}
                        onClick={() => move(-1)}
                    >
                        <ChevronLeft className="size-4" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        aria-label="Xem nhóm sản phẩm tiếp theo"
                        aria-controls={id}
                        disabled={!position.next}
                        className={`${arrow} -right-3`}
                        onClick={() => move(1)}
                    >
                        <ChevronRight className="size-4" aria-hidden="true" />
                    </button>
                </>
            )}
        </div>
    );
}
