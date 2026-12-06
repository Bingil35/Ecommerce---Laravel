import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Info } from 'lucide-react';
import {
    authLinkClass,
    secondaryButtonClass,
} from '@/components/auth/auth-form';
import { KalaLogo } from '@/components/auth/kala-brand';
import { cn } from '@/lib/utils';
import { home, register } from '@/routes';

/*
 * BẢN TẠM điều khoản sử dụng. Nội dung đang chờ pháp chế / PO duyệt.
 * Khi có bản chính thức: chỉ cần thay EFFECTIVE_DATE và SECTIONS bên dưới.
 * Placeholder dạng [IN HOA] là chỗ bắt buộc phải điền trước khi lên production.
 */

const EFFECTIVE_DATE = '[NGÀY HIỆU LỰC]';

type TermsSection = {
    title: string;
    paragraphs: string[];
};

const SECTIONS: TermsSection[] = [
    {
        title: 'Giới thiệu và phạm vi áp dụng',
        paragraphs: [
            'Kala là nền tảng thương mại điện tử nhiều người bán do [TÊN CÔNG TY] vận hành, nơi người mua và người bán gặp nhau để mua bán hàng hóa, dịch vụ.',
            'Điều khoản này áp dụng cho mọi người dùng truy cập hoặc sử dụng Kala, bao gồm người mua, người bán và khách truy cập. Khi tạo tài khoản, bạn xác nhận đã đọc, hiểu và đồng ý với điều khoản này.',
        ],
    },
    {
        title: 'Tài khoản và bảo mật',
        paragraphs: [
            'Bạn cần đủ tuổi và năng lực hành vi theo quy định pháp luật hiện hành để tự đăng ký tài khoản; nếu chưa đủ, việc sử dụng phải có sự đồng ý và giám sát của cha mẹ hoặc người giám hộ.',
            'Bạn cam kết cung cấp thông tin chính xác, đầy đủ và cập nhật khi có thay đổi.',
            'Bạn chịu trách nhiệm giữ bí mật mật khẩu và mọi hoạt động diễn ra dưới tài khoản của mình. Hãy thông báo ngay cho Kala nếu phát hiện tài khoản bị truy cập trái phép.',
        ],
    },
    {
        title: 'Quyền và trách nhiệm của người mua',
        paragraphs: [
            'Người mua được xem thông tin sản phẩm, đặt hàng, thanh toán, theo dõi đơn hàng và gửi khiếu nại theo quy trình của Kala.',
            'Người mua có trách nhiệm cung cấp thông tin nhận hàng chính xác, thanh toán đúng hạn và đánh giá sản phẩm một cách trung thực.',
        ],
    },
    {
        title: 'Quyền và trách nhiệm của người bán',
        paragraphs: [
            'Người bán được mở gian hàng, đăng bán sản phẩm và sử dụng các công cụ bán hàng Kala cung cấp sau khi đáp ứng yêu cầu xác minh của nền tảng.',
            'Người bán chịu trách nhiệm về tính hợp pháp, chất lượng, nguồn gốc và mô tả trung thực của sản phẩm; tuân thủ chính sách giao hàng, đổi trả và các nghĩa vụ pháp lý liên quan đến hoạt động kinh doanh của mình.',
        ],
    },
    {
        title: 'Thanh toán, giao hàng, đổi trả và hoàn tiền',
        paragraphs: [
            'Thanh toán được thực hiện qua các phương thức Kala hỗ trợ tại thời điểm đặt hàng. Giá và phí (nếu có) được hiển thị trước khi bạn xác nhận đơn.',
            'Việc giao hàng do người bán hoặc đơn vị vận chuyển đối tác thực hiện. Điều kiện, thời hạn đổi trả và hoàn tiền tuân theo chính sách được công bố trên Kala và trên từng sản phẩm.',
        ],
    },
    {
        title: 'Hành vi bị cấm',
        paragraphs: [
            'Không đăng bán hàng giả, hàng cấm hoặc hàng xâm phạm quyền của người khác; không gian lận, lừa đảo, thao túng đánh giá hay giá cả.',
            'Không truy cập trái phép, can thiệp vào hệ thống, thu thập dữ liệu tự động trái phép hoặc phát tán nội dung độc hại, vi phạm pháp luật hay thuần phong mỹ tục.',
            'Kala có thể tạm khóa hoặc chấm dứt tài khoản vi phạm tùy theo mức độ.',
        ],
    },
    {
        title: 'Thu thập và sử dụng dữ liệu cá nhân',
        paragraphs: [
            'Kala chỉ thu thập dữ liệu cá nhân cần thiết để cung cấp dịch vụ, xử lý đơn hàng, bảo đảm an toàn tài khoản và cải thiện trải nghiệm.',
            'Dữ liệu được bảo vệ bằng các biện pháp phù hợp, chỉ chia sẻ với bên thứ ba khi cần để thực hiện giao dịch hoặc khi pháp luật yêu cầu. Bạn có quyền yêu cầu xem, chỉnh sửa hoặc xóa dữ liệu của mình theo chính sách bảo mật của Kala.',
        ],
    },
    {
        title: 'Sở hữu trí tuệ',
        paragraphs: [
            'Giao diện, thương hiệu, logo và nội dung do Kala tạo ra thuộc quyền sở hữu của [TÊN CÔNG TY]. Bạn không được sao chép hay sử dụng cho mục đích thương mại khi chưa được phép.',
            'Người dùng giữ quyền đối với nội dung mình đăng tải, đồng thời cho phép Kala hiển thị nội dung đó trong phạm vi vận hành nền tảng.',
        ],
    },
    {
        title: 'Giới hạn trách nhiệm',
        paragraphs: [
            'Kala là nền tảng trung gian kết nối người mua và người bán. Trong phạm vi pháp luật cho phép, Kala không chịu trách nhiệm về chất lượng sản phẩm do người bán cung cấp, nhưng sẽ hỗ trợ giải quyết tranh chấp theo quy trình đã công bố.',
            'Kala không chịu trách nhiệm cho gián đoạn dịch vụ do sự kiện bất khả kháng hoặc nguyên nhân nằm ngoài khả năng kiểm soát hợp lý.',
        ],
    },
    {
        title: 'Thay đổi điều khoản và liên hệ',
        paragraphs: [
            'Kala có thể cập nhật điều khoản này. Thay đổi quan trọng sẽ được thông báo trên nền tảng hoặc qua email trước khi có hiệu lực; việc tiếp tục sử dụng sau thời điểm đó đồng nghĩa với việc bạn chấp nhận bản cập nhật.',
            'Mọi câu hỏi về điều khoản, vui lòng liên hệ [TÊN CÔNG TY] qua email [EMAIL LIÊN HỆ].',
        ],
    },
];

