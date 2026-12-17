import { Head, Link, usePage } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    PackageOpen,
    ShoppingBag,
} from 'lucide-react';
import { useState } from 'react';
import Pagination from '@/components/inventory/pagination';
import type { InventoryPage } from '@/components/inventory/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { dashboard, home, login, register, productMedia } from '@/routes';
import { index as catalog } from '@/routes/admin/catalog';

type Banner = { id: string; name: string; image_url: string };
type Option = {
    id: string;
    name: string;
    image_url: string | null;
    slug: string;
};
type Product = {
    id: string;
    name: string;
    category_id: string | null;
    brand_id: string | null;
};
type Props = {
    banners: Banner[];
    categories: (Option & { path: string[] })[];
    brands: Option[];
    products: InventoryPage<Product>;
    tags: Record<string, string[]>;
    covers: Record<string, string>;
    prices: Record<string, { price: string; compare_at_price: string | null }>;
    filters: { category: string; brand: string };
};

function Banners({ banners }: { banners: Banner[] }) {
    const [index, setIndex] = useState(0);
    const banner = banners[index] ?? banners[0];
    if (!banner) return null;
    return (
        <section
            aria-label="Banner"
            className="relative overflow-hidden rounded-2xl bg-muted"
        >
            <img
                src={banner.image_url}
                alt={banner.name}
                className="max-h-96 w-full object-contain"
            />
            {banners.length > 1 && (
                <div className="absolute right-3 bottom-3 flex items-center gap-3 rounded-full bg-background/95 p-1 text-xs font-medium shadow">
                    <Button
                        variant="ghost"
                        size="icon"
                        className="rounded-full"
                        aria-label="Banner trước"
                        onClick={() =>
                            setIndex(
                                (index + banners.length - 1) % banners.length,
                            )
                        }
                    >
                        <ChevronLeft />
                    </Button>
                    <span aria-live="polite">
                        {index + 1} / {banners.length}
                    </span>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="rounded-full"
                        aria-label="Banner sau"
                        onClick={() => setIndex((index + 1) % banners.length)}
                    >
                        <ChevronRight />
                    </Button>
                </div>
            )}
        </section>
    );
}

function Navigation({
    title,
    items,
    field,
    filters,
}: {
    title: string;
    items: (Option & { path?: string[] })[];
    field: keyof Props['filters'];
    filters: Props['filters'];
}) {
    if (!items.length) return null;
    const href = (slug: string) =>
        home({ query: { ...filters, [field]: slug } });
    return (
        <nav aria-label={title} className="space-y-3">
            <h2 className="font-semibold">{title}</h2>
            <div
                className={cn(
                    'flex flex-wrap gap-2',
                    field === 'category' && 'md:flex-col md:gap-1',
                )}
            >
                <Button
                    asChild
                    className="justify-start"
                    variant={filters[field] ? 'ghost' : 'secondary'}
                >
                    <Link href={href('')}>Tất cả</Link>
                </Button>
                {items.map((item) => (
                    <Link
                        key={item.id}
                        href={href(item.slug)}
                        aria-current={
                            filters[field] === item.slug ? 'page' : undefined
                        }
                        style={
                            item.path
                                ? {
                                      marginLeft:
                                          Math.min(4, item.path.length - 1) *
                                          14,
                                  }
                                : undefined
                        }
                        className={cn(
                            'flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium wrap-anywhere hover:bg-muted',
                            field === 'brand' && 'border',
                            filters[field] === item.slug &&
                                'bg-primary text-primary-foreground hover:bg-primary/90',
                        )}
                    >
                        {item.image_url && (
                            <img
                                src={item.image_url}
                                alt=""
                                className="size-7 rounded bg-white object-contain"
                            />
                        )}
                        {item.name}
                    </Link>
                ))}
            </div>
        </nav>
    );
}

