import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Upload } from 'lucide-react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/shop-owner/products';
import { store } from '@/routes/shop-owner/products/import';

const fieldNames: Record<string, string> = {
    slug: 'Slug',
    name: 'Tên sản phẩm',
    category: 'Danh mục',
    description: 'Mô tả',
    sku: 'SKU',
    price: 'Giá',
    stock: 'Tồn kho',
    options: 'Phân loại',
};

export default function ImportProducts({
    maxUploadKiB,
}: {
    maxUploadKiB: number;
}) {
    const form = useForm<{ file: File | null }>({ file: null });
    const input = useRef<HTMLInputElement>(null);
    const limitLabel =
        maxUploadKiB % 1024 === 0
            ? `${maxUploadKiB / 1024} MiB`
            : `${new Intl.NumberFormat('vi-VN').format(maxUploadKiB)} KiB`;
    const errors = Object.entries(form.errors)
        .map(([key, message]) => {
            const [, row, field] = key.split('.');

            return {
                key,
                row: Number(row || 0),
                field: fieldNames[field],
                message,
            };
        })
        .sort((a, b) => a.row - b.row);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                if (input.current) {
                    input.current.value = '';
                }
            },
        });
    }

    return (
        <div className="flex flex-col items-start gap-4 p-4 md:p-6">
            <Head title="Nhập sản phẩm" />
            <Button asChild variant="ghost">
                <Link href={index()}>
                    <ArrowLeft aria-hidden="true" /> Danh mục sản phẩm
                </Link>
            </Button>

            <Card className="w-full max-w-3xl">
                <CardHeader>
                    <h1 className="text-xl font-semibold">Nhập sản phẩm</h1>
                    <CardDescription id="catalog-import-hint">
                        Chọn tệp CSV UTF-8 hoặc Excel .xlsx, tối đa {limitLabel}{' '}
                        và 1.000 dòng dữ liệu. Excel chỉ đọc trang tính đầu
                        tiên.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-5">
                    <form onSubmit={submit} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="catalog-file">Tệp sản phẩm</Label>
                            <Input
                                ref={input}
                                id="catalog-file"
                                type="file"
                                accept=".csv,.xlsx"
                                required
                                disabled={form.processing}
                                aria-describedby="catalog-import-hint"
                                onChange={(event) => {
                                    form.clearErrors();
                                    const file =
                                        event.target.files?.[0] ?? null;
                                    if (
                                        file &&
                                        file.size > maxUploadKiB * 1024
                                    ) {
                                        form.setData('file', null);
                                        form.setError(
                                            'file',
                                            `Tệp vượt quá giới hạn ${limitLabel}.`,
                                        );
                                        event.target.value = '';
                                        return;
                                    }
                                    form.setData('file', file);
                                }}
                            />
                        </div>
                        <Button disabled={!form.data.file || form.processing}>
                            <Upload aria-hidden="true" />
                            {form.processing ? 'Đang nhập…' : 'Nhập sản phẩm'}
                        </Button>
                    </form>

                    {errors.length > 0 && (
                        <div
                            role="alert"
                            className="rounded-lg border border-destructive/40 p-4"
                        >
                            <CardTitle className="mb-2 text-destructive">
                                Không nhập được tệp. Chưa có dữ liệu nào được
                                ghi.
                            </CardTitle>
                            <ul className="max-h-80 list-disc space-y-1 overflow-auto pl-5 text-sm">
                                {errors.map(({ key, row, field, message }) => (
                                    <li key={key}>
                                        {row > 0 && (
                                            <strong>Dòng {row}: </strong>
                                        )}
                                        {field && <>{field} — </>}
                                        {message}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    <div className="space-y-2 border-t pt-4 text-sm text-muted-foreground">
                        <h2 className="font-medium text-foreground">
                            Định dạng dữ liệu
                        </h2>
                        <p className="font-mono break-all">
                            slug, name, category, description, sku, price,
                            stock, options
                        </p>
                        <p>
                            Một dòng tương ứng với một biến thể. Dùng cùng slug,
                            tên, danh mục và mô tả cho mọi biến thể của một sản
                            phẩm. Sản phẩm được tạo ở trạng thái nháp; tệp nhập
                            không cập nhật sản phẩm đã có.
                        </p>
                        <p>
                            Cột category dùng slug danh mục hoặc để trống. Cột
                            options nhận JSON, ví dụ{' '}
                            <code>{'{"Màu":"Đỏ","Cỡ":"M"}'}</code>. Có thể để
                            trống cho sản phẩm không có phân loại. Giá dùng dấu
                            chấm thập phân, tồn kho là số nguyên. Nếu SKU bắt
                            đầu bằng số 0, định dạng ô Excel là văn bản.
                        </p>
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
