import { ArrowLeft, ArrowRight, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { productMedia } from '@/routes';

export type Media = {
    id?: string;
    type: 'image' | 'video';
    file?: File;
    is_cover: boolean;
};
function Preview({ item }: { item: Media }) {
    const [preview, setPreview] = useState('');
    useEffect(() => {
        if (!item.file) return;
        const url = URL.createObjectURL(item.file);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [item.file]);
    const url = item.id ? productMedia.url(item.id) : preview;
    if (!url) return null;
    return item.type === 'image' ? (
        <a href={url} target="_blank" rel="noreferrer">
            <img
                src={url}
                alt={item.file?.name ?? 'Ảnh sản phẩm'}
                className="aspect-video w-full rounded-lg bg-muted object-contain"
            />
        </a>
    ) : (
        <video
            className="aspect-video w-full rounded-lg bg-muted"
            controls
            src={url}
        />
    );
}
export default function MediaEditor({
    items,
    change,
    review,
    limits,
}: {
    items: Media[];
    change: (items: Media[]) => void;
    review: boolean;
    limits?: { file: number; request: number };
}) {
    function update(next: Media[]) {
        if (!next.some((m) => m.is_cover)) {
            const first = next.findIndex((m) => m.type === 'image');
            next = next.map((m, i) => ({ ...m, is_cover: first === i }));
        }
        change(next);
    }
    function move(i: number, step: number) {
        const next = [...items];
        next.splice(i + step, 0, ...next.splice(i, 1));
        change(next);
    }
    return (
        <section className="space-y-4 rounded-xl border p-4 text-sm">
            <h2 className="text-lg font-semibold">Ảnh và video</h2>
            {!review && (
                <label className="grid gap-2 text-muted-foreground">
                    Tối đa 20 tệp · JPG, PNG, GIF, WebP, MP4 hoặc WebM
                    {limits && (
                        <span className="text-xs">
                            Mỗi tệp tối đa {limits.file / 1048576} MB
                            {limits.request > 0 &&
                                ' · Tổng yêu cầu dưới ' +
                                    limits.request / 1048576 +
                                    ' MB'}
                        </span>
                    )}
                    <Input
                        aria-label="Tải media"
                        type="file"
                        multiple
                        accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm"
                        onChange={(e) => {
                            const files = Array.from(e.target.files ?? []);
                            e.target.value = '';
                            if (files.length + items.length > 20)
                                return toast.error(
                                    'Mỗi sản phẩm có tối đa 20 tệp.',
                                );
                            if (
                                limits &&
                                files.some((file) => file.size > limits.file)
                            )
                                return toast.error(
                                    'Có tệp vượt quá giới hạn tải lên.',
                                );
                            const bytes =
                                items.reduce(
                                    (sum, m) => sum + (m.file?.size ?? 0),
                                    0,
                                ) + files.reduce((sum, f) => sum + f.size, 0);
                            if (
                                limits &&
                                limits.request > 0 &&
                                bytes >= limits.request
                            )
                                return toast.error(
                                    'Tổng dung lượng quá lớn. Hãy lưu theo từng đợt.',
                                );
                            update([
                                ...items,
                                ...files.map((file): Media => ({
                                    file,
                                    type: file.type.startsWith('video/')
                                        ? 'video'
                                        : 'image',
                                    is_cover: false,
                                })),
                            ]);
                        }}
                    />
                </label>
            )}
            {items.length === 0 && (
                <p className="text-muted-foreground">Chưa có ảnh hoặc video.</p>
            )}
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {items.map((m, i) => (
                    <div
                        key={m.id ?? i}
                        className="space-y-2 rounded-lg border p-2"
                    >
                        <Preview item={m} />
                        {m.type === 'image' && (
                            <label className="flex items-center gap-2">
                                <input
                                    type="radio"
                                    name="cover"
                                    disabled={review}
                                    checked={Boolean(m.is_cover)}
                                    onChange={() =>
                                        change(
                                            items.map((v, j) => ({
                                                ...v,
                                                is_cover: i === j,
                                            })),
                                        )
                                    }
                                />
                                Ảnh đại diện
                            </label>
                        )}
                        {!review && (
                            <div className="flex gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={i === 0}
                                    aria-label="Đưa lên trước"
                                    onClick={() => move(i, -1)}
                                >
                                    <ArrowLeft />
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={i === items.length - 1}
                                    aria-label="Đưa ra sau"
                                    onClick={() => move(i, 1)}
                                >
                                    <ArrowRight />
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    className="ml-auto text-destructive"
                                    aria-label="Xóa media"
                                    onClick={() =>
                                        update(items.filter((_, j) => i !== j))
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        )}
                    </div>
                ))}
            </div>
        </section>
    );
}
