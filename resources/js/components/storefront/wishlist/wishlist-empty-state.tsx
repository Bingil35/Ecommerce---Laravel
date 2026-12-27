import { Link } from '@inertiajs/react';
import { Heart, SearchX } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

/**
 * Trạng thái rỗng: "empty" khi wishlist chưa có gì, "no-match" khi tìm/lọc không ra kết quả.
 */
export function WishlistEmptyState({
    kind,
    onClearFilters,
}: {
    kind: 'empty' | 'no-match';
    onClearFilters?: () => void;
}) {
    const empty = kind === 'empty';
    const Icon = empty ? Heart : SearchX;

    return (
        <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed border-kala-field-border bg-white/70 px-6 py-14 text-center">
            <Icon
                aria-hidden
                className="size-14 text-rose-300"
                fill={empty ? 'currentColor' : 'none'}
                strokeWidth={1.5}
            />
            <h2 className="text-lg font-semibold text-kala-navy">
                {empty
                    ? 'Chưa có sản phẩm yêu thích'
                    : 'Không tìm thấy sản phẩm phù hợp'}
            </h2>
            <p className="max-w-sm text-sm text-kala-muted">
                {empty
                    ? 'Bấm vào biểu tượng trái tim trên sản phẩm để lưu lại những món bạn thích và xem lại bất cứ lúc nào.'
                    : 'Thử đổi từ khóa, danh mục hoặc bộ lọc khác.'}
            </p>
            {empty ? (
                <Button
                    asChild
                    className="mt-1 rounded-full bg-kala-blue text-white hover:bg-kala-blue-hover"
                >
                    <Link href={home()}>Khám phá sản phẩm</Link>
                </Button>
            ) : (
                <Button
                    type="button"
                    variant="outline"
                    onClick={onClearFilters}
                    className="mt-1 rounded-full"
                >
                    Xóa bộ lọc
                </Button>
            )}
        </div>
    );
}
