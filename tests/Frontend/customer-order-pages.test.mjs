import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInThisContext } from 'node:vm';
import { JSDOM } from 'jsdom';
import ts from 'typescript';

const dom = new JSDOM('<!doctype html><html><body></body></html>', {
    url: 'http://localhost:8000/orders',
    pretendToBeVisual: true,
});
for (const key of [
    'window',
    'document',
    'navigator',
    'Node',
    'NodeFilter',
    'Element',
    'HTMLElement',
    'HTMLInputElement',
    'HTMLTextAreaElement',
    'HTMLButtonElement',
    'DocumentFragment',
    'MutationObserver',
    'CustomEvent',
    'Event',
    'MouseEvent',
    'KeyboardEvent',
    'getComputedStyle',
    'requestAnimationFrame',
    'cancelAnimationFrame',
]) {
    const value = dom.window[key];
    Object.defineProperty(globalThis, key, {
        configurable: true,
        value:
            typeof value === 'function' && /^[a-z]/.test(key)
                ? value.bind(dom.window)
                : value,
    });
}
globalThis.IS_REACT_ACT_ENVIRONMENT = true;
globalThis.ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};
const { act, createElement } = await import('react');
const { createRoot } = await import('react-dom/client');
const icons = await import('lucide-react');
const require = createRequire(import.meta.url);

function fixture(status = 'PENDING') {
    return {
        id: status === 'COMPLETED' ? 'completed-order' : 'pending-order',
        order_id: 'parent-order',
        order_code:
            status === 'COMPLETED' ? 'DH261229-DEF456' : 'DH261229-ABC123',
        status,
        shop_name: 'Shop Kala',
        created_at: '2026-12-29T07:00:00Z',
        updated_at: '2026-12-29T08:00:00Z',
        payment_method: 'COD',
        subtotal: '100000',
        coupon_discount: '10000',
        points_used: 10,
        points_discount: '1000',
        total: '89000',
        shipping_fee: '0',
        points_refunded: false,
        address: {
            recipient_name: 'Người mua test',
            recipient_phone: '0901234567',
            address_detail: '123 Đường Test',
            ward: 'Phường Test',
            province_city: 'Hà Nội',
        },
        lines: [
            {
                id: `line-${status}`,
                product_id: `product-${status}`,
                product_name: `Tai nghe ${status}`,
                product_slug: 'tai-nghe',
                thumbnail_url: '/orders/private-image',
                sku: 'SKU-SNAPSHOT',
                quantity: 1,
                unit_price: '100000',
                original_price: '120000',
                line_total: '100000',
            },
        ],
        reviews: [],
        history: [{ to_status: 'PENDING', created_at: '2026-12-29T07:00:00Z' }],
    };
}

