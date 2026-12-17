import { AlertCircle } from 'lucide-react';

/** Lỗi chung của form (không thuộc riêng trường nào). */
export function FormAlert({ message }: { message: string | null }) {
    return message ? (
        <div
            role="alert"
            className="mb-5 flex gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/50 dark:text-red-200"
        >
            <AlertCircle
                className="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            <p>{message}</p>
        </div>
    ) : null;
}
