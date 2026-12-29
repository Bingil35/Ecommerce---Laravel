import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInThisContext } from 'node:vm';
import { JSDOM } from 'jsdom';
import { act, createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const icons = await import('lucide-react');
const pageData = { data: [], current_page: 1, last_page: 1 };

function createHarness(campaigns = []) {
    let inertia;
    const requests = [];
    const modules = new Map();
    function AppLayout({ children }) {
        return createElement(
            'div',
            { 'data-testid': 'management-layout' },
            children,
        );
    }
    function StorefrontShell({ children }) {
        return createElement(
            'main',
            { 'data-testid': 'storefront-shell' },
            children,
        );
    }
    const stubs = new Map([
        ['lucide-react', icons],
        [
            '@inertiajs/react',
            {
                createInertiaApp: (options) => {
                    inertia = options;
                },
                router: { on() {} },
                Head: () => null,
                Link: ({ children, href, ...props }) =>
                    createElement('a', { ...props, href }, children),
                usePage: () => ({ props: { auth: { roles: ['ADMIN'] } } }),
            },
        ],
        ['@/layouts/app-layout', AppLayout],
        ['@/layouts/auth-layout', () => null],
        ['@/layouts/settings/layout', () => null],
        ['@/components/ui/sonner', { Toaster: () => null }],
        [
            '@/components/ui/tooltip',
            { TooltipProvider: ({ children }) => children },
        ],
        ['@/hooks/use-appearance', { initializeTheme() {} }],
        ['@/lib/api-form', { redirectToExpiredLogin() {} }],
        ['@/lib/auth-form', { isSessionExpired: () => false }],
        ['@/components/storefront/storefront-shell', { StorefrontShell }],
        [
            '@/components/commerce',
            {
                action: 'action',
                field: 'field',
                Pager: () => null,
                useCommerce: () => ({
                    data: pageData,
                    error: '',
                    load: async () => {},
                }),
                CommerceShell: () => {
                    throw new Error(
                        'Management must not mount the customer shell.',
                    );
                },
            },
        ],
        [
            '@/lib/cart-api',
            { cartRequest: async () => {}, errorMessage: String },
        ],
        [
            '@/hooks/use-public-api',
            {
                usePublicApi: (url) => {
                    requests.push(url);
                    const when = new URL(
                        url,
                        'http://localhost',
                    ).searchParams.get('when');
                    return {
                        data: {
                            serverNow: '2026-12-28T00:00:00Z',
                            campaigns: {
                                ...pageData,
                                data: campaigns.filter((campaign) =>
                                    when === 'live'
                                        ? campaign.state === 'LIVE'
                                        : campaign.state === 'SCHEDULED',
                                ),
                            },
                        },
                        error: null,
                        loading: false,
                        retry() {},
                    };
                },
            },
        ],
    ]);
    function load(specifier) {
        if (stubs.has(specifier)) return stubs.get(specifier);
        if (!specifier.startsWith('@/')) return require(specifier);
        if (modules.has(specifier)) return modules.get(specifier).exports;
        let filename;
        let source;
        for (const extension of ['.ts', '.tsx']) {
            try {
                filename = new URL(
                    `../../resources/js/${specifier.slice(2)}${extension}`,
                    import.meta.url,
                );
                source = readFileSync(filename, 'utf8');
                break;
            } catch (error) {
                if (error.code !== 'ENOENT') throw error;
            }
        }
        if (source === undefined)
            throw new Error(`Missing module ${specifier}`);
        // Supply Vite's environment while exercising the real app layout resolver.
        source = source.replaceAll(
            'import.meta.env',
            "({ VITE_APP_NAME: 'Kala' })",
        );
        const compiled = ts.transpileModule(source, {
            compilerOptions: {
                module: ts.ModuleKind.CommonJS,
                target: ts.ScriptTarget.ES2022,
                jsx: ts.JsxEmit.ReactJSX,
                esModuleInterop: true,
            },
        });
        const module = { exports: {} };
        modules.set(specifier, module);
        runInThisContext(
            `(function(require,module,exports){${compiled.outputText}\n})`,
            { filename: filename.pathname },
        )(load, module, module.exports);
        return module.exports;
    }
    load('@/app');
    return { load, app: inertia, AppLayout, requests };
}

await test('public Flash Sale uses the storefront while campaign management keeps AppLayout', () => {
    const { app, AppLayout } = createHarness();
    assert.equal(app.layout('storefront/flash-sales'), null);
    assert.equal(app.layout('storefront/orders'), null);
    assert.equal(app.layout('storefront/order-detail'), null);
    assert.equal(app.layout('flash-sales/manage'), AppLayout);
});

await test('home See all links to the public customer page and renders its empty state', () => {
    const { load } = createHarness();
    const { FlashSaleSection } = load('@/components/storefront/flash-sales');
    const preview = new JSDOM(
        renderToStaticMarkup(
            createElement(FlashSaleSection, { compact: true }),
        ),
    ).window.document;
    const link = [...preview.querySelectorAll('a')].find(
        (item) => item.textContent === 'Xem tất cả',
    );
    assert.ok(link);
    assert.equal(link.getAttribute('href'), '/flash-sales');
    const Page = load('@/pages/storefront/flash-sales').default;
    const page = new JSDOM(renderToStaticMarkup(createElement(Page))).window
        .document;
    assert.ok(page.querySelector('[data-testid="storefront-shell"]'));
    assert.match(page.body.textContent, /Chưa có Flash Sale đang diễn ra/);
    assert.doesNotMatch(
        page.body.textContent,
        /Tạo chiến dịch|Duyệt chiến dịch|Quản lý Flash Sale/,
    );
});

await test('customer page displays purchase offers rather than management controls', () => {
    const offer = {
        offerId: 'offer',
        campaignId: 'campaign',
        variantId: 'variant',
        name: 'Ưu đãi cuối năm',
        productName: 'Áo Kala',
        productSlug: 'ao-kala',
        thumbnailUrl: null,
        sku: 'KALA-M',
        shopName: 'Kala Store',
        startAt: '2026-12-28T00:00:00Z',
        endAt: '2026-12-29T00:00:00Z',
        originalPrice: '100000.00',
        salePrice: '80000.00',
        quota: 10,
        remainingQuota: 3,
        perCustomerLimit: 2,
        purchasableQuantity: 2,
    };
    const { load } = createHarness([
        {
            id: 'campaign',
            name: offer.name,
            state: 'LIVE',
            startAt: offer.startAt,
            endAt: offer.endAt,
            items: [offer],
        },
    ]);
    const Page = load('@/pages/storefront/flash-sales').default;
    const page = new JSDOM(renderToStaticMarkup(createElement(Page))).window
        .document;
    assert.match(page.body.textContent, /Áo Kala/);
    assert.match(page.body.textContent, /80\.000₫/);
    assert.equal(page.querySelector('del').textContent, '100.000₫');
    assert.match(page.body.textContent, /Còn 3 \/ 10 suất/);
    assert.equal(
        page.querySelector('a[href="/products/ao-kala"]').textContent,
        'Áo Kala',
    );
    assert.doesNotMatch(
        page.body.textContent,
        /Tạo chiến dịch|Gửi duyệt|Rút về nháp/,
    );
});

await test('management page renders inside its own layout without nesting the customer shell', () => {
    const { load, app } = createHarness();
    const Manage = load('@/pages/flash-sales/manage').default;
    const Layout = app.layout('flash-sales/manage');
    const page = new JSDOM(
        renderToStaticMarkup(
            createElement(Layout, null, createElement(Manage)),
        ),
    ).window.document;
    assert.ok(page.querySelector('[data-testid="management-layout"]'));
    assert.equal(page.querySelector('[data-testid="storefront-shell"]'), null);
    assert.match(page.body.textContent, /Quản lý Flash Sale/);
    assert.match(page.body.textContent, /Tạo chiến dịch/);
});

await test('home displays all live offers in one carousel and reserves upcoming offers for the dedicated page', () => {
    const campaigns = Array.from({ length: 3 }, (_, campaign) => ({
        id: `campaign-${campaign}`,
        name: `Chiến dịch ${campaign}`,
        state: campaign === 2 ? 'SCHEDULED' : 'LIVE',
        items: Array.from({ length: 4 }, (_, item) => ({
            offerId: `${campaign}-${item}`,
            productName: `Sản phẩm ${campaign}-${item}`,
            productSlug: `san-pham-${campaign}-${item}`,
            thumbnailUrl: null,
            originalPrice: '100000.00',
            salePrice: '80000.00',
            quota: 10,
            remainingQuota: 3,
            purchasableQuantity: 2,
            perCustomerLimit: 2,
        })),
    }));
    const { load } = createHarness(campaigns);
    const { FlashSaleSection } = load('@/components/storefront/flash-sales');
    const page = new JSDOM(
        renderToStaticMarkup(
            createElement(FlashSaleSection, { compact: true }),
        ),
    ).window.document;
    assert.equal(
        page.querySelectorAll('[aria-roledescription="carousel"]').length,
        1,
    );
    const live = page.querySelector('[aria-label="Flash Sale đang diễn ra"]');
    const upcoming = page.querySelector(
        '[aria-label="Flash Sale sắp diễn ra"]',
    );
    assert.equal(live.querySelectorAll('article').length, 8);
    assert.equal(upcoming, null);
    assert.equal(live.querySelector('a[href="/products/san-pham-2-3"]'), null);
    assert.equal(page.querySelectorAll('article').length, 8);
    assert.equal(page.querySelectorAll('[role="progressbar"]').length, 8);
    assert.doesNotMatch(page.body.textContent, /Sắp diễn ra/);
    assert.equal(page.querySelector('a[href="/products/san-pham-2-3"]'), null);
});

await test('dedicated Flash Sale page switches live/upcoming offers and requests the matching API filter', async () => {
    const dom = new JSDOM('<!doctype html><div id="root"></div>', {
        url: 'http://localhost:8000/flash-sales',
    });
    const originals = new Map();
    for (const [key, value] of Object.entries({
        window: dom.window,
        document: dom.window.document,
        IS_REACT_ACT_ENVIRONMENT: true,
    })) {
        originals.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
        Object.defineProperty(globalThis, key, {
            configurable: true,
            writable: true,
            value,
        });
    }
    const campaigns = ['LIVE', 'SCHEDULED'].map((state) => ({
        id: state,
        name: `Chiến dịch ${state}`,
        state,
        startAt: '2026-12-29T00:00:00Z',
        endAt: '2026-12-30T00:00:00Z',
        items: [
            {
                offerId: state,
                productName: `Sản phẩm ${state}`,
                productSlug: state.toLowerCase(),
                thumbnailUrl: null,
                originalPrice: '100000.00',
                salePrice: '80000.00',
                quota: 10,
                remainingQuota: 8,
                perCustomerLimit: 2,
                purchasableQuantity: 2,
                startAt: '2026-12-29T00:00:00Z',
                endAt: '2026-12-30T00:00:00Z',
            },
        ],
    }));
    const { load, requests } = createHarness(campaigns);
    const { FlashSaleSection } = load('@/components/storefront/flash-sales');
    const { createRoot } = await import('react-dom/client');
    const root = createRoot(dom.window.document.getElementById('root'));
    try {
        await act(async () => root.render(createElement(FlashSaleSection)));
        const tabs = [
            ...dom.window.document.querySelectorAll('[aria-pressed]'),
        ];
        assert.equal(tabs[0].textContent, 'Đang diễn ra');
        assert.equal(tabs[0].getAttribute('aria-pressed'), 'true');
        assert.ok(
            dom.window.document.querySelector('a[href="/products/live"]'),
        );
        assert.equal(
            dom.window.document.querySelector('a[href="/products/scheduled"]'),
            null,
        );
        assert.equal(
            requests.at(-1),
            '/api/public/flash-sales?when=live&page=1',
        );
        await act(async () => tabs[1].click());
        assert.equal(tabs[1].getAttribute('aria-pressed'), 'true');
        assert.equal(tabs[0].getAttribute('aria-pressed'), 'false');
        assert.ok(
            dom.window.document.querySelector('a[href="/products/scheduled"]'),
        );
        assert.equal(
            dom.window.document.querySelector('a[href="/products/live"]'),
            null,
        );
        assert.equal(
            requests.at(-1),
            '/api/public/flash-sales?when=upcoming&page=1',
        );
        await act(async () => tabs[0].click());
        assert.ok(
            dom.window.document.querySelector('a[href="/products/live"]'),
        );
    } finally {
        await act(async () => root.unmount());
        dom.window.close();
        for (const [key, descriptor] of originals) {
            if (descriptor) Object.defineProperty(globalThis, key, descriptor);
            else delete globalThis[key];
        }
    }
});

await test('carousel advances a group, disables its edges, supports keyboard and hides controls when it fits', async () => {
    const dom = new JSDOM(
        '<!doctype html><html><body><div id="root"></div></body></html>',
        {
            pretendToBeVisual: true,
            url: 'http://localhost:8000',
        },
    );
    const originals = new Map();
    const globals = {
        window: dom.window,
        document: dom.window.document,
        HTMLElement: dom.window.HTMLElement,
        getComputedStyle: () => ({ columnGap: '12px' }),
        IS_REACT_ACT_ENVIRONMENT: true,
    };
    for (const [key, value] of Object.entries(globals)) {
        originals.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
        Object.defineProperty(globalThis, key, {
            configurable: true,
            writable: true,
            value,
        });
    }
    let viewport = 1000;
    const scrollCalls = [];
    // jsdom has no layout engine. Supply measured geometry; exercise real React events/state.
    Object.defineProperty(dom.window.HTMLElement.prototype, 'clientWidth', {
        get: () => viewport,
    });
    Object.defineProperty(dom.window.HTMLElement.prototype, 'scrollWidth', {
        get: () => 2012,
    });
    dom.window.HTMLElement.prototype.getBoundingClientRect = () => ({
        width: 190.4,
    });
    dom.window.matchMedia = () => ({ matches: true });
    dom.window.HTMLElement.prototype.scrollBy = function (options) {
        scrollCalls.push(options);
        this.scrollLeft = Math.max(
            0,
            Math.min(2012 - viewport, this.scrollLeft + options.left),
        );
        this.dispatchEvent(new dom.window.Event('scroll'));
    };
    const { createRoot } = await import('react-dom/client');
    const { load } = createHarness();
    const { ProductCarousel } = load(
        '@/components/storefront/product-carousel',
    );
    const root = createRoot(dom.window.document.getElementById('root'));
    try {
        await act(async () =>
            root.render(
                createElement(
                    ProductCarousel,
                    { label: 'Sản phẩm test' },
                    Array.from({ length: 10 }, (_, i) =>
                        createElement(
                            'a',
                            { key: i, href: `/products/${i}` },
                            `Sản phẩm ${i}`,
                        ),
                    ),
                ),
            ),
        );
        const track = dom.window.document.querySelector(
            '[aria-roledescription="carousel"]',
        );
        const previous = () =>
            dom.window.document.querySelector(
                'button[aria-label="Xem nhóm sản phẩm trước"]',
            );
        const next = () =>
            dom.window.document.querySelector(
                'button[aria-label="Xem nhóm sản phẩm tiếp theo"]',
            );
        assert.equal(previous().disabled, true);
        assert.equal(next().disabled, false);
        assert.equal(next().getAttribute('aria-controls'), track.id);
        await act(async () => next().click());
        assert.ok(Math.abs(scrollCalls[0].left - 1012) < 0.01);
        assert.equal(scrollCalls[0].behavior, 'instant');
        assert.equal(previous().disabled, false);
        assert.equal(next().disabled, true);
        await act(async () => previous().click());
        assert.ok(Math.abs(track.scrollLeft) < 0.01);
        await act(async () =>
            track.dispatchEvent(
                new dom.window.KeyboardEvent('keydown', {
                    key: 'ArrowRight',
                    bubbles: true,
                }),
            ),
        );
        assert.equal(next().disabled, true);
        const callsBeforeLinkKey = scrollCalls.length;
        await act(async () =>
            track.querySelector('a').dispatchEvent(
                new dom.window.KeyboardEvent('keydown', {
                    key: 'ArrowLeft',
                    bubbles: true,
                }),
            ),
        );
        assert.equal(scrollCalls.length, callsBeforeLinkKey);
        // Native touchpad/swipe scrolling updates the same navigation state.
        await act(async () => {
            track.scrollLeft = 0;
            track.dispatchEvent(new dom.window.Event('scroll'));
        });
        assert.equal(previous().disabled, true);
        viewport = 2200;
        await act(async () =>
            dom.window.dispatchEvent(new dom.window.Event('resize')),
        );
        assert.equal(dom.window.document.querySelectorAll('button').length, 0);
        assert.equal(track.querySelectorAll('a').length, 10);
    } finally {
        await act(async () => root.unmount());
        dom.window.close();
        for (const [key, descriptor] of originals) {
            if (descriptor) Object.defineProperty(globalThis, key, descriptor);
            else delete globalThis[key];
        }
    }
});
