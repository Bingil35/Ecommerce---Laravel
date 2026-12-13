import { Link } from '@inertiajs/react';
import { Skeleton } from '@/components/ui/skeleton';
import { products } from '@/routes';
import type { PublicCategory } from '@/types';

const row =
    '-mx-4 flex gap-3 overflow-x-auto px-4 pb-2 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0';

export function CategoryStrip({
    categories,
}: {
    categories: PublicCategory[];
}) {
    return (
        <ul className={row}>
            {categories.map((category) => (
                <li key={category.id} className="w-24 shrink-0">
                    <Link
                        href={products({ query: { category: category.slug } })}
                        className="group flex flex-col items-center gap-2 rounded-xl p-1 text-center outline-none focus-visible:ring-2 focus-visible:ring-kala-blue"
                    >
                        <span className="flex size-[72px] items-center justify-center overflow-hidden rounded-xl border border-kala-field-border bg-white p-1.5 shadow-sm transition-shadow group-hover:shadow-md dark:border-border dark:bg-card">
                            {category.imageUrl ? (
                                <img
                                    src={category.imageUrl}
                                    alt=""
                                    loading="lazy"
                                    className="size-full rounded-lg object-cover"
                                />
                            ) : (
                                <span className="flex size-full items-center justify-center rounded-lg bg-muted text-xl font-semibold text-muted-foreground">
                                    {Array.from(
                                        category.name,
                                    )[0]?.toUpperCase()}
                                </span>
                            )}
                        </span>
                        <span className="line-clamp-2 text-sm text-kala-navy group-hover:text-kala-blue dark:text-foreground">
                            {category.name}
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

export function CategoryStripSkeleton({ count = 6 }: { count?: number }) {
    return (
        <div className={row} aria-hidden>
            {Array.from({ length: count }, (_, i) => (
                <div
                    key={i}
                    className="flex w-24 shrink-0 flex-col items-center gap-2 p-1"
                >
                    <Skeleton className="size-[72px] rounded-xl" />
                    <Skeleton className="h-3.5 w-16" />
                </div>
            ))}
        </div>
    );
}
