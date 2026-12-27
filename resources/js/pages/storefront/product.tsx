import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, MapPin, Star, Store } from 'lucide-react';
import { useState } from 'react';
import { AddToCart } from '@/components/storefront/add-to-cart';
import { LoadError } from '@/components/storefront/load-error';
import {
    ProductGrid,
    ProductGridSkeleton,
} from '@/components/storefront/product-grid';
import { ProductGallery } from '@/components/storefront/product-gallery';
import { ProductReviews } from '@/components/storefront/product-reviews';
import { SectionHeading } from '@/components/storefront/section-heading';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { VariantPicker } from '@/components/storefront/variant-picker';
import { WishlistButton } from '@/components/storefront/wishlist-button';
import { Skeleton } from '@/components/ui/skeleton';
import { usePublicApi } from '@/hooks/use-public-api';
import {
    findVariant,
    initialSelection,
    selectValue,
} from '@/lib/product-variants';
import type { Selection } from '@/lib/product-variants';
import { discountPercent, formatNumber, formatPrice } from '@/lib/storefront';
import { chatRequest } from '@/lib/chat';
import { inbox } from '@/routes/account';
import { start } from '@/routes/chat';
import { useWishlistStatuses } from '@/lib/wishlist-status';
import { home, products } from '@/routes';
import {
    related as relatedApi,
    show as showApi,
} from '@/routes/api/public/products';
import type { PublicProduct, PublicProductDetail } from '@/types';

export default function ProductPage({ slug }: { slug: string }) {
    const detail = usePublicApi<PublicProductDetail>(showApi.url(slug));
    const product = detail.data;

    return (
        <>
            <Head title={product?.name ?? 'Sản phẩm'} />
            <StorefrontShell>
                {detail.error ? (
                    <LoadError
                        message={detail.error.message}
                        onRetry={
                            detail.error.status === 404
                                ? undefined
                                : detail.retry
                        }
                        showHome
                    />
                ) : product ? (
                    // key: sang sản phẩm khác (ví dụ từ mục liên quan) thì chọn lại biến thể từ đầu.
                    <ProductView key={product.id} product={product} />
                ) : (
                    <ProductSkeleton />
                )}
                {!detail.error && <RelatedProducts slug={slug} />}
            </StorefrontShell>
        </>
    );
}