const sectionId = (index: number) => `muc-${index + 1}`;

export default function Terms() {
    return (
        <>
            <Head title="Điều khoản sử dụng" />

            {/* Trang công khai theo phong cách các màn xác thực (nền sáng, thẻ trắng bo góc). */}
            <div className="min-h-svh bg-kala-page px-4 py-6 [color-scheme:light] sm:px-6 sm:py-10">
                <div className="mx-auto w-full max-w-3xl">
                    <header className="mb-6 flex items-center justify-between gap-4">
                        <Link
                            href={home()}
                            className="rounded-md outline-none focus-visible:ring-2 focus-visible:ring-kala-blue"
                            aria-label="Kala - Trang chủ"
                        >
                            <KalaLogo className="text-2xl sm:text-3xl" />
                        </Link>
                        <Link
                            href={register()}
                            className={cn(
                                authLinkClass,
                                'inline-flex items-center gap-1.5 text-sm',
                            )}
                        >
                            <ArrowLeft className="size-4" aria-hidden />
                            Quay lại đăng ký
                        </Link>
                    </header>

                    <main className="rounded-3xl bg-white px-5 py-8 shadow-xl shadow-kala-navy/5 sm:px-10 sm:py-12">
                        <h1 className="text-2xl font-bold tracking-tight text-kala-navy sm:text-3xl">
                            Điều khoản sử dụng
                        </h1>
                        <p className="mt-2 text-sm text-kala-muted">
                            Ngày hiệu lực: {EFFECTIVE_DATE}
                        </p>

                        <div
                            role="note"
                            className="mt-6 flex gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
                        >
                            <Info
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden
                            />
                            <p>
                                <strong className="font-semibold">
                                    Bản tạm thời
                                </strong>{' '}
                                – nội dung đang chờ bộ phận pháp chế / PO xác
                                nhận, có thể thay đổi.
                            </p>
                        </div>

                        <nav
                            aria-labelledby="terms-toc"
                            className="mt-8 rounded-2xl bg-kala-panel p-5"
                        >
                            <h2
                                id="terms-toc"
                                className="text-sm font-semibold text-kala-navy"
                            >
                                Mục lục
                            </h2>
                            <ol className="mt-3 grid list-decimal gap-x-6 gap-y-1.5 pl-5 text-sm sm:grid-cols-2">
                                {SECTIONS.map((section, index) => (
                                    <li
                                        key={section.title}
                                        className="text-kala-muted"
                                    >
                                        <a
                                            href={`#${sectionId(index)}`}
                                            className={cn(
                                                authLinkClass,
                                                'font-medium',
                                            )}
                                        >
                                            {section.title}
                                        </a>
                                    </li>
                                ))}
                            </ol>
                        </nav>

                        <div className="mt-10 space-y-8">
                            {SECTIONS.map((section, index) => (
                                <section
                                    key={section.title}
                                    id={sectionId(index)}
                                    aria-labelledby={`${sectionId(index)}-title`}
                                    className="scroll-mt-6"
                                >
                                    <h2
                                        id={`${sectionId(index)}-title`}
                                        className="text-lg font-semibold text-kala-navy"
                                    >
                                        {index + 1}. {section.title}
                                    </h2>
                                    <div className="mt-3 space-y-3 text-sm leading-relaxed text-slate-700 sm:text-base">
                                        {section.paragraphs.map((paragraph) => (
                                            <p key={paragraph}>{paragraph}</p>
                                        ))}
                                    </div>
                                </section>
                            ))}
                        </div>

                        <div className="mt-12 border-t border-kala-field-border pt-8">
                            <Link
                                href={register()}
                                className={cn(
                                    secondaryButtonClass,
                                    'sm:w-auto',
                                )}
                            >
                                <ArrowLeft className="size-4" aria-hidden />
                                Quay lại trang đăng ký
                            </Link>
                        </div>
                    </main>
                </div>
            </div>
        </>
    );
}