async function withPage(page, orders, check, { perPage = 20 } = {}) {
    const requests = [];
    let currentStatus = '';
    let currentPage = 1;
    let renderPage;
    const pageProps = () => {
        const status =
            currentStatus === 'DELIVERED' ? 'COMPLETED' : currentStatus;
        const filtered = orders.filter(
            (order) => !status || order.status === status,
        );
        return {
            status: currentStatus,
            orders: {
                data: structuredClone(
                    filtered.slice(
                        (currentPage - 1) * perPage,
                        currentPage * perPage,
                    ),
                ),
                current_page: currentPage,
                last_page: Math.max(1, Math.ceil(filtered.length / perPage)),
            },
        };
    };
    const modules = new Map();
    const stubs = new Map([
        ['@/routes', { products: () => '/products' }],
        ['@/routes/account', { orders: () => '/account/orders' }],
        ['@/routes/account/orders', { show: (id) => `/account/orders/${id}` }],
        ['lucide-react', icons],
        [
            '@inertiajs/react',
            {
                Head: () => null,
                router: {
                    get: (url, input, options) => {
                        requests.push({ url, method: 'INERTIA_GET', input });
                        currentStatus = input.status ?? '';
                        currentPage = input.page ?? 1;
                        options.onStart?.();
                        renderPage();
                        options.onFinish?.();
                    },
                    reload: (options) => {
                        requests.push({ method: 'INERTIA_RELOAD' });
                        renderPage();
                        options.onFinish?.();
                    },
                },
                Link: ({ href, children, ...props }) =>
                    createElement('a', { href, ...props }, children),
            },
        ],
        [
            '@/components/storefront/storefront-shell',
            {
                StorefrontShell: ({ children }) =>
                    createElement(
                        'main',
                        { 'data-testid': 'customer-storefront' },
                        children,
                    ),
            },
        ],
        [
            '@/lib/cart-api',
            {
                errorMessage: (error) => error.message,
                cartRequest: async (url, method = 'GET', input) => {
                    requests.push({ url, method, input });
                    if (method === 'POST') {
                        const order = orders.find((item) =>
                            url.includes(item.id),
                        );
                        if (url.endsWith('/cancel')) {
                            order.status = 'CANCELLED';
                            order.points_refunded = true;
                            order.history.push({
                                to_status: 'CANCELLED',
                                created_at: '2026-12-29T08:00:00Z',
                            });
                            return {};
                        }
                        if (url.endsWith('/confirm-received')) {
                            order.status = 'COMPLETED';
                            order.history.push({
                                to_status: 'COMPLETED',
                                created_at: '2026-12-29T08:00:00Z',
                            });
                            return {};
                        }
                        order.reviews.push({
                            product_id: input.productId,
                            rating: input.rating,
                            body: input.body,
                            status: 'PENDING',
                            moderation_note: null,
                        });
                        return {};
                    }
                    const parsed = new URL(url, 'http://localhost:8000');
                    if (parsed.pathname === '/api/customer/purchases') {
                        const status = parsed.searchParams.get('status');
                        return structuredClone({
                            data: orders.filter(
                                (order) => !status || order.status === status,
                            ),
                            current_page: 1,
                            last_page: 1,
                        });
                    }
                    const order = orders.find((item) =>
                        parsed.pathname.endsWith(item.id),
                    );
                    if (!order) throw new Error('Không tìm thấy đơn hàng.');
                    return structuredClone(order);
                },
            },
        ],
    ]);
    function load(specifier) {
        if (stubs.has(specifier)) return stubs.get(specifier);
        if (!specifier.startsWith('@/')) return require(specifier);
        if (modules.has(specifier)) return modules.get(specifier).exports;
        let source;
        let filename;
        for (const ext of ['.ts', '.tsx']) {
            try {
                filename = new URL(
                    `../../resources/js/${specifier.slice(2)}${ext}`,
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
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    try {
        const Component = load(`@/pages/storefront/${page}`).default;
        renderPage = () =>
            root.render(
                createElement(
                    Component,
                    page === 'order'
                        ? { order: structuredClone(orders[0]) }
                        : page === 'order-placed'
                          ? {
                                order: {
                                    id: 'parent-order',
                                    orderCode: 'INTERNAL-PARENT-CODE',
                                    total: '178000',
                                    suborders: orders.map((order) => ({
                                        id: order.id,
                                        orderCode: order.order_code,
                                        shopName: order.shop_name,
                                        total: order.total,
                                        discountAmount: '11000',
                                        items: order.lines.map((line) => ({
                                            productName: line.product_name,
                                            quantity: line.quantity,
                                            total: line.line_total,
                                        })),
                                    })),
                                },
                            }
                          : pageProps(),
                ),
            );
        await act(async () => renderPage());
        await check({ requests, container });
    } finally {
        await act(async () => root.unmount());
        container.remove();
    }
}

function button(text) {
    return [...document.querySelectorAll('button')].find(
        (item) => item.textContent === text,
    );
}

await test('customer list has images, prices, detail links and server-side status filters', async () => {
    await withPage(
        'orders',
        [fixture(), fixture('COMPLETED')],
        async ({ requests }) => {
            assert.ok(
                document.querySelector('[data-testid="customer-storefront"]'),
            );
            assert.equal(document.querySelectorAll('article').length, 2);
            assert.equal(
                requests.length,
                0,
                'initial orders render from server props without an extra API call',
            );
            assert.equal(
                document.querySelector('[aria-label="Đang tải đơn hàng"]'),
                null,
            );
            assert.equal(
                document.querySelector('img').getAttribute('src'),
                '/orders/private-image',
            );
            assert.match(document.body.textContent, /89\.000₫/);
            assert.match(document.body.textContent, /DH261229-ABC123/);
            assert.doesNotMatch(document.body.textContent, /#PENDING/);
            assert.ok(
                document.querySelector(
                    'a[href="/account/orders/pending-order"]',
                ),
            );
            assert.doesNotMatch(
                document.body.textContent,
                /Quản lý đơn hàng|Dashboard/,
            );
            await act(async () => button('Hoàn tất').click());
            assert.equal(document.querySelectorAll('article').length, 1);
            assert.ok(
                document.querySelector(
                    'a[href="/account/orders/completed-order"]',
                ),
            );
            assert.equal(
                document.querySelector(
                    'a[href="/account/orders/pending-order"]',
                ),
                null,
            );
            assert.deepEqual(requests.at(-1), {
                url: '/account/orders',
                method: 'INERTIA_GET',
                input: { status: 'DELIVERED' },
            });
        },
    );
});

await test('pagination visits the same account page and changing status resets to the first page', async () => {
    await withPage(
        'orders',
        [fixture(), fixture('COMPLETED')],
        async ({ requests }) => {
            assert.equal(requests.length, 0);
            await act(async () => button('Sau').click());
            assert.deepEqual(requests.at(-1), {
                url: '/account/orders',
                method: 'INERTIA_GET',
                input: { page: 2 },
            });
            assert.ok(
                document.querySelector(
                    'a[href="/account/orders/completed-order"]',
                ),
            );
            await act(async () => button('Hoàn tất').click());
            assert.deepEqual(requests.at(-1), {
                url: '/account/orders',
                method: 'INERTIA_GET',
                input: { status: 'DELIVERED' },
            });
            assert.equal(
                requests.some((request) => request.method === 'GET'),
                false,
            );
        },
        { perPage: 1 },
    );
});

await test('cancelling from the list refreshes server props without fetching the purchases list again', async () => {
    await withPage('orders', [fixture()], async ({ requests }) => {
        await act(async () => button('Hủy đơn').click());
        await act(async () => {
            const area = document.querySelector('[role="dialog"] textarea');
            Object.getOwnPropertyDescriptor(
                HTMLTextAreaElement.prototype,
                'value',
            ).set.call(area, 'Không còn nhu cầu mua sản phẩm.');
            area.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await act(async () => button('Xác nhận hủy đơn').click());
        assert.match(document.body.textContent, /Đã hủy/);
        assert.equal(
            requests.filter((request) => request.method === 'INERTIA_RELOAD')
                .length,
            1,
        );
        assert.equal(
            requests.some((request) => request.method === 'GET'),
            false,
        );
        assert.equal(button('Hủy đơn'), undefined);
    });
});

await test('detail shows address, purchased totals, discounts and real status history', async () => {
    await withPage('order', [fixture()], async ({ requests }) => {
        assert.equal(requests.length, 0);
        for (const text of [
            'Chi tiết đơn',
            'Người mua test',
            '0901234567',
            '123 Đường Test',
            'Lịch sử đơn hàng',
            'Voucher của shop',
            'Kala Xu (10 Xu)',
            '89.000₫',
            'SKU-SNAPSHOT',
        ])
            assert.ok(document.body.textContent.includes(text), text);
        assert.ok(document.querySelector('ol time'));
        assert.ok(button('Hủy đơn'));
        assert.equal(document.querySelector('form'), null);
    });
});

await test('cancellation asks for confirmation then refreshes the customer detail', async () => {
    await withPage('order', [fixture()], async ({ requests }) => {
        await act(async () => button('Hủy đơn').click());
        assert.ok(document.querySelector('[role="dialog"]'));
        assert.match(
            document.querySelector('[role="dialog"]').textContent,
            /Hủy đơn DH261229-ABC123/,
        );
        assert.equal(
            requests.some((request) => request.method === 'POST'),
            false,
        );
        assert.equal(button('Xác nhận hủy đơn').disabled, true);
        await act(async () => {
            const area = document.querySelector('[role="dialog"] textarea');
            Object.getOwnPropertyDescriptor(
                HTMLTextAreaElement.prototype,
                'value',
            ).set.call(area, 'Không còn nhu cầu mua sản phẩm.');
            area.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await act(async () => button('Xác nhận hủy đơn').click());
        assert.deepEqual(
            requests.find((request) => request.method === 'POST'),
            {
                url: '/api/customer/orders/sub-orders/pending-order/cancel',
                method: 'POST',
                input: { reason: 'Không còn nhu cầu mua sản phẩm.' },
            },
        );
        assert.match(document.body.textContent, /Đã hủy/);
        assert.match(document.body.textContent, /Đã hoàn 10 Kala Xu/);
        assert.equal(button('Hủy đơn'), undefined);
    });
});

await test('receipt confirmation uses the shared order API and enables reviews after completion', async () => {
    await withPage('order', [fixture('SHIPPING')], async ({ requests }) => {
        assert.equal(document.querySelector('form'), null);
        await act(async () => button('Đã nhận hàng').click());
        assert.ok(document.querySelector('[role="dialog"]'));
        assert.equal(
            requests.some((request) => request.method === 'POST'),
            false,
        );
        await act(async () => button('Xác nhận đã nhận đủ hàng').click());
        assert.deepEqual(
            requests.find((request) => request.method === 'POST'),
            {
                url: '/api/customer/orders/sub-orders/pending-order/confirm-received',
                method: 'POST',
                input: {},
            },
        );
        assert.match(document.body.textContent, /Hoàn tất/);
        assert.ok(document.querySelector('form'));
        assert.equal(button('Đã nhận hàng'), undefined);
        assert.equal(button('Hủy đơn'), undefined);
    });
});

await test('completed order review submits the purchased product and displays pending moderation', async () => {
    await withPage('order', [fixture('COMPLETED')], async ({ requests }) => {
        assert.equal(button('Hủy đơn'), undefined);
        await act(async () =>
            document.querySelector('button[aria-label="3 sao"]').click(),
        );
        await act(async () => {
            const area = document.querySelector('textarea');
            Object.getOwnPropertyDescriptor(
                HTMLTextAreaElement.prototype,
                'value',
            ).set.call(area, 'Sản phẩm đúng mô tả, sử dụng tốt.');
            area.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await act(async () =>
            document.querySelector('form').dispatchEvent(
                new Event('submit', {
                    bubbles: true,
                    cancelable: true,
                }),
            ),
        );
        const request = requests.find((item) => item.method === 'POST');
        assert.equal(
            request.url,
            '/api/customer/purchases/completed-order/reviews',
        );
        assert.equal(request.input.productId, 'product-COMPLETED');
        assert.equal(request.input.rating, 3);
        assert.match(document.body.textContent, /Đang chờ duyệt/);
        assert.equal(document.querySelector('form'), null);
    });
});

await test('shop detail renders only the selected shop from initial server props', async () => {
    const first = fixture();
    const second = { ...fixture('COMPLETED'), shop_name: 'Shop thứ hai' };
    await withPage('order', [first, second], async ({ requests }) => {
        assert.equal(
            document.querySelectorAll('[data-testid="customer-storefront"]')
                .length,
            1,
        );
        assert.match(
            document.querySelector('h1').textContent,
            /Chi tiết đơn DH261229-ABC123/,
        );
        assert.equal(requests.length, 0);
        assert.match(document.body.textContent, /Shop Kala/);
        assert.doesNotMatch(
            document.body.textContent,
            /Shop thứ hai|DEF456|178\.000₫/,
        );
        assert.match(document.body.textContent, /89\.000₫/);
        assert.ok(document.querySelector('a[href="/account/orders"]'));
        assert.equal(document.querySelector('a[href="/orders"]'), null);
        assert.doesNotMatch(document.body.textContent, /#PENDING|#COMPLETE/);
    });
});

await test('empty purchases show a link back to products', async () => {
    await withPage('orders', [], async () => {
        assert.match(document.body.textContent, /Bạn chưa có đơn hàng nào/);
        assert.ok(document.querySelector('a[href="/products"]'));
    });
});

await test('checkout receipt shows separate shop codes and links without exposing the parent order code', async () => {
    await withPage(
        'order-placed',
        [fixture(), fixture('COMPLETED')],
        async () => {
            assert.match(document.body.textContent, /Đã tạo 2 đơn hàng/);
            assert.match(document.body.textContent, /DH261229-ABC123/);
            assert.match(document.body.textContent, /DH261229-DEF456/);
            assert.doesNotMatch(
                document.body.textContent,
                /INTERNAL-PARENT-CODE/,
            );
            assert.ok(
                document.querySelector(
                    'a[href="/account/orders/pending-order"]',
                ),
            );
            assert.ok(
                document.querySelector(
                    'a[href="/account/orders/completed-order"]',
                ),
            );
            assert.ok(document.querySelector('a[href="/account/orders"]'));
            assert.equal(
                document.querySelector(
                    'a[href="/account/orders/parent-order"]',
                ),
                null,
            );
        },
    );
});
