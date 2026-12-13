import { Link } from '@inertiajs/react';
import { CircleAlert, RotateCw } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

export function LoadError({
    message,
    onRetry,
    showHome = false,
}: {
    message: string;
    onRetry?: () => void;
    showHome?: boolean;
}) {
    return (
        <div
            role="alert"
            className="flex flex-col items-center gap-3 rounded-xl border border-kala-field-border bg-white px-6 py-12 text-center dark:border-border dark:bg-card"
        >
            <CircleAlert className="size-9 text-red-500" />
            <p className="text-sm text-kala-navy dark:text-foreground">
                {message}
            </p>
            <div className="flex gap-2">
                {onRetry && (
                    <Button
                        type="button"
                        onClick={onRetry}
                        className="rounded-full bg-kala-blue text-white hover:bg-kala-blue-hover"
                    >
                        <RotateCw />
                        Thử lại
                    </Button>
                )}
                {showHome && (
                    <Button asChild variant="outline" className="rounded-full">
                        <Link href={home()}>Về trang chủ</Link>
                    </Button>
                )}
            </div>
        </div>
    );
}

export function EmptyState({ message }: { message: string }) {
    return (
        <p className="rounded-xl border border-dashed border-kala-field-border bg-white/60 px-6 py-10 text-center text-sm text-kala-muted dark:border-border dark:bg-card dark:text-muted-foreground">
            {message}
        </p>
    );
}
