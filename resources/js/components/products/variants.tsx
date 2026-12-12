import { Plus, Trash2, X } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type Option = { name: string; values: string[] };
export type Variant = {
    id?: string;
    sku: string;
    price: string;
    compare_at_price: string | null;
    values: string[];
    stock: string;
    status: 'ACTIVE' | 'INACTIVE';
    reserved_quantity?: number;
    sold_quantity?: number;
};
export const emptyVariant: Variant = {
    sku: '',
    price: '',
    compare_at_price: '',
    values: [],
    stock: '0',
    status: 'ACTIVE',
};

export default function Variants({
    options,
    variants,
    change,
    review,
}: {
    options: Option[];
    variants: Variant[];
    change: (options: Option[], variants: Variant[]) => void;
    review: boolean;
}) {
    function updateVariant(index: number, fields: Partial<Variant>) {
        change(
            options,
            variants.map((v, i) => (i === index ? { ...v, ...fields } : v)),
        );
    }
    function updateOption(index: number, option: Option, rows = variants) {
        change(
            options.map((o, i) => (i === index ? option : o)),
            rows,
        );
    }
    function setValue(index: number, pos: number, value: string | null) {
        const option = options[index];
        const values = [...option.values];
        if (value === null) values.splice(pos, 1);
        else values[pos] = value;
        updateOption(
            index,
            { ...option, values },
            variants.map((v) => {
                if (v.values[index] !== option.values[pos]) return v;
                const next = [...v.values];
                next[index] = value ?? '';
                return { ...v, values: next };
            }),
        );
    }
    function generate() {
        if (
            options.some(
                (o) => !o.name.trim() || o.values.some((v) => !v.trim()),
            )
        )
            return toast.error('Điền đủ tên và giá trị thuộc tính trước.');
        if (options.reduce((n, o) => n * o.values.length, 1) > 1000)
            return toast.error('Tối đa 1.000 tổ hợp.');
        const combinations = options.reduce<string[][]>(
            (rows, o) =>
                rows.flatMap((row) => o.values.map((value) => [...row, value])),
            [[]],
        );
        const current = new Set(variants.map((v) => JSON.stringify(v.values)));
        const missing = combinations.filter(
            (values) => !current.has(JSON.stringify(values)),
        );
        change(options, [
            ...variants,
            ...missing.map((values) => ({
                ...emptyVariant,
                values,
                price: variants[0].price,
            })),
        ]);
    }
    return (
        <>
            <section className="space-y-4 rounded-xl border p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-lg font-semibold">Thuộc tính</h2>
                    {!review && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={options.length >= 10}
                            onClick={() =>
                                change(
                                    [...options, { name: '', values: [''] }],
                                    variants.map((v) => ({
                                        ...v,
                                        values: [...v.values, ''],
                                    })),
                                )
                            }
                        >
                            <Plus />
                            Thêm thuộc tính
                        </Button>
                    )}
                </div>
                {options.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        Sản phẩm có một biến thể mặc định.
                    </p>
                )}
                {options.map((o, i) => (
                    <div
                        key={i}
                        className="grid gap-3 border-t pt-4 md:grid-cols-[12rem_1fr_auto]"
                    >
                        <Input
                            required
                            maxLength={80}
                            aria-label={'Tên thuộc tính ' + (i + 1)}
                            placeholder="VD: Màu sắc"
                            value={o.name}
                            onChange={(e) =>
                                updateOption(i, { ...o, name: e.target.value })
                            }
                        />
                        <div className="flex flex-wrap gap-2">
                            {o.values.map((value, j) => (
                                <div
                                    key={j}
                                    className="flex items-center gap-1"
                                >
                                    <Input
                                        aria-label={
                                            'Giá trị ' +
                                            (j + 1) +
                                            ' của ' +
                                            o.name
                                        }
                                        placeholder="VD: Xanh"
                                        className="w-32"
                                        required
                                        maxLength={80}
                                        value={value}
                                        onChange={(e) =>
                                            setValue(i, j, e.target.value)
                                        }
                                    />
                                    {!review && o.values.length > 1 && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            aria-label="Xóa giá trị"
                                            onClick={() => setValue(i, j, null)}
                                        >
                                            <X />
                                        </Button>
                                    )}
                                </div>
                            ))}
                            {!review && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="secondary"
                                    onClick={() =>
                                        updateOption(i, {
                                            ...o,
                                            values: [...o.values, ''],
                                        })
                                    }
                                >
                                    <Plus />
                                    Giá trị
                                </Button>
                            )}
                        </div>
                        {!review && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                aria-label="Xóa thuộc tính"
                                className="text-destructive"
                                onClick={() =>
                                    change(
                                        options.filter((_, j) => i !== j),
                                        variants.map((v) => ({
                                            ...v,
                                            values: v.values.filter(
                                                (_, j) => j !== i,
                                            ),
                                        })),
                                    )
                                }
                            >
                                <Trash2 />
                            </Button>
                        )}
                    </div>
                ))}
            </section>
            <section className="space-y-3 rounded-xl border p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-lg font-semibold">
                        Biến thể ({variants.length})
                    </h2>
                    {!review && options.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                onClick={generate}
                            >
                                Tạo tổ hợp còn thiếu
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    change(options, [
                                        ...variants,
                                        {
                                            ...emptyVariant,
                                            values: options.map(() => ''),
                                        },
                                    ])
                                }
                            >
                                <Plus />
                                Thêm biến thể
                            </Button>
                        </div>
                    )}
                </div>
                {!review && (
                    <p className="text-sm text-muted-foreground">
                        Nhập tồn đầu kỳ cho biến thể mới. Với SKU đã lưu, điều
                        chỉnh số lượng trong Quản lý tồn kho.
                    </p>
                )}
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="whitespace-nowrap [&>th]:p-2">
                                {options.map((o, i) => (
                                    <th key={i}>{o.name || 'Thuộc tính'}</th>
                                ))}
                                <th>SKU</th>
                                <th>Giá bán</th>
                                <th>Giá so sánh</th>
                                <th>Tồn kho</th>
                                <th>Đang bật</th>
                                {!review && <th />}
                            </tr>
                        </thead>
                        <tbody>
                            {variants.map((v, i) => (
                                <tr
                                    key={v.id ?? i}
                                    className="border-t [&>td]:p-2"
                                >
                                    {options.map((o, j) => (
                                        <td key={j}>
                                            <select
                                                className="h-9 min-w-28 rounded-md border bg-background px-2"
                                                aria-label={o.name}
                                                value={v.values[j]}
                                                required
                                                onChange={(e) =>
                                                    updateVariant(i, {
                                                        values: v.values.map(
                                                            (val, k) =>
                                                                j === k
                                                                    ? e.target
                                                                          .value
                                                                    : val,
                                                        ),
                                                    })
                                                }
                                            >
                                                <option value="">Chọn</option>
                                                {o.values.map((value, k) => (
                                                    <option
                                                        key={k}
                                                        value={value}
                                                    >
                                                        {value}
                                                    </option>
                                                ))}
                                            </select>
                                        </td>
                                    ))}
                                    <td>
                                        <Input
                                            className="min-w-32"
                                            required
                                            maxLength={255}
                                            aria-label="SKU"
                                            value={v.sku}
                                            onChange={(e) =>
                                                updateVariant(i, {
                                                    sku: e.target.value,
                                                })
                                            }
                                        />
                                    </td>
                                    <td>
                                        <Input
                                            className="min-w-32"
                                            required
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            aria-label="Giá bán"
                                            value={v.price}
                                            onChange={(e) =>
                                                updateVariant(i, {
                                                    price: e.target.value,
                                                })
                                            }
                                        />
                                    </td>
                                    <td>
                                        <Input
                                            className="min-w-32"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            aria-label="Giá so sánh"
                                            value={v.compare_at_price ?? ''}
                                            onChange={(e) =>
                                                updateVariant(i, {
                                                    compare_at_price:
                                                        e.target.value,
                                                })
                                            }
                                        />
                                    </td>
                                    <td>
                                        <Input
                                            className="min-w-24"
                                            type="number"
                                            readOnly={!!v.id}
                                            required
                                            min="0"
                                            aria-label="Tồn kho"
                                            value={v.stock}
                                            onChange={(e) =>
                                                updateVariant(i, {
                                                    stock: e.target.value,
                                                })
                                            }
                                        />
                                    </td>
                                    <td>
                                        <input
                                            type="checkbox"
                                            checked={v.status === 'ACTIVE'}
                                            aria-label={'Bật ' + v.sku}
                                            onChange={(e) =>
                                                updateVariant(i, {
                                                    status: e.target.checked
                                                        ? 'ACTIVE'
                                                        : 'INACTIVE',
                                                })
                                            }
                                        />
                                    </td>
                                    {!review && (
                                        <td>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="text-destructive"
                                                aria-label="Xóa biến thể"
                                                disabled={
                                                    variants.length === 1 ||
                                                    !!v.sold_quantity ||
                                                    !!v.reserved_quantity
                                                }
                                                onClick={() => {
                                                    if (
                                                        !v.id ||
                                                        window.confirm(
                                                            'Xóa biến thể và tồn kho khi lưu sản phẩm?',
                                                        )
                                                    )
                                                        change(
                                                            options,
                                                            variants.filter(
                                                                (_, j) =>
                                                                    i !== j,
                                                            ),
                                                        );
                                                }}
                                            >
                                                <Trash2 />
                                            </Button>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>
        </>
    );
}
