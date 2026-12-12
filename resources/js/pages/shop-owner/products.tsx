import { Head, Link } from '@inertiajs/react';
import { Download, FileSpreadsheet, Package, Upload } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { index as inventoryIndex } from '@/routes/shop-owner/products/inventory';

type Props = {
    hasShop: boolean;
    importUrl: string | null;
    downloads: {
        templateCsv: string;
        templateXlsx: string;
        exportCsv: string;
        exportXlsx: string;
    } | null;
};

export default function Products({ hasShop, importUrl, downloads }: Props) {
    return (
        <main className="flex flex-col gap-6 p-4 md:p-6">
            <Head title="Danh mục sản phẩm" />
            <header>
                <h1 className="text-2xl font-semibold">Danh mục sản phẩm</h1>
                <p className="mt-1 text-sm text-muted-foreground">
                    Nhập và tải xuống dữ liệu sản phẩm của cửa hàng.
                </p>
            </header>

            {!hasShop && (
                <p role="status" className="rounded-lg border p-4 text-sm">
                    Bạn cần có cửa hàng để sử dụng chức năng này.
                </p>
            )}

            {hasShop && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Quản lý tồn kho</CardTitle>
                            <CardDescription>
                                Xem tồn theo SKU, điều chỉnh và theo dõi cảnh
                                báo.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Button asChild>
                                <Link href={inventoryIndex()}>
                                    <Package aria-hidden="true" /> Mở tồn kho
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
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
                                        kho.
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
        </main>
    );
}
