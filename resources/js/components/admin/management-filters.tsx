import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { roles } from '@/types/admin-management';
import type { Filters } from '@/types/admin-management';

export const selectClass =
    'h-10 rounded-md border border-input bg-background px-3 text-sm';

export default function ManagementFilters({
    url,
    filters,
    states,
    withRoles = false,
    placeholder = 'Nhập tên hoặc email',
}: {
    url: string;
    filters: Filters;
    states?: Record<string, string>;
    withRoles?: boolean;
    placeholder?: string;
}) {
    const form = useForm({
        search: filters.search ?? '',
        status: filters.status ?? '',
        role: filters.role ?? '',
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        if (!form.processing)
            form.get(url, { preserveState: false, preserveScroll: true });
    }
    return (
        <form
            onSubmit={submit}
            className="space-y-2"
            aria-busy={form.processing}
        >
            <div className="flex flex-wrap items-end gap-3">
                <label className="grid min-w-48 flex-1 gap-1 text-sm">
                    Tìm kiếm
                    <Input
                        type="search"
                        maxLength={100}
                        value={form.data.search}
                        placeholder={placeholder}
                        disabled={form.processing}
                        onChange={(event) =>
                            form.setData('search', event.target.value)
                        }
                    />
                </label>
                {states && (
                    <label className="grid gap-1 text-sm">
                        Trạng thái
                        <select
                            className={selectClass}
                            value={form.data.status}
                            disabled={form.processing}
                            onChange={(event) =>
                                form.setData('status', event.target.value)
                            }
                        >
                            <option value="">Tất cả trạng thái</option>
                            {Object.entries(states).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                {withRoles && (
                    <label className="grid gap-1 text-sm">
                        Vai trò
                        <select
                            className={selectClass}
                            value={form.data.role}
                            disabled={form.processing}
                            onChange={(event) =>
                                form.setData('role', event.target.value)
                            }
                        >
                            <option value="">Tất cả vai trò</option>
                            {Object.entries(roles).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                <Button disabled={form.processing}>
                    {form.processing ? 'Đang tải…' : 'Tìm kiếm'}
                </Button>
                <Button variant="outline" asChild>
                    <Link href={url}>Xóa bộ lọc</Link>
                </Button>
            </div>
            {Object.values(form.errors).map((error, index) => (
                <p
                    key={index}
                    role="alert"
                    className="text-sm text-destructive"
                >
                    {error}
                </p>
            ))}
        </form>
    );
}
