import type { ReactNode } from 'react';

export function SectionHeading({
    id,
    title,
    subtitle,
    action,
}: {
    id: string;
    title: string;
    subtitle?: string;
    action?: ReactNode;
}) {
    return (
        <div className="mb-4 flex items-end justify-between gap-4">
            <div>
                <h2
                    id={id}
                    className="text-xl font-semibold text-kala-navy dark:text-foreground"
                >
                    {title}
                </h2>
                {subtitle && (
                    <p className="mt-0.5 text-xs text-kala-muted sm:text-sm dark:text-muted-foreground">
                        {subtitle}
                    </p>
                )}
            </div>
            {action}
        </div>
    );
}
