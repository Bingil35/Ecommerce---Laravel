import { Head, Link, usePage } from '@inertiajs/react';
import { MessageCircle, Send } from 'lucide-react';
import { useEffect, useState, useRef } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { chatRequest } from '@/lib/chat';
import {
    customer,
    owner as shopInbox,
    messages,
    send,
    read,
    upload,
} from '@/routes/chat';
import { show } from '@/routes/products';

type Thread = { id: string; name: string; unread: number };
type Listing = { data: Thread[]; last_page: number };
type Message = {
    id: string;
    sequence: number;
    mine: boolean;
    read: boolean;
    type: string;
    text: string | null;
    file: string | null;
    product: { name: string; slug: string } | null;
    createdAt: string;
};
type History = { items: Message[]; more: boolean };
function reason(e: unknown) {
    return e instanceof Error ? e.message : 'Không thể tải dữ liệu.';
}

export default function Inbox({ owner }: { owner: boolean }) {
    const params = new URL(usePage().url, 'http://localhost').searchParams;
    const requested = params.get('thread');
    const [id, select] = useState(requested);
    const [page, setPage] = useState(1);
    const [list, setList] = useState<Listing>();
    const [error, setError] = useState('');
    const [revision, refresh] = useState(0);
    const title = owner ? 'Hộp thư khách hàng' : 'Hộp thư của tôi';
    useEffect(() => {
        let live = true;
        async function load() {
            try {
                const result = await chatRequest<Listing>(
                    (owner ? shopInbox : customer).url({ query: { page } }),
                );
                if (live) {
                    setList(result);
                    setError('');
                }
            } catch (e) {
                if (live) setError(reason(e));
            }
        }
        void load();
        const timer = setInterval(() => {
            if (!document.hidden) void load();
        }, 10000);
        return () => {
            live = false;
            clearInterval(timer);
        };
    }, [owner, page, revision]);
    const current = list?.data.find((t) => t.id === id);
    return (
        <main className="mx-auto w-full max-w-6xl min-w-0 p-4 md:p-8">
            <Head title={title} />
            <h1 className="mb-5 text-2xl font-semibold">{title}</h1>
            {error && (
                <p role="alert" className="text-destructive">
                    {error}
                </p>
            )}
            <div className="grid overflow-hidden rounded-2xl border bg-background md:grid-cols-[17rem_minmax(0,1fr)]">
                <aside className="max-h-48 overflow-y-auto border-b md:max-h-[74vh] md:border-r md:border-b-0">
                    <h2 className="p-4 text-sm font-medium text-muted-foreground">
                        Cuộc trò chuyện
                    </h2>
                    {!list && !error && <p className="p-4">Đang tải…</p>}
                    {list?.data.length === 0 && (
                        <p className="p-4 text-sm">Chưa có cuộc trò chuyện.</p>
                    )}
                    {list?.data.map((t) => (
                        <button
                            key={t.id}
                            aria-pressed={id === t.id}
                            className="flex w-full items-center justify-between gap-2 px-4 py-3 text-left hover:bg-muted aria-pressed:bg-muted"
                            onClick={() => select(t.id)}
                        >
                            <span className="truncate font-medium">
                                {t.name}
                            </span>
                            {t.unread > 0 && (
                                <span className="shrink-0 rounded-full bg-blue-600 px-2 py-1 text-xs text-white">
                                    {t.unread} chưa đọc
                                </span>
                            )}
                        </button>
                    ))}
                    {list && list.last_page > 1 && (
                        <div className="flex gap-2 p-3">
                            <Button
                                variant="outline"
                                disabled={page <= 1}
                                onClick={() => setPage(page - 1)}
                            >
                                Trước
                            </Button>
                            <Button
                                variant="outline"
                                disabled={page >= list.last_page}
                                onClick={() => setPage(page + 1)}
                            >
                                Sau
                            </Button>
                        </div>
                    )}
                </aside>
                {id ? (
                    <Conversation
                        key={id}
                        id={id}
                        name={current?.name ?? 'Trò chuyện'}
                        product={
                            requested === id ? params.get('product') : null
                        }
                        refresh={() => refresh((n) => n + 1)}
                    />
                ) : (
                    <div className="grid min-h-72 place-content-center gap-3 p-6 text-center text-muted-foreground">
                        <MessageCircle className="mx-auto size-9" />
                        {owner
                            ? 'Chọn khách hàng để trả lời.'
                            : 'Chọn hội thoại hoặc nhắn tin cho shop từ trang sản phẩm.'}
                    </div>
                )}
            </div>
        </main>
    );
}

