import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

type Pagination = {
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type InventoryPage<T> = Pagination & { data: T[] };

export default function InventoryPagination({ page }: { page: Pagination }) {
    if (page.last_page < 2) {
        return null;
    }

    return (
        <nav
            aria-label="Phân trang"
            className="flex flex-wrap items-center justify-end gap-3 text-sm"
        >
            <span>
                Trang {page.current_page} / {page.last_page}
            </span>
            {page.prev_page_url && (
                <Button asChild variant="outline" size="sm">
                    <Link href={page.prev_page_url}>Trang trước</Link>
                </Button>
            )}
            {page.next_page_url && (
                <Button asChild variant="outline" size="sm">
                    <Link href={page.next_page_url}>Trang sau</Link>
                </Button>
            )}
        </nav>
    );
}
