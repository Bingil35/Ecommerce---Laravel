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

/** Hộp thoại xác nhận "Xóa lịch sử" (Radix Dialog: có focus trap, Esc để đóng). */
export function ConfirmClearHistoryDialog({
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
                    <DialogTitle>Xóa toàn bộ lịch sử đã xem?</DialogTitle>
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
                        className="rounded-full bg-[#C4223C] text-white hover:bg-[#a51c33]"
                    >
                        <Trash2 />
                        Xóa lịch sử
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
