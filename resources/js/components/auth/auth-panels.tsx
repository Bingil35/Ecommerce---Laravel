import type { LucideIcon } from 'lucide-react';
import {
    Headset,
    KeyRound,
    MailCheck,
    ShieldCheck,
    Star,
    Truck,
} from 'lucide-react';
import { KalaLogo } from '@/components/auth/kala-brand';
import { cn } from '@/lib/utils';

export type AuthPanelVariant = 'welcome' | 'journey' | 'recovery';

type Feature = { icon: LucideIcon; label: string };

/** Hàng mục cam kết có vạch ngăn dọc ở chân cột trái (ảnh 01). */
function FeatureRow({ items }: { items: Feature[] }) {
    return (
        <ul
            className={cn(
                'grid divide-x divide-kala-field-border',
                items.length === 4 ? 'grid-cols-4' : 'grid-cols-3',
            )}
        >
            {items.map(({ icon: Icon, label }) => (
                <li
                    key={label}
                    className="flex items-center gap-2 px-3 first:pl-0 last:pr-0"
                >
                    <Icon
                        className="size-5 shrink-0 text-kala-navy"
                        aria-hidden="true"
                    />
                    <span className="text-xs leading-snug text-kala-muted">
                        {label}
                    </span>
                </li>
            ))}
        </ul>
    );
}

/** Ảnh 01 - màn đăng nhập. */
function WelcomePanel() {
    return (
        <>
            <KalaLogo />
            <div className="mt-12">
                <h2 className="text-3xl leading-tight font-semibold tracking-tight text-kala-navy">
                    Chào mừng bạn
                    <br />
                    đến với Kala!
                </h2>
                <p className="mt-4 max-w-xs text-sm leading-relaxed text-kala-muted">
                    Khám phá hàng ngàn sản phẩm chất lượng và trải nghiệm mua
                    sắm tiện lợi, an toàn.
                </p>
            </div>
            {/* Chưa có ảnh minh họa chính thức: chỉ giữ khoảng trống để đẩy hàng cam kết xuống đáy. */}
            <div className="min-h-10 flex-1" aria-hidden="true" />
            <FeatureRow
                items={[
                    { icon: ShieldCheck, label: 'Sản phẩm chính hãng' },
                    { icon: Truck, label: 'Giao hàng nhanh chóng' },
                    { icon: Headset, label: 'Hỗ trợ 24/7' },
                    { icon: Star, label: 'Trải nghiệm mua sắm tốt nhất' },
                ]}
            />
        </>
    );
}

/** Ảnh 02 - màn đăng ký. */
function JourneyPanel() {
    return (
        <>
            <div>
                <KalaLogo className="text-kala-blue" />
                <p className="mt-3 max-w-sm text-sm leading-relaxed text-kala-muted">
                    Nền tảng mua sắm trực tuyến giúp bạn dễ dàng khám phá sản
                    phẩm và tìm kiếm những lựa chọn phù hợp.
                </p>
            </div>
            <div className="flex flex-1 flex-col items-center justify-center py-10 text-center">
                <div
                    role="img"
                    aria-label="Hình minh họa Kala"
                    className="flex size-48 items-center justify-center rounded-full bg-white/80"
                >
                    <span className="text-5xl font-medium text-kala-blue">
                        Kala
                    </span>
                </div>
                <h2 className="mt-10 text-xl font-semibold text-kala-navy">
                    Bắt đầu hành trình mua sắm
                </h2>
                <p className="mt-3 max-w-sm text-sm leading-relaxed text-kala-muted">
                    Tạo tài khoản Kala để khám phá sản phẩm, quản lý đơn hàng và
                    tận hưởng trải nghiệm mua sắm thuận tiện hơn.
                </p>
            </div>
            <ul className="grid grid-cols-3 gap-3">
                {[
                    ['Đa dạng', 'Nhiều sản phẩm'],
                    ['Tiện lợi', 'Mua sắm dễ dàng'],
                    ['An tâm', 'Quản lý đơn hàng'],
                ].map(([title, text]) => (
                    <li key={title} className="rounded-xl bg-white px-3 py-3">
                        <p className="text-sm font-semibold text-kala-navy">
                            {title}
                        </p>
                        <p className="mt-1 text-xs text-kala-muted">{text}</p>
                    </li>
                ))}
            </ul>
        </>
    );
}

/** Không có ảnh thiết kế: dùng cho quên/đặt lại mật khẩu và xác minh email. */
function RecoveryPanel() {
    return (
        <>
            <KalaLogo />
            <div className="mt-12">
                <h2 className="text-3xl leading-tight font-semibold tracking-tight text-kala-navy">
                    Tài khoản của bạn
                    <br />
                    luôn được bảo vệ
                </h2>
                <p className="mt-4 max-w-xs text-sm leading-relaxed text-kala-muted">
                    Chúng tôi gửi liên kết bảo mật qua email để bạn khôi phục và
                    xác minh tài khoản an toàn.
                </p>
            </div>
            {/* Chưa có ảnh minh họa chính thức: chỉ giữ khoảng trống để đẩy hàng cam kết xuống đáy. */}
            <div className="min-h-10 flex-1" aria-hidden="true" />
            <FeatureRow
                items={[
                    { icon: MailCheck, label: 'Xác minh qua email' },
                    { icon: KeyRound, label: 'Đặt lại mật khẩu dễ dàng' },
                    { icon: Headset, label: 'Hỗ trợ 24/7' },
                ]}
            />
        </>
    );
}

export function AuthPanel({ variant }: { variant: AuthPanelVariant }) {
    switch (variant) {
        case 'journey':
            return <JourneyPanel />;
        case 'recovery':
            return <RecoveryPanel />;
        default:
            return <WelcomePanel />;
    }
}
