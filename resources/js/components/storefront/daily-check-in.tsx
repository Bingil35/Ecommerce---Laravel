import { CalendarCheck, Check, CheckCircle2, Coins, Gift } from 'lucide-react';
import { useEffect, useState } from 'react';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import { cn } from '@/lib/utils';
import type { CheckInResult, DailyCheckInStatus } from '@/types/kala-check-in';

export function DailyCheckInCard({
    state,
    onClaimed,
    onRefresh,
}: {
    state: DailyCheckInStatus;
    onClaimed: (result: CheckInResult) => Promise<void>;
    onRefresh: () => Promise<void>;
}) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [message, setMessage] = useState('');
    useEffect(() => {
        const reset = Date.parse(state.nextClaimAt);
        const serverOffset = Date.parse(state.serverNow) - Date.now();
        const refreshIfNewDay = () => {
            if (Date.now() + serverOffset >= reset) void onRefresh();
        };
        const onVisibility = () => {
            if (document.visibilityState === 'visible') refreshIfNewDay();
        };
        const timer = window.setTimeout(
            () => void onRefresh(),
            Math.max(0, reset - Date.parse(state.serverNow)) + 250,
        );
        window.addEventListener('focus', refreshIfNewDay);
        document.addEventListener('visibilitychange', onVisibility);
        return () => {
            window.clearTimeout(timer);
            window.removeEventListener('focus', refreshIfNewDay);
            document.removeEventListener('visibilitychange', onVisibility);
        };
    }, [state.nextClaimAt, state.serverNow, onRefresh]);

    return (
        <section
            aria-labelledby="daily-check-in-heading"
            className="space-y-5 rounded-2xl border border-amber-200 bg-gradient-to-br from-amber-50 via-white to-orange-50 p-4 sm:p-6"
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex gap-3">
                    <div className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
                        <CalendarCheck className="size-6" aria-hidden />
                    </div>
                    <div>
                        <h2
                            id="daily-check-in-heading"
                            className="text-lg font-bold text-kala-navy"
                        >
                            Điểm danh mỗi ngày
                        </h2>
                        <p className="mt-1 text-xs text-kala-muted">
                            Tích lũy{' '}
                            {state.rewards.reduce(
                                (sum, points) => sum + points,
                                0,
                            )}{' '}
                            Xu qua {state.rewards.length} ngày liên tiếp
                        </p>
                    </div>
                </div>
                <span className="rounded-full bg-white px-3 py-1 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">
                    Ngày {state.day}/{state.rewards.length}
                </span>
            </div>
            <ol
                aria-label="Lịch thưởng điểm danh 7 ngày"
                className="grid grid-cols-4 gap-2 sm:grid-cols-7"
            >
                {state.rewards.map((points, index) => {
                    const completed = index < state.claimedDays;
                    const today = index === state.day - 1;
                    return (
                        <li
                            key={index}
                            aria-current={today ? 'step' : undefined}
                            className={cn(
                                'flex flex-col items-center gap-2 rounded-xl border px-1 py-3 text-center',
                                completed
                                    ? 'border-emerald-200 bg-emerald-50'
                                    : today
                                      ? 'border-amber-400 bg-amber-100/70 ring-2 ring-amber-200'
                                      : 'border-kala-field-border/60 bg-white/80',
                            )}
                        >
                            <span
                                className={cn(
                                    'text-[11px] font-medium',
                                    today
                                        ? 'text-amber-900'
                                        : 'text-kala-muted',
                                )}
                            >
                                Ngày {index + 1}
                            </span>
                            {completed ? (
                                <CheckCircle2
                                    className="size-6 text-emerald-600"
                                    aria-label="Đã nhận"
                                />
                            ) : index === state.rewards.length - 1 ? (
                                <Gift
                                    className="size-6 text-amber-600"
                                    aria-hidden
                                />
                            ) : (
                                <Coins
                                    className={cn(
                                        'size-6',
                                        today
                                            ? 'text-amber-600'
                                            : 'text-amber-400',
                                    )}
                                    aria-hidden
                                />
                            )}
                            <strong
                                className={cn(
                                    'text-sm',
                                    completed
                                        ? 'text-emerald-700'
                                        : 'text-kala-navy',
                                )}
                            >
                                +{points} Xu
                            </strong>
                        </li>
                    );
                })}
            </ol>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-kala-muted">
                    {state.claimedToday ? (
                        <>
                            Bạn đã nhận{' '}
                            <strong className="text-amber-800">
                                {state.reward} Xu
                            </strong>{' '}
                            hôm nay.
                        </>
                    ) : (
                        <>
                            Điểm danh hôm nay để nhận{' '}
                            <strong className="text-amber-800">
                                {state.reward} Xu
                            </strong>
                            .
                        </>
                    )}
                </p>
                <button
                    type="button"
                    disabled={busy || state.claimedToday}
                    aria-busy={busy}
                    className="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-kala-blue px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-kala-blue-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-kala-blue disabled:cursor-default disabled:bg-slate-100 disabled:text-slate-500 sm:w-auto"
                    onClick={async () => {
                        if (busy || state.claimedToday) return;
                        setBusy(true);
                        setError('');
                        setMessage('');
                        try {
                            const result = await cartRequest<CheckInResult>(
                                '/api/customer/kala-xu/check-in',
                                'POST',
                                {},
                            );
                            await onClaimed(result);
                            setMessage(
                                result.credited
                                    ? `Đã cộng ${result.reward} Kala Xu vào số dư của bạn.`
                                    : 'Bạn đã nhận Xu hôm nay rồi.',
                            );
                        } catch (caught) {
                            setError(errorMessage(caught));
                        } finally {
                            setBusy(false);
                        }
                    }}
                >
                    {busy ? (
                        'Đang nhận…'
                    ) : state.claimedToday ? (
                        <>
                            <Check className="size-4" aria-hidden />
                            Đã nhận hôm nay
                        </>
                    ) : (
                        <>
                            <Gift className="size-4" aria-hidden />
                            Nhận {state.reward} Xu hôm nay
                        </>
                    )}
                </button>
            </div>
            {message && (
                <p role="status" className="text-sm text-emerald-700">
                    {message}
                </p>
            )}
            {error && (
                <p role="alert" className="text-sm text-rose-700">
                    {error}
                </p>
            )}
            <p className="border-t border-amber-200/70 pt-3 text-xs leading-5 text-kala-muted">
                Mỗi ngày nhận một lần, làm mới lúc 00:00 giờ Việt Nam. Bỏ lỡ một
                ngày sẽ quay về ngày 1; sau ngày 7 bắt đầu vòng thưởng mới.
            </p>
        </section>
    );
}