function ProductView({ product }: { product: PublicProductDetail }) {
    const [selection, setSelection] = useState<Selection>(() =>
        initialSelection(product.variants),
    );
    const variant = findVariant(product.variants, selection);
    const [mediaId, setMediaId] = useState<string | null>(
        variant?.mediaId ?? null,
    );
    const price = variant?.price ?? product.price;
    const comparePrice = variant ? variant.comparePrice : product.comparePrice;
    const discount = price ? discountPercent(price, comparePrice) : null;
    const stock = variant?.availableStock ?? 0;
    const lastCategory = product.categoryTrail.at(-1);
    const isWishlisted = useWishlistStatuses([product.id]);
    // Sản phẩm cũ hoặc dữ liệu mẫu có thể chỉ có ảnh đại diện mà chưa có media.
    const media =
        product.media.length > 0 || !product.thumbnailUrl
            ? product.media
            : [
                  {
                      id: 'thumbnail',
                      type: 'image' as const,
                      url: product.thumbnailUrl,
                      isCover: true,
                  },
              ];

    const choose = (option: number, value: string) => {
        const next = selectValue(product.variants, selection, option, value);
        const chosen = findVariant(product.variants, next);
        setSelection(next);

        // Biến thể có ảnh riêng thì đổi ảnh lớn theo; không có thì quay về ảnh đại diện,
        // để không giữ ảnh của biến thể trước.
        setMediaId(chosen?.mediaId ?? null);
    };

    return (
        <article aria-labelledby="product-name" className="space-y-8">
            <nav aria-label="Đường dẫn" className="text-sm text-kala-muted">
                <ol className="flex flex-wrap items-center gap-1">
                    <li>
                        <Link href={home()} className="hover:text-kala-blue">
                            Trang chủ
                        </Link>
                    </li>
                    {product.categoryTrail.map((category) => (
                        <li
                            key={category.id}
                            className="flex items-center gap-1"
                        >
                            <ChevronRight
                                className="size-3.5"
                                aria-hidden="true"
                            />
                            <Link
                                href={products({
                                    query: { category: category.slug },
                                })}
                                className="hover:text-kala-blue"
                            >
                                {category.name}
                            </Link>
                        </li>
                    ))}
                    <li className="flex min-w-0 items-center gap-1">
                        <ChevronRight
                            className="size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span
                            aria-current="page"
                            className="truncate text-kala-navy"
                        >
                            {product.name}
                        </span>
                    </li>
                </ol>
            </nav>

            {/* min-w-0: dãy ảnh nhỏ cuộn ngang bên trong, không kéo rộng cột trên điện thoại. */}
            <div className="grid grid-cols-1 gap-8 md:grid-cols-2">
                <ProductGallery
                    name={product.name}
                    media={media}
                    activeId={mediaId}
                    onSelect={setMediaId}
                />

                <div className="min-w-0 space-y-5">
                    <div className="space-y-2">
                        {product.tags.length > 0 && (
                            <ul className="flex flex-wrap gap-1.5">
                                {product.tags.map((tag) => (
                                    <li
                                        key={tag.id}
                                        className="rounded-full bg-kala-panel px-2.5 py-0.5 text-xs font-medium text-kala-blue"
                                    >
                                        {tag.name}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <div className="flex items-start justify-between gap-3">
                            <h1
                                id="product-name"
                                className="min-w-0 text-2xl font-bold break-words text-kala-navy"
                            >
                                {product.name}
                            </h1>
                            <WishlistButton
                                productId={product.id}
                                active={isWishlisted(product.id)}
                                size="lg"
                                className="mt-0.5 border border-kala-field-border/70"
                            />
                        </div>
                        <p className="flex items-center gap-1.5 text-sm text-kala-muted">
                            {product.ratingCount > 0 ? (
                                <>
                                    <Star
                                        className="size-4 fill-amber-400 text-amber-400"
                                        aria-hidden="true"
                                    />
                                    <span className="font-medium text-kala-navy">
                                        {Number(product.ratingAverage).toFixed(
                                            1,
                                        )}
                                    </span>
                                    <a
                                        href="#product-reviews"
                                        className="hover:text-kala-blue hover:underline"
                                    >
                                        ({formatNumber(product.ratingCount)}{' '}
                                        đánh giá)
                                    </a>
                                </>
                            ) : (
                                'Chưa có đánh giá'
                            )}
                        </p>
                    </div>

                    <div
                        aria-live="polite"
                        className="space-y-1 rounded-xl bg-white p-4"
                    >
                        <p className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                            <span className="text-3xl font-bold text-kala-blue">
                                {price ? formatPrice(price) : 'Liên hệ'}
                            </span>
                            {discount !== null && comparePrice && (
                                <>
                                    <del className="text-sm text-kala-muted">
                                        {formatPrice(comparePrice)}
                                    </del>
                                    <span className="rounded bg-rose-100 px-1.5 py-0.5 text-xs font-semibold text-rose-600">
                                        -{discount}%
                                    </span>
                                </>
                            )}
                        </p>
                        <p className="text-sm text-kala-muted">
                            {variant ? (
                                <>
                                    SKU:{' '}
                                    <span className="text-kala-navy">
                                        {variant.sku}
                                    </span>
                                    {' · '}
                                    <span
                                        className={
                                            stock > 0
                                                ? 'text-emerald-700'
                                                : 'font-medium text-rose-600'
                                        }
                                    >
                                        {stock > 0
                                            ? `Còn ${formatNumber(stock)} sản phẩm`
                                            : 'Hết hàng'}
                                    </span>
                                </>
                            ) : (
                                'Vui lòng chọn đủ các thuộc tính.'
                            )}
                        </p>
                    </div>

                    {product.options.length > 0 && (
                        <VariantPicker
                            product={product}
                            selection={selection}
                            onSelect={choose}
                        />
                    )}

                    <AddToCart key={variant?.id ?? 'none'} variant={variant} />

                    <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 border-t border-kala-field-border/70 pt-4 text-sm">
                        <dt className="text-kala-muted">Danh mục</dt>
                        <dd>
                            {lastCategory ? (
                                <Link
                                    href={products({
                                        query: { category: lastCategory.slug },
                                    })}
                                    className="text-kala-blue hover:underline"
                                >
                                    {lastCategory.name}
                                </Link>
                            ) : (
                                'Chưa phân loại'
                            )}
                        </dd>
                        {product.brand && (
                            <>
                                <dt className="text-kala-muted">Thương hiệu</dt>
                                <dd>
                                    <Link
                                        href={products({
                                            query: {
                                                brand: product.brand.slug,
                                            },
                                        })}
                                        className="text-kala-blue hover:underline"
                                    >
                                        {product.brand.name}
                                    </Link>
                                </dd>
                            </>
                        )}
                    </dl>

                    <ShopCard product={product} />
                </div>
            </div>

            <section
                aria-labelledby="product-description"
                className="rounded-xl bg-white p-5"
            >
                <h2
                    id="product-description"
                    className="mb-3 text-lg font-semibold text-kala-navy"
                >
                    Mô tả sản phẩm
                </h2>
                {product.description ? (
                    // Mô tả là văn bản thuần: giữ xuống dòng, không bao giờ hiểu là HTML.
                    <p className="text-sm leading-7 break-words whitespace-pre-line text-kala-navy">
                        {product.description}
                    </p>
                ) : (
                    <p className="text-sm text-kala-muted">
                        Người bán chưa thêm mô tả.
                    </p>
                )}
            </section>

            <ProductReviews slug={product.slug} />
        </article>
    );
}

function ShopCard({ product }: { product: PublicProductDetail }) {
    const { shop } = product;
    const { auth } = usePage().props;
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    async function contact() {
        setBusy(true);
        setError('');
        try {
            const { id } = await chatRequest<{ id: string }>(
                start.url(),
                'POST',
                { shopId: shop.id },
            );
            router.visit(
                inbox.url({ query: { thread: id, product: product.slug } }),
            );
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Không thể mở hộp thư.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <section
            aria-label="Cửa hàng"
            className="flex flex-wrap items-center gap-3 rounded-xl border border-kala-field-border/70 bg-white p-3"
        >
            <span className="grid size-12 shrink-0 place-items-center overflow-hidden rounded-full bg-kala-panel text-kala-blue">
                {shop.logoUrl ? (
                    <img
                        src={shop.logoUrl}
                        alt=""
                        className="size-full object-cover"
                    />
                ) : (
                    <Store className="size-5" aria-hidden="true" />
                )}
            </span>
            <div className="min-w-0 flex-1">
                <p className="truncate font-semibold text-kala-navy">
                    {shop.name}
                </p>
                {shop.addressProvince && (
                    <p className="flex items-center gap-1 text-xs text-kala-muted">
                        <MapPin className="size-3.5" aria-hidden="true" />
                        {shop.addressProvince}
                    </p>
                )}
            </div>
            {auth.roles.includes('CUSTOMER') && (
                <button
                    type="button"
                    disabled={busy}
                    className="rounded-full bg-kala-blue px-4 py-2 text-sm font-medium text-white"
                    onClick={contact}
                >
                    {busy ? 'Đang mở…' : 'Nhắn tin cho shop'}
                </button>
            )}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            <Link
                href={products({ query: { shop: shop.slug } })}
                className="shrink-0 rounded-full border border-kala-blue px-3 py-1.5 text-xs font-medium text-kala-blue hover:bg-kala-panel"
            >
                Xem sản phẩm của shop
            </Link>
        </section>
    );
}

function RelatedProducts({ slug }: { slug: string }) {
    const related = usePublicApi<PublicProduct[]>(relatedApi.url(slug));

    if (related.data?.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby="related-products">
            <SectionHeading
                id="related-products"
                title="Sản phẩm cùng danh mục"
            />
            {related.error ? (
                <LoadError
                    message={related.error.message}
                    onRetry={related.retry}
                />
            ) : related.data ? (
                <ProductGrid products={related.data} />
            ) : (
                <ProductGridSkeleton />
            )}
        </section>
    );
}

function ProductSkeleton() {
    return (
        <div aria-hidden className="grid grid-cols-1 gap-8 md:grid-cols-2">
            <Skeleton className="aspect-square rounded-xl" />
            <div className="space-y-4">
                <Skeleton className="h-8 w-3/4" />
                <Skeleton className="h-5 w-1/3" />
                <Skeleton className="h-20 w-full" />
                <Skeleton className="h-10 w-2/3" />
            </div>
        </div>
    );
}
