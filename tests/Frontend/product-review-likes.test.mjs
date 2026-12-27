import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInThisContext } from 'node:vm';
import { JSDOM } from 'jsdom';
import ts from 'typescript';

const dom = new JSDOM('<!doctype html><body></body>');
globalThis.window = dom.window;
globalThis.document = dom.window.document;
globalThis.IS_REACT_ACT_ENVIRONMENT = true;
const { act, createElement } = await import('react');
const { createRoot } = await import('react-dom/client');
const icons = await import('lucide-react');
const require = createRequire(import.meta.url);
const source = new URL(
    '../../resources/js/components/storefront/product-reviews.tsx',
    import.meta.url,
);
const compiled = ts.transpileModule(readFileSync(source, 'utf8'), {
    compilerOptions: {
        module: ts.ModuleKind.CommonJS,
        target: ts.ScriptTarget.ES2022,
        jsx: ts.JsxEmit.ReactJSX,
    },
});
const evaluate = runInThisContext(
    `(function(require, exports) { ${compiled.outputText}\n})`,
);

const review = {
    id: 'review-1',
    author: 'N***n',
    rating: 4,
    likes: 1,
    createdAt: null,
};

async function withReviews(check) {
    const requests = [];
    let userId = 1;
    const route = { url: () => '/reviews' };
    const mocks = {
        'lucide-react': icons,
        sonner: { toast: { error: () => {} } },
        '@inertiajs/react': {
            usePage: () => ({
                props: { auth: { user: { id: userId }, roles: ['CUSTOMER'] } },
            }),
        },
        '@/hooks/use-public-api': {
            usePublicApi: () => ({
                data: {
                    items: [review],
                    summary: { average: '4.00', count: 1, distribution: [] },
                    pagination: { page: 1, lastPage: 1 },
                },
                loading: false,
                retry: () => {},
            }),
        },
        '@/lib/cart-api': {
            cartRequest: (_url, method = 'GET') =>
                new Promise((resolve, reject) => {
                    requests.push({ method, resolve, reject });
                }),
            errorMessage: (error) => error.message,
        },
        '@/lib/storefront': { formatNumber: String },
        '@/lib/utils': { cn: (...values) => values.filter(Boolean).join(' ') },
        '@/routes/api/customer/reviews': {
            like: route,
            likes: route,
            unlike: route,
        },
        '@/routes/api/public/products': { reviews: route },
        '@/routes': {},
        '@/components/storefront/order-status-badge': {
            formatDateTime: () => '',
        },
        '@/components/storefront/star-rating': { StarRating: () => null },
        '@/components/ui/skeleton': { Skeleton: () => null },
    };
    const exports = {};
    evaluate((name) => mocks[name] ?? require(name), exports);
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    const render = () =>
        act(async () =>
            root.render(
                createElement(exports.ProductReviews, { slug: 'ly-gom' }),
            ),
        );
    const button = (label = /^Hữu ích/) =>
        [...container.querySelectorAll('button')].find((item) =>
            label.test(item.textContent),
        );
    try {
        await render();
        await check({
            requests,
            button,
            changeUser: async (id) => {
                userId = id;
                await render();
            },
        });
    } finally {
        await act(async () => root.unmount());
        container.remove();
    }
}

await test('waits for likes before choosing the write method and blocks duplicate clicks', async () => {
    await withReviews(async ({ requests, button }) => {
        assert.equal(button().disabled, true);
        assert.equal(button().hasAttribute('aria-pressed'), false);
        await act(async () => button().click());
        assert.deepEqual(
            requests.map(({ method }) => method),
            ['GET'],
        );
        await act(async () => requests[0].resolve({ liked: [review.id] }));
        assert.equal(button().getAttribute('aria-pressed'), 'true');

        await act(async () => {
            button().click();
            button().click();
        });
        assert.equal(button().disabled, true);
        assert.deepEqual(
            requests.map(({ method }) => method),
            ['GET', 'DELETE'],
        );
        await act(async () => requests[1].resolve({ liked: false, likes: 0 }));
        assert.equal(button().getAttribute('aria-pressed'), 'false');
        assert.equal(button().disabled, false);
    });
});

await test('retries a failed lookup and ignores another account’s late response', async () => {
    await withReviews(async ({ requests, button, changeUser }) => {
        await act(async () => requests[0].reject(new Error('Offline')));
        assert.equal(button().disabled, true);
        await act(async () => button(/^Thử lại trạng thái hữu ích$/).click());
        await changeUser(2);
        await act(async () => requests[1].resolve({ liked: [review.id] }));
        assert.equal(button().disabled, true);
        await act(async () => requests[2].resolve({ liked: [] }));
        assert.equal(button().getAttribute('aria-pressed'), 'false');
        await act(async () => button().click());
        assert.equal(requests[3].method, 'PUT');
    });
});

await test('reloads status after an ambiguous write failure before allowing another toggle', async () => {
    await withReviews(async ({ requests, button }) => {
        await act(async () => requests[0].resolve({ liked: [] }));
        await act(async () => button().click());
        assert.equal(requests[1].method, 'PUT');
        await act(async () => requests[1].reject(new Error('Response lost')));
        assert.equal(button().disabled, true);
        assert.equal(requests[2].method, 'GET');
        await act(async () => requests[2].resolve({ liked: [review.id] }));
        await act(async () => button().click());
        assert.equal(requests[3].method, 'DELETE');
    });
});
