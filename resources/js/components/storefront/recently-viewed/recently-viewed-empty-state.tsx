import { Link } from '@inertiajs/react';
import { History, SearchX } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

/**
 * Trạng thái rỗng: "empty" khi chưa xem sản phẩm nào, "no-match" khi tìm kiếm không ra kết quả.
 */
export function RecentlyViewedEmptyState({
    kind,
    onClearSearch,
}: {
    kind: 'empty' | 'no-match';
    onClearSearch?: () => void;
}) {
    const empty = kind === 'empty';
    const Icon = empty ? History : SearchX;

    return (
        <div className="flex flex-col items-center gap-3 rounded-[14px] border border-dashed border-[#E2E8F5] bg-white/70 px-6 py-14 text-center">
            <Icon
                aria-hidden
                className="size-14 text-kala-blue/40"
                strokeWidth={1.5}
            />
            <h2 className="text-lg font-semibold text-kala-navy">
                {empty
                    ? 'Bạn chưa xem sản phẩm nào'
                    : 'Không tìm thấy sản phẩm phù hợp'}
            </h2>
            <p className="max-w-sm text-sm text-kala-muted">
                {empty
                    ? 'Những sản phẩm bạn mở xem sẽ được lưu ở đây để xem lại nhanh.'
                    : 'Thử tìm với từ khóa khác.'}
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
                    onClick={onClearSearch}
                    className="mt-1 rounded-full"
                >
                    Xóa bộ lọc
                </Button>
            )}
        </div>
    );
}
