import { router, useForm } from '@inertiajs/react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { selectClass } from '@/components/admin/management-filters';

export default function StatusDialog({
    title,
    children,
    url,
    current,
    version,
    states,
    allowed,
    noteStates = [],
    readOnly = false,
    close,
}: {
    title: string;
    children: React.ReactNode;
    url: string;
    current: string;
    version: string;
    states: Record<string, string>;
    allowed: string[];
    noteStates?: string[];
    readOnly?: boolean;
    close: () => void;
}) {
    const form = useForm({ status: current, version, note: '' });
    const sending = useRef(false);
    const needNote = noteStates.includes(form.data.status);
    function submit(event: FormEvent) {
        event.preventDefault();
        if (
            sending.current ||
            form.processing ||
            readOnly ||
            form.data.status === current
        )
            return;
        sending.current = true;
        form.patch(url, {
            preserveScroll: true,
            onSuccess: close,
            onFinish: () => {
                sending.current = false;
            },
        });
    }
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !sending.current) close();
            }}
        >
            <DialogContent
                className="max-h-[90dvh] overflow-y-auto"
                onEscapeKeyDown={(event) => {
                    if (sending.current) event.preventDefault();
                }}
                onInteractOutside={(event) => {
                    if (sending.current) event.preventDefault();
                }}
            >
                <DialogHeader className="pr-6 text-left">
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>
                        Xem hồ sơ và cập nhật trạng thái quản trị.
                    </DialogDescription>
                </DialogHeader>
                {children}
                {readOnly || allowed.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Hồ sơ này chỉ được xem, không thể đổi trạng thái tại
                        đây.
                    </p>
                ) : (
                    <form
                        onSubmit={submit}
                        className="space-y-4"
                        aria-busy={form.processing}
                    >
                        <label className="grid gap-1 text-sm">
                            Trạng thái mới
                            <select
                                className={selectClass}
                                value={form.data.status}
                                disabled={form.processing}
                                onChange={(event) =>
                                    form.setData('status', event.target.value)
                                }
                            >
                                {[...new Set([current, ...allowed])].map(
                                    (state) => (
                                        <option key={state} value={state}>
                                            {states[state] ??
                                                'Trạng thái không xác định'}
                                        </option>
                                    ),
                                )}
                            </select>
                        </label>
                        <label className="grid gap-1 text-sm">
                            Lý do {needNote ? '(bắt buộc)' : '(không bắt buộc)'}
                            <textarea
                                className="min-h-20 rounded-md border border-input bg-background p-3"
                                maxLength={1000}
                                required={needNote}
                                disabled={form.processing}
                                value={form.data.note}
                                onChange={(event) =>
                                    form.setData('note', event.target.value)
                                }
                            />
                        </label>
                        {Object.entries(form.errors).map(([field, error]) => (
                            <p
                                key={field}
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {error}
                            </p>
                        ))}
                        {form.errors.version && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    close();
                                    router.reload();
                                }}
                            >
                                Tải lại dữ liệu
                            </Button>
                        )}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.processing}
                                onClick={close}
                            >
                                Hủy
                            </Button>
                            <Button
                                disabled={
                                    form.processing ||
                                    form.data.status === current ||
                                    (needNote && !form.data.note.trim())
                                }
                            >
                                {form.processing
                                    ? 'Đang lưu…'
                                    : 'Xác nhận cập nhật'}
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
