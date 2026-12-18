import { ImageOff } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import type { PublicProductMedia } from '@/types';

/** Ảnh/video sản phẩm: khung lớn và dãy ảnh nhỏ để chuyển. */
export function ProductGallery({
    name,
    media,
    activeId,
    onSelect,
}: {
    name: string;
    media: PublicProductMedia[];
    activeId: string | null;
    onSelect: (id: string) => void;
}) {
    const active = media.find((item) => item.id === activeId) ?? media[0];
    // Ảnh hỏng thì hiện khung chữ, không tải lại để tránh lặp vô hạn.
    const [failed, setFailed] = useState<string[]>([]);
    const broken = (item: PublicProductMedia) => failed.includes(item.id);
    const markFailed = (id: string) =>
        setFailed((ids) => (ids.includes(id) ? ids : [...ids, id]));

    return (
        <div className="min-w-0 space-y-3">
            <div className="relative aspect-square overflow-hidden rounded-xl border border-kala-field-border/70 bg-white">
                {!active || broken(active) ? (
                    <div className="flex size-full flex-col items-center justify-center gap-2 p-6 text-center text-kala-muted">
                        <ImageOff className="size-10" aria-hidden="true" />
                        <span className="line-clamp-3 text-sm">{name}</span>
                    </div>
                ) : active.type === 'video' ? (
                    <video
                        key={active.id}
                        src={active.url}
                        controls
                        preload="metadata"
                        onError={() => markFailed(active.id)}
                        className="size-full bg-black object-contain"
                    >
                        <track kind="captions" />
                    </video>
                ) : (
                    <img
                        key={active.id}
                        src={active.url}
                        alt={name}
                        onError={() => markFailed(active.id)}
                        className="size-full object-contain"
                    />
                )}
            </div>

            {media.length > 1 && (
                <ul
                    className="flex gap-2 overflow-x-auto pb-1"
                    aria-label="Ảnh và video sản phẩm"
                >
                    {media.map((item, index) => (
                        <li key={item.id} className="shrink-0">
                            <button
                                type="button"
                                onClick={() => onSelect(item.id)}
                                aria-pressed={item.id === active?.id}
                                aria-label={`${item.type === 'video' ? 'Video' : 'Ảnh'} ${index + 1}`}
                                className={cn(
                                    'relative block size-16 overflow-hidden rounded-lg border-2 bg-white outline-none focus-visible:ring-2 focus-visible:ring-kala-blue',
                                    item.id === active?.id
                                        ? 'border-kala-blue'
                                        : 'border-transparent hover:border-kala-field-border',
                                )}
                            >
                                {item.type === 'video' ? (
                                    <span className="flex size-full items-center justify-center bg-kala-navy text-[11px] font-semibold text-white">
                                        Video
                                    </span>
                                ) : broken(item) ? (
                                    <ImageOff
                                        className="m-auto size-5 text-kala-muted"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <img
                                        src={item.url}
                                        alt=""
                                        loading="lazy"
                                        onError={() => markFailed(item.id)}
                                        className="size-full object-cover"
                                    />
                                )}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
