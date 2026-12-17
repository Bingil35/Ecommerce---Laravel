import { Link } from '@inertiajs/react';
import { RotateCw } from 'lucide-react';
import {
    chip,
    chipActive,
    chipIdle,
} from '@/components/storefront/category-nav';
import { cn } from '@/lib/utils';
import type { PublicBrand } from '@/types';
import type { InertiaLinkProps } from '@inertiajs/react';

type Href = InertiaLinkProps['href'];

/**
 * Chọn một thương hiệu hoặc "Tất cả" (bỏ lọc). Link do trang tạo để giữ danh mục và các bộ lọc khác.
 * selected là danh sách slug trên URL (brand=a,b vẫn được tô đậm từng mục).
 */
export function BrandFilter({
    brands,
    loading,
    failed,
    onRetry,
    selected,
    hrefFor,
}: {
    brands: PublicBrand[] | null;
    loading: boolean;
    failed: boolean;
    onRetry: () => void;
    selected: string[];
    hrefFor: (slug?: string) => Href;
}) {
    if (failed) {
        return (
            <div className="flex flex-wrap items-center gap-2 text-sm text-kala-muted">
                <span>Không tải được danh sách thương hiệu.</span>
                <button
                    type="button"
                    onClick={onRetry}
                    className="inline-flex items-center gap-1 rounded-sm font-medium text-kala-blue outline-none hover:underline focus-visible:ring-2 focus-visible:ring-kala-blue"
                >
                    <RotateCw className="size-3.5" />
                    Thử lại
                </button>
            </div>
        );
    }

    if (loading && brands === null) {
        return (
            <div aria-hidden className="flex gap-2">
                {Array.from({ length: 4 }, (_, i) => (
                    <span
                        key={i}
                        className="h-8 w-20 animate-pulse rounded-full bg-primary/10"
                    />
                ))}
            </div>
        );
    }

    if (!brands || brands.length === 0) {
        return null;
    }

    const items = [
        { slug: undefined, label: 'Tất cả', active: selected.length === 0 },
        ...brands.map((brand) => ({
            slug: brand.slug,
            label: brand.name,
            active: selected.includes(brand.slug),
        })),
    ];

    return (
        <nav
            aria-label="Thương hiệu"
            className="-mx-4 flex items-center gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0"
        >
            <span className="shrink-0 text-sm font-medium text-kala-muted">
                Thương hiệu:
            </span>
            {items.map(({ slug, label, active }) => (
                <Link
                    key={slug ?? ''}
                    href={hrefFor(slug)}
                    aria-current={active ? 'true' : undefined}
                    preserveScroll
                    className={cn(chip, active ? chipActive : chipIdle)}
                >
                    {label}
                </Link>
            ))}
        </nav>
    );
}
