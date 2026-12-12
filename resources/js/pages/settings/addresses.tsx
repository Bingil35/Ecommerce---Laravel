import { Head } from '@inertiajs/react';
import {
    AlertCircle,
    LoaderCircle,
    MapPin,
    Pencil,
    Plus,
    RefreshCw,
    Star,
    Trash2,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import AddressFormDialog from '@/components/address-form-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    addressErrorMessage,
    customerAddresses,
} from '@/lib/customer-addresses';
import { addresses as addressBook } from '@/routes/account';
import type { CustomerAddress } from '@/types/address';

export default function Addresses() {
    const [addresses, setAddresses] = useState<CustomerAddress[]>([]);
    const [loading, setLoading] = useState(true);
    const [pageError, setPageError] = useState('');
    const [editing, setEditing] = useState<CustomerAddress | null>(null);
    const [editorOpen, setEditorOpen] = useState(false);
    const [deleting, setDeleting] = useState<CustomerAddress | null>(null);
    const [deleteError, setDeleteError] = useState('');
    const [busyId, setBusyId] = useState<string | null>(null);
    const mutationRef = useRef(false);

    const load = useCallback(async (signal?: AbortSignal) => {
        setLoading(true);
        setPageError('');
        try {
            setAddresses(await customerAddresses.list(signal));
        } catch (error) {
            if (!signal?.aborted) setPageError(addressErrorMessage(error));
        } finally {
            if (!signal?.aborted) setLoading(false);
        }
    }, []);

    useEffect(() => {
        const controller = new AbortController();
        void load(controller.signal);
        return () => controller.abort();
    }, [load]);

    const changeDefault = async (address: CustomerAddress) => {
        if (mutationRef.current) return;
        mutationRef.current = true;
        setBusyId(address.id);
        try {
            await customerAddresses.setDefault(address.id);
            toast.success('Đã cập nhật địa chỉ mặc định.');
            await load();
        } catch (error) {
            toast.error(addressErrorMessage(error));
        } finally {
            mutationRef.current = false;
            setBusyId(null);
        }
    };

    const remove = async () => {
        if (!deleting || mutationRef.current) return;
        mutationRef.current = true;
        setBusyId(deleting.id);
        setDeleteError('');
        try {
            await customerAddresses.remove(deleting.id);
            setDeleting(null);
            toast.success('Đã xóa địa chỉ.');
            await load();
        } catch (error) {
            setDeleteError(addressErrorMessage(error));
        } finally {
            mutationRef.current = false;
            setBusyId(null);
        }
    };

    const unavailable = loading || busyId !== null || !!pageError;

    return (
        <>
            <Head title="Địa chỉ nhận hàng" />
            <section
                aria-labelledby="address-book-title"
                className="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900"
            >
                <header className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 bg-indigo-50/60 p-5 sm:p-6 dark:border-slate-800 dark:bg-indigo-950/30">
                    <div className="flex items-start gap-3">
                        <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                            <MapPin className="size-5" aria-hidden="true" />
                        </span>
                        <div>
                            <h2
                                id="address-book-title"
                                className="font-semibold text-slate-900 dark:text-slate-100"
                            >
                                Địa chỉ của tôi
                            </h2>
                            <p className="mt-1 text-sm leading-6 text-slate-500 dark:text-slate-400">
                                Quản lý người nhận và địa chỉ giao hàng.
                            </p>
                        </div>
                    </div>
                    <Button
                        type="button"
                        disabled={unavailable}
                        onClick={() => {
                            setEditing(null);
                            setEditorOpen(true);
                        }}
                        className="min-h-11 rounded-xl bg-indigo-600 text-white hover:bg-indigo-700"
                    >
                        <Plus aria-hidden="true" />
                        Thêm địa chỉ
                    </Button>
                </header>
                <div className="space-y-4 p-5 sm:p-6" aria-busy={loading}>
                    {pageError && (
                        <div
                            role="alert"
                            className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300"
                        >
                            <span className="flex items-start gap-2">
                                <AlertCircle
                                    className="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {pageError}
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => void load()}
                            >
                                <RefreshCw aria-hidden="true" />
                                Thử lại
                            </Button>
                        </div>
                    )}
                    {loading ? (
                        <div
                            role="status"
                            className="flex min-h-40 items-center justify-center gap-2 text-sm text-slate-500 dark:text-slate-400"
                        >
                            <LoaderCircle
                                className="size-5 animate-spin"
                                aria-hidden="true"
                            />
                            Đang tải địa chỉ…
                        </div>
                    ) : !pageError && addresses.length === 0 ? (
                        <div className="flex min-h-52 flex-col items-center justify-center rounded-xl border border-dashed border-slate-200 px-5 py-8 text-center dark:border-slate-700">
                            <MapPin
                                className="mb-3 size-9 text-indigo-400"
                                aria-hidden="true"
                            />
                            <h3 className="font-semibold text-slate-800 dark:text-slate-100">
                                Bạn chưa có địa chỉ nhận hàng
                            </h3>
                            <p className="mt-2 max-w-sm text-sm leading-6 text-slate-500 dark:text-slate-400">
                                Thêm địa chỉ đầu tiên để thuận tiện khi mua
                                hàng.
                            </p>
                        </div>
                    ) : (
                        addresses.map((address) => (
                            <article
                                key={address.id}
                                className="rounded-xl border border-slate-200 p-4 sm:p-5 dark:border-slate-700"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-4">
                                    <div className="min-w-0 flex-1 space-y-2">
                                        <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                                            <h3 className="font-semibold break-words text-slate-900 dark:text-slate-100">
                                                {address.recipientName ||
                                                    'Chưa có người nhận'}
                                            </h3>
                                            <span className="text-sm text-slate-500 dark:text-slate-400">
                                                {address.recipientPhone}
                                            </span>
                                            {address.isDefault && (
                                                <span className="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2 py-1 text-xs font-medium text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200">
                                                    <Star
                                                        className="size-3"
                                                        aria-hidden="true"
                                                    />
                                                    Mặc định
                                                </span>
                                            )}
                                        </div>
                                        <p className="text-sm leading-6 break-words text-slate-600 dark:text-slate-300">
                                            {[
                                                address.addressDetail,
                                                address.ward,
                                                address.provinceCity,
                                            ]
                                                .filter(Boolean)
                                                .join(', ')}
                                        </p>
                                        {(!address.provinceCode ||
                                            !address.wardCode) && (
                                            <p className="text-xs leading-5 text-amber-700 dark:text-amber-300">
                                                Hãy sửa địa chỉ và chọn lại
                                                tỉnh/thành phố, xã/phường trước
                                                khi sử dụng.
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex shrink-0 gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            aria-label={`Sửa địa chỉ của ${address.recipientName ?? 'người nhận'}`}
                                            disabled={unavailable}
                                            className="size-10 rounded-xl"
                                            onClick={() => {
                                                setEditing(address);
                                                setEditorOpen(true);
                                            }}
                                        >
                                            <Pencil
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            aria-label={`Xóa địa chỉ của ${address.recipientName ?? 'người nhận'}`}
                                            disabled={unavailable}
                                            className="size-10 rounded-xl text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:text-rose-400 dark:hover:bg-rose-950"
                                            onClick={() => {
                                                setDeleting(address);
                                                setDeleteError('');
                                            }}
                                        >
                                            <Trash2
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        </Button>
                                    </div>
                                </div>
                                {!address.isDefault && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        disabled={unavailable}
                                        onClick={() =>
                                            void changeDefault(address)
                                        }
                                        className="mt-2 -ml-2 min-h-10 rounded-lg text-indigo-700 hover:bg-indigo-50 hover:text-indigo-700 dark:text-indigo-300 dark:hover:bg-indigo-950"
                                    >
                                        {busyId === address.id ? (
                                            <LoaderCircle
                                                className="size-4 animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : (
                                            <Star
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        )}
                                        Đặt làm mặc định
                                    </Button>
                                )}
                            </article>
                        ))
                    )}
                </div>
            </section>
            {editorOpen && (
                <AddressFormDialog
                    key={editing?.id ?? 'new'}
                    address={editing}
                    firstAddress={addresses.length === 0}
                    onClose={() => setEditorOpen(false)}
                    onSaved={async () => {
                        setEditorOpen(false);
                        toast.success('Đã lưu địa chỉ.');
                        await load();
                    }}
                />
            )}
            <Dialog
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open && !mutationRef.current) setDeleting(null);
                }}
            >
                <DialogContent
                    className="rounded-2xl"
                    onEscapeKeyDown={(event) => {
                        if (mutationRef.current) event.preventDefault();
                    }}
                    onInteractOutside={(event) => {
                        if (mutationRef.current) event.preventDefault();
                    }}
                >
                    <DialogHeader className="text-left">
                        <DialogTitle>Xóa địa chỉ?</DialogTitle>
                        <DialogDescription>
                            Địa chỉ của{' '}
                            <strong>{deleting?.recipientName}</strong> sẽ được
                            xóa khỏi sổ địa chỉ.
                            {deleting?.isDefault
                                ? ' Nếu còn địa chỉ khác, hệ thống sẽ chọn lại địa chỉ mặc định.'
                                : ''}
                        </DialogDescription>
                    </DialogHeader>
                    {deleteError && (
                        <p
                            role="alert"
                            className="text-sm text-rose-600 dark:text-rose-400"
                        >
                            {deleteError}
                        </p>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busyId !== null}
                            onClick={() => setDeleting(null)}
                        >
                            Hủy
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={busyId !== null}
                            onClick={() => void remove()}
                        >
                            {busyId !== null && (
                                <LoaderCircle
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            {busyId !== null ? 'Đang xóa…' : 'Xóa địa chỉ'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

Addresses.layout = {
    breadcrumbs: [{ title: 'Địa chỉ nhận hàng', href: addressBook() }],
};
