import { useForm } from '@inertiajs/react';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { update } from '@/routes/shop-owner/products/inventory';

export type InventoryItem = {
    variant_id: string;
    sku: string;
    product_name: string;
    quantity: number;
    reserved_quantity: number;
    available_quantity: number;
    low_stock_threshold: number | null;
    low_stock: 0 | 1;
    archived: 0 | 1;
};

type Fields = {
    delta: string;
    thresholdMode: 'keep' | 'set' | 'disable';
    low_stock_threshold: string;
    reason: string;
};

export default function AdjustStock({
    item,
    onClose,
}: {
    item: InventoryItem;
    onClose: () => void;
}) {
    const form = useForm<Fields>({
        delta: '',
        thresholdMode: 'keep',
        low_stock_threshold: item.low_stock_threshold?.toString() ?? '',
        reason: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        form.transform(
            ({ delta, thresholdMode, low_stock_threshold, reason }) => ({
                reason,
                ...(delta !== '' ? { delta: Number(delta) } : {}),
                ...(thresholdMode !== 'keep'
                    ? {
                          low_stock_threshold:
                              thresholdMode === 'disable'
                                  ? null
                                  : Number(low_stock_threshold),
                      }
                    : {}),
            }),
        );

        form.patch(update.url(item.variant_id), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) onClose();
            }}
        >
            <DialogContent
                className="flex max-h-[calc(100dvh-2rem)] flex-col gap-3 p-4 sm:p-6"
                onCloseAutoFocus={(event) => {
                    const trigger = document.getElementById(
                        'adjust-' + item.variant_id,
                    );
                    const target =
                        trigger ?? document.getElementById('inventory-title');
                    if (target) {
                        event.preventDefault();
                        target.focus();
                    }
                }}
            >
                <DialogHeader className="shrink-0 pr-6">
                    <DialogTitle>Cập nhật tồn kho</DialogTitle>
                    <DialogDescription className="line-clamp-2 wrap-anywhere">
                        {item.product_name} · {item.sku} · Khả dụng:{' '}
                        {item.available_quantity}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="flex min-h-0 flex-col gap-3">
                    <div className="min-h-0 space-y-4 overflow-y-auto overscroll-contain p-1">
                        <fieldset
                            disabled={form.processing}
                            className="space-y-4"
                        >
                            <div className="space-y-2">
                                <Label htmlFor="stock-delta">
                                    Thay đổi số lượng
                                </Label>
                                <Input
                                    id="stock-delta"
                                    type="number"
                                    step="1"
                                    value={form.data.delta}
                                    onChange={(event) =>
                                        form.setData(
                                            'delta',
                                            event.target.value,
                                        )
                                    }
                                    aria-describedby="stock-delta-help"
                                />
                                <p
                                    id="stock-delta-help"
                                    className="text-sm text-muted-foreground"
                                >
                                    Số dương để nhập thêm, số âm để giảm. Để
                                    trống nếu chỉ cập nhật ngưỡng.
                                </p>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="threshold-mode">
                                    Cảnh báo tồn thấp
                                </Label>
                                <select
                                    id="threshold-mode"
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.thresholdMode}
                                    onChange={(event) =>
                                        form.setData(
                                            'thresholdMode',
                                            event.target
                                                .value as Fields['thresholdMode'],
                                        )
                                    }
                                >
                                    <option value="keep">Giữ nguyên</option>
                                    <option value="set">Đặt ngưỡng mới</option>
                                    <option value="disable">
                                        Tắt cảnh báo
                                    </option>
                                </select>
                            </div>
                            {form.data.thresholdMode === 'set' && (
                                <div className="space-y-2">
                                    <Label htmlFor="stock-threshold">
                                        Ngưỡng cảnh báo
                                    </Label>
                                    <Input
                                        id="stock-threshold"
                                        type="number"
                                        min="0"
                                        step="1"
                                        required
                                        value={form.data.low_stock_threshold}
                                        onChange={(event) =>
                                            form.setData(
                                                'low_stock_threshold',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                            )}
                            <div className="space-y-2">
                                <Label htmlFor="stock-reason">Lý do</Label>
                                <Input
                                    id="stock-reason"
                                    required
                                    maxLength={500}
                                    value={form.data.reason}
                                    onChange={(event) =>
                                        form.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                />
                            </div>
                        </fieldset>
                    </div>
                    {form.hasErrors && (
                        <ul
                            role="alert"
                            className="max-h-[25dvh] shrink-0 list-disc space-y-1 overflow-y-auto overscroll-contain pl-5 text-sm text-destructive"
                        >
                            {Object.entries(form.errors).map(
                                ([field, error]) => (
                                    <li key={field}>{error}</li>
                                ),
                            )}
                        </ul>
                    )}
                    <DialogFooter className="shrink-0 flex-row flex-wrap justify-end">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                            disabled={form.processing}
                        >
                            Hủy
                        </Button>
                        <Button disabled={form.processing}>
                            {form.processing ? 'Đang lưu…' : 'Lưu cập nhật'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
