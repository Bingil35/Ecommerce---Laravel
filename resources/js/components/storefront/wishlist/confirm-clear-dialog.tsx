import { Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

/** Hộp thoại xác nhận "Xóa tất cả" (Radix Dialog: có focus trap, Esc để đóng). */
export function ConfirmClearDialog({
    open,
    onOpenChange,
    onConfirm,
    busy,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onConfirm: () => void;
    busy: boolean;
}) {
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => !busy && onOpenChange(next)}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Xóa tất cả sản phẩm yêu thích?</DialogTitle>
                    <DialogDescription>
                        Hành động này không thể hoàn tác.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            className="rounded-full"
                        >
                            Hủy
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        onClick={onConfirm}
                        disabled={busy}
                        className="rounded-full bg-rose-500 text-white hover:bg-rose-600"
                    >
                        <Trash2 />
                        Xóa tất cả
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
