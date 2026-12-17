import { Head, Link, router } from '@inertiajs/react';
import { ExternalLink, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import ItemEditor, { sections } from '@/components/catalog/item-editor';
import type { Item, Section } from '@/components/catalog/item-editor';
import ProductLabels from '@/components/catalog/product-labels';
import type { ProductsProps } from '@/components/catalog/product-labels';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';
import { destroy, index, status } from '@/routes/admin/catalog';

type Props = ProductsProps & {
    tab: Section | 'products';
    sections: Record<Section, Item[]>;
    maxUploadKiB: number;
};
const tabs = { ...sections, products: 'Phân loại sản phẩm' };

function Items({
    section,
    rows,
    categories,
    maxUploadKiB,
}: {
    section: Section;
    rows: Item[];
    categories: Item[];
    maxUploadKiB: number;
}) {
    const [editing, setEditing] = useState<Item | null | undefined>(undefined);
    const [busy, setBusy] = useState(false);
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onError: (errors: Record<string, string>) => {
            toast.error(Object.values(errors)[0]);
        },
    };
    function remove(item: Item) {
        const note =
            section === 'product_tags'
                ? ' Nhãn sẽ được gỡ khỏi mọi sản phẩm.'
                : '';
        if (window.confirm('Xóa “' + item.name + '”?' + note)) {
            router.delete(destroy.url([section, item.id]), {
                ...options,
                onSuccess: () => {
                    toast.success('Đã xóa.');
                },
            });
        }
    }
    return (
        <>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="font-semibold">
                    {sections[section]}{' '}
                    <span className="text-muted-foreground">
                        ({rows.length})
                    </span>
                </h2>
                <Button onClick={() => setEditing(null)}>
                    <Plus />
                    Thêm {sections[section].toLowerCase()}
                </Button>
            </div>
            {rows.length === 0 ? (
                <p className="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground">
                    Chưa có {sections[section].toLowerCase()}.
                </p>
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-muted/50">
                            <tr className="whitespace-nowrap [&>th]:p-4">
                                <th>Thứ tự</th>
                                <th>Tên</th>
                                {section === 'categories' && (
                                    <th>Danh mục cha</th>
                                )}
                                <th>Trạng thái</th>
                                <th className="text-right">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {rows.map((item) => (
                                <tr key={item.id} className="[&>td]:p-4">
                                    <td className="tabular-nums">
                                        {item.sort_order}
                                    </td>
                                    <td>
                                        <div className="flex items-center gap-3">
                                            {item.image_url && (
                                                <img
                                                    className="h-11 w-16 rounded border object-contain"
                                                    src={item.image_url}
                                                    alt=""
                                                />
                                            )}
                                            <div className="min-w-32 wrap-anywhere">
                                                <div className="font-medium">
                                                    {item.name}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {item.slug}
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    {section === 'categories' && (
                                        <td>
                                            {categories.find(
                                                (c) => c.id === item.parent_id,
                                            )?.name ?? '—'}
                                        </td>
                                    )}
                                    <td>
                                        <Button
                                            disabled={busy}
                                            size="sm"
                                            variant="outline"
                                            aria-label={
                                                (item.status === 'ACTIVE'
                                                    ? 'Ẩn '
                                                    : 'Bật ') + item.name
                                            }
                                            onClick={() =>
                                                router.patch(
                                                    status.url([
                                                        section,
                                                        item.id,
                                                    ]),
                                                    {
                                                        status:
                                                            item.status ===
                                                            'ACTIVE'
                                                                ? 'INACTIVE'
                                                                : 'ACTIVE',
                                                    },
                                                    options,
                                                )
                                            }
                                        >
                                            <span
                                                className={
                                                    item.status === 'ACTIVE'
                                                        ? 'size-2 rounded-full bg-emerald-500'
                                                        : 'size-2 rounded-full bg-muted-foreground'
                                                }
                                            />
                                            {item.status === 'ACTIVE'
                                                ? 'Hoạt động'
                                                : 'Đã ẩn'}
                                        </Button>
                                    </td>
                                    <td>
                                        <div className="flex justify-end gap-1">
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                disabled={busy}
                                                onClick={() => setEditing(item)}
                                            >
                                                <Pencil />
                                                Sửa
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                disabled={busy}
                                                className="text-destructive"
                                                onClick={() => remove(item)}
                                            >
                                                <Trash2 />
                                                Xóa
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            {editing !== undefined && (
                <ItemEditor
                    section={section}
                    item={editing}
                    categories={categories}
                    maxUploadKiB={maxUploadKiB}
                    onClose={() => setEditing(undefined)}
                />
            )}
        </>
    );
}

export default function Catalog(props: Props) {
    const { tab, sections: content } = props;
    return (
        <main className="grid min-w-0 gap-6 p-4 md:p-6">
            <Head title="Quản lý nội dung" />
            <header className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold">Quản lý nội dung</h1>
                <Button asChild variant="outline">
                    <Link href={home()}>
                        Xem trang chủ <ExternalLink />
                    </Link>
                </Button>
            </header>
            <nav
                className="flex flex-wrap gap-2 border-b pb-4"
                aria-label="Quản lý nội dung"
            >
                {Object.entries(tabs).map(([key, title]) => (
                    <Button
                        asChild
                        key={key}
                        variant={tab === key ? 'default' : 'ghost'}
                    >
                        <Link
                            href={index({ query: { tab: key } })}
                            aria-current={tab === key ? 'page' : undefined}
                        >
                            {title}
                        </Link>
                    </Button>
                ))}
            </nav>
            {tab === 'products' ? (
                <ProductLabels {...props} />
            ) : (
                <Items
                    key={tab}
                    section={tab}
                    rows={content[tab]}
                    categories={content.categories}
                    maxUploadKiB={props.maxUploadKiB}
                />
            )}
        </main>
    );
}
