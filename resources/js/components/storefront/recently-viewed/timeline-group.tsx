import { useId } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Khung trắng viền bo chứa các dòng, ngăn cách bằng đường kẻ 1px. */
export const ROW_LIST =
    'divide-y divide-[#EEF1F9] overflow-hidden rounded-[14px] border border-[#E2E8F5] bg-white';

/**
 * Một ngày trên timeline: đường dọc bên trái, chấm tròn, tiêu đề ngày ("Hôm nay", "Hôm qua", "18/12/2026")
 * và dòng phụ, rồi danh sách các dòng sản phẩm của ngày đó.
 */
export function TimelineGroup({
    heading,
    subheading,
    last = false,
    children,
}: {
    heading: string;
    subheading: string;
    /** Nhóm cuối: đường dọc dừng ở cuối danh sách. */
    last?: boolean;
    children: ReactNode;
}) {
    const headingId = useId();

    return (
        <section aria-labelledby={headingId} className="relative pb-6 pl-7">
            <span
                aria-hidden
                className={cn(
                    'absolute top-2 left-[5px] w-0.5 bg-[#DDE3F4]',
                    last ? 'bottom-6' : '-bottom-2',
                )}
            />
            <span
                aria-hidden
                className="absolute top-1.5 left-0 size-3 rounded-full bg-kala-blue ring-4 ring-kala-page"
            />
            <div className="mb-3">
                <h2
                    id={headingId}
                    className="text-base leading-6 font-bold text-kala-navy"
                >
                    {heading}
                </h2>
                <p className="text-xs text-kala-muted">{subheading}</p>
            </div>
            <ul className={ROW_LIST}>{children}</ul>
        </section>
    );
}
