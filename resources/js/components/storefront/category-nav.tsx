import { Link } from '@inertiajs/react';
import { Fragment } from 'react';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';
import { home, products } from '@/routes';
import type { PublicCategory } from '@/types';

/** Đường đi từ danh mục gốc tới danh mục có slug này; rỗng nếu không thấy. */
export function categoryTrail(
    tree: PublicCategory[],
    slug: string,
): PublicCategory[] {
    for (const node of tree) {
        if (node.slug === slug) {
            return [node];
        }
        const rest = categoryTrail(node.children, slug);
        if (rest.length > 0) {
            return [node, ...rest];
        }
    }

    return [];
}

const categoryHref = (slug?: string) =>
    products(slug ? { query: { category: slug } } : undefined);

const crumb =
    'rounded-sm outline-none hover:text-kala-blue focus-visible:ring-2 focus-visible:ring-kala-blue';

export function CategoryBreadcrumb({ trail }: { trail: PublicCategory[] }) {
    const items = [
        { label: 'Kala', href: home() },
        { label: 'Sản phẩm', href: categoryHref() },
        ...trail.map((node) => ({
            label: node.name,
            href: categoryHref(node.slug),
        })),
    ];

    return (
        <nav aria-label="Breadcrumb">
            <ol className="flex flex-wrap items-center gap-x-1.5 text-xs font-semibold tracking-[.16em] text-[#7180c8] uppercase">
                {items.map((item, i) => (
                    <Fragment key={item.label + i}>
                        {i > 0 && <li aria-hidden>/</li>}
                        <li>
                            {i === items.length - 1 && i > 1 ? (
                                <span aria-current="page">{item.label}</span>
                            ) : (
                                <Link href={item.href} className={crumb}>
                                    {item.label}
                                </Link>
                            )}
                        </li>
                    </Fragment>
                ))}
            </ol>
        </nav>
    );
}

const item =
    'block rounded-lg px-3 py-1.5 text-sm outline-none hover:bg-kala-panel hover:text-kala-blue focus-visible:ring-2 focus-visible:ring-kala-blue';
const active = 'bg-kala-panel font-semibold text-kala-blue';

function TreeLevel({
    nodes,
    trail,
    current,
}: {
    nodes: PublicCategory[];
    trail: PublicCategory[];
    current?: string;
}) {
    return (
        <ul className="space-y-0.5">
            {nodes.map((node) => {
                const open = trail.some((t) => t.id === node.id);

                return (
                    <li key={node.id}>
                        <Link
                            href={categoryHref(node.slug)}
                            aria-current={
                                node.slug === current ? 'page' : undefined
                            }
                            className={cn(
                                item,
                                node.slug === current
                                    ? active
                                    : open
                                      ? 'font-medium text-kala-navy'
                                      : 'text-kala-muted',
                            )}
                        >
                            {node.name}
                        </Link>
                        {open && node.children.length > 0 && (
                            <div className="mt-0.5 ml-3 border-l border-kala-field-border pl-2">
                                <TreeLevel
                                    nodes={node.children}
                                    trail={trail}
                                    current={current}
                                />
                            </div>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

/** Cây danh mục bên trái (desktop): mở các nhánh trên đường tới danh mục đang xem. */
export function CategorySidebar({
    tree,
    trail,
}: {
    tree: PublicCategory[];
    trail: PublicCategory[];
}) {
    const current = trail.at(-1)?.slug;

    return (
        <nav aria-label="Danh mục sản phẩm" className="space-y-2">
            <h2 className="px-3 text-sm font-semibold text-kala-navy">
                Danh mục
            </h2>
            <Link
                href={categoryHref()}
                aria-current={current ? undefined : 'page'}
                className={cn(item, current ? 'text-kala-muted' : active)}
            >
                Tất cả sản phẩm
            </Link>
            <TreeLevel nodes={tree} trail={trail} current={current} />
        </nav>
    );
}

export function CategorySidebarSkeleton() {
    return (
        <div className="space-y-3 px-3" aria-hidden>
            <Skeleton className="h-4 w-20" />
            {Array.from({ length: 5 }, (_, i) => (
                <Skeleton key={i} className="h-4 w-32" />
            ))}
        </div>
    );
}

const chip =
    'shrink-0 rounded-full border px-3 py-1 text-sm whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-kala-blue';
const chipIdle =
    'border-kala-field-border bg-white text-kala-navy hover:border-kala-blue hover:text-kala-blue';
const chipActive = 'border-kala-blue bg-kala-blue text-white';

/**
 * Danh mục cha: "Tất cả" + các con. Danh mục lá: "Tất cả" của cha + các anh em,
 * để chuyển qua lại không cần quay lại.
 */
export function SubcategoryChips({ trail }: { trail: PublicCategory[] }) {
    const current = trail.at(-1);
    if (!current) {
        return null;
    }

    const leaf = current.children.length === 0;
    const parent = leaf ? trail.at(-2) : current;
    if (!parent) {
        return null;
    }

    const chips = [
        { slug: parent.slug, label: 'Tất cả' },
        ...parent.children.map((c) => ({ slug: c.slug, label: c.name })),
    ];

    return (
        <nav
            aria-label="Danh mục con"
            className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0"
        >
            {chips.map(({ slug, label }) => (
                <Link
                    key={slug}
                    href={categoryHref(slug)}
                    aria-current={slug === current.slug ? 'page' : undefined}
                    className={cn(
                        chip,
                        slug === current.slug ? chipActive : chipIdle,
                    )}
                >
                    {label}
                </Link>
            ))}
        </nav>
    );
}
