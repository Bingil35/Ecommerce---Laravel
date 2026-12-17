import { Link } from '@inertiajs/react';
import { Fragment } from 'react';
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

/** Bộ lọc khác danh mục (thương hiệu, cửa hàng, ...) giữ nguyên khi chuyển danh mục. */
export type KeptFilters = Record<string, string>;

/** Link tới danh mục, giữ các bộ lọc khác và về trang 1 (keep không chứa category, page). */
export const categoryHref = (slug?: string, keep: KeptFilters = {}) =>
    products({ query: slug ? { ...keep, category: slug } : keep });

const crumb =
    'rounded-sm outline-none hover:text-kala-blue focus-visible:ring-2 focus-visible:ring-kala-blue';

export function CategoryBreadcrumb({
    trail,
    keep,
}: {
    trail: PublicCategory[];
    keep?: KeptFilters;
}) {
    const items = [
        { label: 'Kala', href: home() },
        { label: 'Sản phẩm', href: categoryHref(undefined, keep) },
        ...trail.map((node) => ({
            label: node.name,
            href: categoryHref(node.slug, keep),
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

export const chip =
    'shrink-0 rounded-full border px-3 py-1 text-sm whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-kala-blue';
export const chipIdle =
    'border-kala-field-border bg-white text-kala-navy hover:border-kala-blue hover:text-kala-blue';
export const chipActive = 'border-kala-blue bg-kala-blue text-white';

/**
 * Danh mục cha: "Tất cả" + các con. Danh mục lá: "Tất cả" của cha + các anh em,
 * để chuyển qua lại không cần quay lại.
 */
export function SubcategoryChips({
    trail,
    keep,
}: {
    trail: PublicCategory[];
    keep?: KeptFilters;
}) {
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
                    href={categoryHref(slug, keep)}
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
