import { Head, Link, useForm } from '@inertiajs/react';
import { Download, FileSpreadsheet, Package, Upload } from 'lucide-react';
import ProductList from '@/components/products/product-list';
import type { ProductPage } from '@/components/products/product-list';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type Props = {
    products: ProductPage | null;
    search: string;
    shopStatus:
        | 'PENDING'
        | 'ACTIVE'
        | 'REJECTED'
        | 'PAUSED'
        | 'SUSPENDED'
        | 'CLOSED'
        | null;
    sellingStatusUrl: string | null;
    inventoryUrl: string | null;
    importUrl: string | null;
    downloads: {
        templateCsv: string;
        templateXlsx: string;
        exportCsv: string;
        exportXlsx: string;
    } | null;
};

const statusMessages: Record<
    Exclude<Props['shopStatus'], 'ACTIVE' | null>,
    string
> = {
    PENDING: 'Cửa hàng đang chờ duyệt. Chưa thể nhập sản phẩm.',
    REJECTED: 'Cửa hàng chưa được duyệt. Chưa thể nhập sản phẩm.',
    PAUSED: 'Cửa hàng đang tạm nghỉ. Bạn không thể nhập sản phẩm cho đến khi mở bán lại.',
    SUSPENDED:
        'Cửa hàng đang bị đình chỉ. Bạn không thể quản lý danh mục hoặc tự mở bán lại.',
    CLOSED: 'Cửa hàng đã đóng và không thể mở bán lại.',
};

export default function Products({
    products,
    search,
    shopStatus,
    sellingStatusUrl,
    inventoryUrl,
    importUrl,
    downloads,
}: Props) {
    useFlashToast();
    const pauseForm = useForm({});
    const isPaused = shopStatus === 'PAUSED';
    const statusMessage =
        shopStatus === null
            ? 'Bạn cần có cửa hàng để sử dụng chức năng này.'
            : shopStatus !== 'ACTIVE' && statusMessages[shopStatus];

    return (
        <div className="flex flex-col gap-6 p-4 md:p-6">
            <Head title="Danh mục sản phẩm" />
            <header>
                <h1 className="text-2xl font-semibold">Danh mục sản phẩm</h1>
                <p className="mt-1 text-sm text-muted-foreground">
                    Quản lý sản phẩm, biến thể, hình ảnh và trạng thái bán.
                </p>
            </header>

            {(statusMessage || sellingStatusUrl) && (
                <div className="flex flex-wrap items-center gap-3 rounded-lg border p-4 text-sm">
                    {statusMessage && <p role="status">{statusMessage}</p>}
                    {sellingStatusUrl && (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={pauseForm.processing}
                            onClick={() => {
                                pauseForm.transform(() => ({
                                    paused: !isPaused,
                                }));
                                pauseForm.patch(sellingStatusUrl, {
                                    preserveScroll: true,
                                });
                            }}
                        >
                            {isPaused ? 'Mở bán lại' : 'Tạm nghỉ bán'}
                        </Button>
                    )}
                </div>
            )}

            {products && <ProductList products={products} search={search} />}
            {(downloads || importUrl || inventoryUrl) && (
                <div className="grid gap-4 lg:grid-cols-2">
                    {inventoryUrl && (
                        <Card>
                            <CardHeader>
                                <CardTitle>Quản lý tồn kho</CardTitle>
                                <CardDescription>
                                    Xem tồn theo SKU, điều chỉnh và theo dõi
                                    cảnh báo.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Button asChild>
                                    <Link href={inventoryUrl}>
                                        <Package aria-hidden="true" /> Mở tồn
                                        kho
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>
                    )}
                    {downloads && (
                        <>
                            <Card>
                                <CardHeader>
                                    <CardTitle>Tải tệp mẫu</CardTitle>
                                    <CardDescription>
                                        Tệp có sẵn các cột dùng để nhập sản
                                        phẩm.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="flex flex-wrap gap-2">
                                    <Button asChild variant="outline">
                                        <a href={downloads.templateCsv}>
                                            <FileSpreadsheet aria-hidden="true" />{' '}
                                            CSV
                                        </a>
                                    </Button>
                                    <Button asChild variant="outline">
                                        <a href={downloads.templateXlsx}>
                                            <FileSpreadsheet aria-hidden="true" />{' '}
                                            Excel
                                        </a>
                                    </Button>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>Xuất sản phẩm</CardTitle>
                                    <CardDescription>
                                        Tải thông tin sản phẩm, biến thể và tồn
                                        kho. Chọn Excel nếu cần giữ nguyên văn
                                        bản để nhập lại.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="flex flex-wrap gap-2">
                                    <Button asChild variant="outline">
                                        <a href={downloads.exportCsv}>
                                            <Download aria-hidden="true" /> CSV
                                        </a>
                                    </Button>
                                    <Button asChild variant="outline">
                                        <a href={downloads.exportXlsx}>
                                            <Download aria-hidden="true" />{' '}
                                            Excel
                                        </a>
                                    </Button>
                                </CardContent>
                            </Card>
                        </>
                    )}

                    {importUrl && (
                        <Card>
                            <CardHeader>
                                <CardTitle>Nhập sản phẩm</CardTitle>
                                <CardDescription>
                                    Thêm hàng loạt sản phẩm nháp bằng CSV hoặc
                                    Excel.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Button asChild>
                                    <Link href={importUrl}>
                                        <Upload aria-hidden="true" /> Mở trang
                                        nhập
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>
                    )}
                </div>
            )}
        </div>
    );
}
