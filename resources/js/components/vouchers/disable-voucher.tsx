import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import {
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { destroy } from '@/routes/shop-owner/coupons';
import type { Voucher } from './types';

export default function DisableVoucher({
    coupon,
    close,
}: {
    coupon: Voucher;
    close: () => void;
}) {
    const form = useForm({ revision: coupon.revision });
    const error = Object.values(form.errors)[0];
    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Vô hiệu hóa {coupon.code}?</DialogTitle>
                <DialogDescription>
                    Khách hàng không thể sử dụng mã này cho đơn mới. Lịch sử và
                    số lượt đã dùng vẫn được giữ lại.
                </DialogDescription>
            </DialogHeader>
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            <div className="flex flex-wrap justify-end gap-2">
                <Button
                    variant="outline"
                    disabled={form.processing}
                    onClick={close}
                >
                    Hủy
                </Button>
                <Button
                    variant="destructive"
                    disabled={form.processing}
                    onClick={() =>
                        form.delete(destroy(coupon.id).url, {
                            preserveScroll: true,
                            onSuccess: close,
                        })
                    }
                >
                    {form.processing ? 'Đang xử lý…' : 'Vô hiệu hóa'}
                </Button>
            </div>
        </DialogContent>
    );
}