function Conversation({
    id,
    name,
    product,
    refresh,
}: {
    id: string;
    name: string;
    product: string | null;
    refresh: () => void;
}) {
    const [history, setHistory] = useState<History>();
    const [before, setBefore] = useState<number>();
    const [version, reload] = useState(0);
    const [loadingError, setLoadingError] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [mode, setMode] = useState('TEXT');
    const [content, setContent] = useState('');
    const retry = useRef('');
    const log = useRef<HTMLDivElement>(null);
    const end = useRef<HTMLDivElement>(null);
    const notify = useRef(refresh);
    useEffect(() => {
        notify.current = refresh;
    }, [refresh]);
    useEffect(() => {
        let active = true;
        let fetching = false;
        async function load() {
            if (fetching || document.hidden) return;
            fetching = true;
            try {
                const data = await chatRequest<History>(
                    messages.url(id, { query: { before } }),
                );
                if (!active) return;
                setHistory(data);
                setLoadingError('');
            } catch (e) {
                if (active) setLoadingError(reason(e));
            } finally {
                fetching = false;
            }
        }
        void load();
        const timer = setInterval(() => void load(), 7000);
        return () => {
            active = false;
            clearInterval(timer);
        };
    }, [id, before, version]);
    const lastId = history?.items.at(-1)?.id;
    useEffect(() => {
        end.current?.scrollIntoView({ block: 'nearest' });
    }, [lastId]);
    useEffect(() => {
        const container = log.current;
        if (!container || !history) return;
        let active = true;
        // The viewport also clips messages outside the scrollable log.
        const observer = new IntersectionObserver(
            (entries) => {
                if (!active || document.hidden) return;
                const ids: string[] = [];
                for (const entry of entries) {
                    const message = entry.target.getAttribute('data-unread');
                    if (
                        message &&
                        entry.isIntersecting &&
                        entry.intersectionRatio > 0
                    ) {
                        ids.push(message);
                        observer.unobserve(entry.target);
                    }
                }
                if (ids.length) {
                    void chatRequest(read.url(id), 'PUT', { ids })
                        .then(() => {
                            if (active) notify.current();
                        })
                        .catch((e) => {
                            if (active) setLoadingError(reason(e));
                        });
                }
            },
            { threshold: [0, 0.01] },
        );
        function observe() {
            observer.disconnect();
            if (!document.hidden)
                container
                    ?.querySelectorAll('[data-unread]')
                    .forEach((node) => observer.observe(node));
        }
        observe();
        document.addEventListener('visibilitychange', observe);
        return () => {
            active = false;
            observer.disconnect();
            document.removeEventListener('visibilitychange', observe);
        };
    }, [id, history]);
    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy) return;
        const form = event.currentTarget;
        setBusy(true);
        setError('');
        try {
            retry.current ||= crypto.randomUUID();
            if (mode === 'FILE') {
                const data = new FormData(form);
                data.set('clientId', retry.current);
                await chatRequest(upload.url(id), 'POST', data);
            } else
                await chatRequest(send.url(id), 'POST', {
                    clientId: retry.current,
                    type: mode,
                    content,
                });
            retry.current = '';
            form.reset();
            setContent('');
            setMode('TEXT');
            setBefore(undefined);
            reload((n) => n + 1);
            refresh();
        } catch (e) {
            setError(reason(e));
        } finally {
            setBusy(false);
        }
    }
    return (
        <section className="min-w-0">
            <h2 className="border-b p-4 font-semibold">{name}</h2>
            {loadingError && (
                <p role="alert" className="p-3 text-destructive">
                    {loadingError}
                </p>
            )}
            <div
                ref={log}
                role="log"
                className="h-[45vh] space-y-3 overflow-y-auto bg-muted/30 p-4"
            >
                {!history && !loadingError && <p>Đang tải tin nhắn…</p>}
                {history?.more && (
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setBefore(history.items[0].sequence)}
                    >
                        Tin cũ hơn
                    </Button>
                )}
                {history?.items.length === 0 && (
                    <p className="text-center text-muted-foreground">
                        Gửi tin nhắn đầu tiên để bắt đầu.
                    </p>
                )}
                {history?.items.map((m) => (
                    <article
                        key={m.id}
                        className={
                            'w-fit max-w-[85%] rounded-2xl px-4 py-2 shadow-sm ' +
                            (m.mine
                                ? 'ml-auto bg-blue-600 text-white'
                                : 'border bg-background')
                        }
                    >
                        <div
                            data-unread={!m.mine && !m.read ? m.id : undefined}
                        >
                            {m.type === 'TEXT' && (
                                <p className="break-words whitespace-pre-wrap">
                                    {m.text}
                                </p>
                            )}
                            {m.type === 'IMAGE' && m.file && (
                                <img
                                    className="max-h-60 rounded-lg"
                                    src={m.file}
                                    alt="Ảnh đính kèm"
                                />
                            )}
                            {m.type === 'VIDEO' && m.file && (
                                <video
                                    controls
                                    preload="metadata"
                                    className="max-h-60 rounded-lg"
                                    src={m.file}
                                />
                            )}
                            {m.type === 'PRODUCT' &&
                                (m.product ? (
                                    <Link
                                        className="font-medium underline"
                                        href={show(m.product.slug)}
                                    >
                                        Sản phẩm · {m.product.name}
                                    </Link>
                                ) : (
                                    'Sản phẩm không còn hiển thị'
                                ))}
                        </div>
                        <footer className="mt-1 text-xs opacity-80">
                            {new Date(
                                m.createdAt.replace(' ', 'T') + 'Z',
                            ).toLocaleString('vi-VN')}
                            {m.mine && (m.read ? ' · Đã đọc' : ' · Đã gửi')}
                        </footer>
                    </article>
                ))}
                <div ref={end} />
            </div>
            {before && (
                <Button variant="link" onClick={() => setBefore(undefined)}>
                    Về tin mới nhất
                </Button>
            )}
            <form className="space-y-3 border-t p-4" onSubmit={submit}>
                <fieldset className="flex flex-wrap gap-2" disabled={busy}>
                    <select
                        className="rounded-md border bg-background px-2 text-sm"
                        value={mode}
                        aria-label="Loại tin nhắn"
                        onChange={(e) => {
                            retry.current = '';
                            setMode(e.target.value);
                            setContent(
                                e.target.value === 'PRODUCT'
                                    ? (product ?? '')
                                    : '',
                            );
                            setError('');
                        }}
                    >
                        <option value="TEXT">Văn bản</option>
                        <option value="PRODUCT">Sản phẩm</option>
                        <option value="FILE">Ảnh / video</option>
                    </select>
                    {mode === 'FILE' ? (
                        <Input
                            className="min-w-36 flex-1"
                            aria-label="Tệp đính kèm"
                            name="file"
                            type="file"
                            required
                            accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"
                            onChange={() => {
                                retry.current = '';
                            }}
                        />
                    ) : (
                        <Input
                            className="min-w-36 flex-1"
                            required
                            maxLength={2000}
                            value={content}
                            aria-label="Nội dung"
                            placeholder={
                                mode === 'PRODUCT'
                                    ? 'Dán liên kết sản phẩm của shop'
                                    : 'Nhập tin nhắn…'
                            }
                            onChange={(e) => {
                                retry.current = '';
                                setContent(e.target.value);
                            }}
                        />
                    )}
                    <Button
                        type="submit"
                        disabled={mode !== 'FILE' && !content.trim()}
                    >
                        <Send />
                        {busy ? 'Đang gửi…' : 'Gửi'}
                    </Button>
                </fieldset>
                {mode === 'FILE' && (
                    <p className="text-xs text-muted-foreground">
                        JPEG, PNG, WebP, MP4 hoặc WebM · tối đa 10 MB tùy cấu
                        hình máy chủ.
                    </p>
                )}
                {error && (
                    <p role="alert" className="text-destructive">
                        {error}
                    </p>
                )}
            </form>
        </section>
    );
}