export default function Welcome({
    banners,
    categories,
    brands,
    products,
    tags,
    covers,
    prices,
    filters,
}: Props) {
    const { auth, name } = usePage().props;
    const selected = categories.find((c) => c.slug === filters.category);
    const brand = brands.find((b) => b.slug === filters.brand);
    return (
        <>
            <Head title="Cửa hàng" />
            <div className="mx-auto max-w-6xl space-y-7 px-4 pb-14 sm:px-7">
                <header className="flex flex-wrap items-center justify-between gap-3 border-b py-5">
                    <Link
                        href={home()}
                        className="flex items-center gap-2 text-xl font-bold tracking-tight"
                    >
                        <ShoppingBag />
                        {name}
                    </Link>
                    <nav className="flex items-center gap-2">
                        {auth.user ? (
                            <Button asChild>
                                <Link
                                    href={
                                        auth.roles.includes('ADMIN')
                                            ? catalog()
                                            : dashboard()
                                    }
                                >
                                    {auth.roles.includes('ADMIN')
                                        ? 'Quản lý nội dung'
                                        : 'Bảng điều khiển'}
                                </Link>
                            </Button>
                        ) : (
                            <>
                                <Button variant="ghost" asChild>
                                    <Link href={login()}>Đăng nhập</Link>
                                </Button>
                                <Button asChild>
                                    <Link href={register()}>Đăng ký</Link>
                                </Button>
                            </>
                        )}
                    </nav>
                </header>
                <Banners banners={banners} />
                <div className="flex flex-col gap-8 md:flex-row">
                    {categories.length > 0 && (
                        <aside className="shrink-0 md:w-56">
                            <Navigation
                                title="Danh mục"
                                items={categories}
                                field="category"
                                filters={filters}
                            />
                        </aside>
                    )}
                    <main className="min-w-0 flex-1 space-y-6">
                        <Navigation
                            title="Thương hiệu"
                            items={brands}
                            field="brand"
                            filters={filters}
                        />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h1 className="text-2xl font-semibold">
                                {[selected?.name, brand?.name]
                                    .filter(Boolean)
                                    .join(' · ') || 'Tất cả sản phẩm'}
                            </h1>
                            {(brand || selected) && (
                                <Button asChild variant="link">
                                    <Link href={home()}>Bỏ bộ lọc</Link>
                                </Button>
                            )}
                        </div>
                        {products.data.length === 0 ? (
                            <div className="grid justify-items-center gap-3 rounded-xl border border-dashed bg-muted/30 py-16 text-sm text-muted-foreground">
                                <PackageOpen className="size-9" />
                                Chưa có sản phẩm để hiển thị.
                            </div>
                        ) : (
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {products.data.map((product) => (
                                    <article
                                        key={product.id}
                                        className="space-y-3 rounded-xl border p-5 wrap-anywhere shadow-xs"
                                    >
                                        {covers[product.id] && (
                                            <img
                                                loading="lazy"
                                                className="aspect-square w-full rounded-lg object-contain"
                                                src={productMedia.url(
                                                    covers[product.id],
                                                )}
                                                alt={product.name}
                                            />
                                        )}
                                        <p className="text-sm text-muted-foreground">
                                            {[
                                                brands.find(
                                                    (b) =>
                                                        b.id ===
                                                        product.brand_id,
                                                )?.name,
                                                categories.find(
                                                    (c) =>
                                                        c.id ===
                                                        product.category_id,
                                                )?.name,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                        <h2 className="font-semibold">
                                            {product.name}
                                        </h2>
                                        {prices[product.id] && (
                                            <p className="text-sm font-semibold">
                                                {Number(
                                                    prices[product.id].price,
                                                ).toLocaleString('vi-VN')}{' '}
                                                ₫
                                                {prices[product.id]
                                                    .compare_at_price && (
                                                    <del className="ml-2 font-normal text-muted-foreground">
                                                        {Number(
                                                            prices[product.id]
                                                                .compare_at_price,
                                                        ).toLocaleString(
                                                            'vi-VN',
                                                        )}{' '}
                                                        ₫
                                                    </del>
                                                )}
                                            </p>
                                        )}
                                        <div className="flex flex-wrap gap-1">
                                            {tags[product.id]?.map((tag) => (
                                                <Badge
                                                    key={tag}
                                                    variant="secondary"
                                                >
                                                    {tag}
                                                </Badge>
                                            ))}
                                        </div>
                                    </article>
                                ))}
                            </div>
                        )}
                        <Pagination page={products} />
                    </main>
                </div>
            </div>
        </>
    );
}
