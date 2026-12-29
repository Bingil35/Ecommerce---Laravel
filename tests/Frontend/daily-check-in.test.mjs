import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInThisContext } from 'node:vm';
import { JSDOM } from 'jsdom';
import ts from 'typescript';

const dom = new JSDOM('<!doctype html><html><body></body></html>', {
    url: 'http://localhost:8000/kala-xu',
    pretendToBeVisual: true,
});
for (const key of [
    'window',
    'document',
    'navigator',
    'HTMLElement',
    'Node',
    'Event',
    'MouseEvent',
]) {
    Object.defineProperty(globalThis, key, {
        configurable: true,
        value: dom.window[key],
    });
}
globalThis.IS_REACT_ACT_ENVIRONMENT = true;
const { act, createElement } = await import('react');
const { createRoot } = await import('react-dom/client');
const icons = await import('lucide-react');
const require = createRequire(import.meta.url);

function status(overrides = {}) {
    return {
        date: '2026-12-29',
        timezone: 'Asia/Ho_Chi_Minh',
        serverNow: '2026-12-29T03:00:00Z',
        nextClaimAt: '2026-12-29T17:00:00Z',
        claimedToday: false,
        day: 4,
        reward: 2,
        claimedDays: 3,
        rewards: [1, 1, 1, 2, 2, 3, 5],
        ...overrides,
    };
}

async function withPoints(options, check) {
    const data = {
        balance: 10,
        available: 10,
        dailyCheckIn: status(options.status),
        transactions: { data: [], current_page: 1, last_page: 1 },
    };
    const requests = [];
    const modules = new Map();
    let loseResponse = options.loseResponse;
    let getCount = 0;
    const stubs = new Map([
        ['lucide-react', icons],
        [
            '@inertiajs/react',
            {
                Head: () => null,
                Link: ({ href, children }) =>
                    createElement('a', { href }, children),
            },
        ],
        [
            '@/components/storefront/storefront-shell',
            {
                StorefrontShell: ({ children }) =>
                    createElement('main', null, children),
            },
        ],
        [
            '@/lib/cart-api',
            {
                errorMessage: (error) => error.message,
                cartRequest: async (url, method = 'GET', input) => {
                    requests.push({ url, method, input });
                    if (method === 'GET') {
                        if (++getCount > 1 && options.failRefresh)
                            throw new Error('Không tải lại được số dư.');
                        return structuredClone(data);
                    }
                    if (options.wait) await options.wait;
                    const credited = !data.dailyCheckIn.claimedToday;
                    if (credited) {
                        data.balance += data.dailyCheckIn.reward;
                        data.available = data.balance;
                        data.dailyCheckIn.claimedToday = true;
                        data.dailyCheckIn.claimedDays = data.dailyCheckIn.day;
                        data.transactions.data.unshift({
                            id: 'daily-entry',
                            kind: 'DAILY_CHECK_IN',
                            delta: data.dailyCheckIn.reward,
                            balance_after: data.balance,
                            reference: 'Điểm danh 29/12/2026',
                            source: 'daily-check-in:2026-12-29',
                            created_at: '2026-12-29 03:00:00',
                        });
                    }
                    if (loseResponse) {
                        loseResponse = false;
                        throw new Error('Mất kết nối, vui lòng thử lại.');
                    }
                    return structuredClone({
                        credited,
                        reward: credited ? data.dailyCheckIn.reward : 0,
                        balance: data.balance,
                        dailyCheckIn: data.dailyCheckIn,
                    });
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
        const Page = load('@/pages/storefront/kala-points').default;
        await act(async () => root.render(createElement(Page)));
        await check({ requests, data });
    } finally {
        await act(async () => root.unmount());
        container.remove();
    }
}

function claimButton() {
    return [...document.querySelectorAll('button')].find((button) =>
        /Nhận \d+ Xu hôm nay|Đang nhận|Đã nhận hôm nay/.test(
            button.textContent,
        ),
    );
}

await test('seven-day card renders the requested rewards and updates balance/history after claiming', async () => {
    await withPoints({}, async ({ requests }) => {
        assert.deepEqual(
            [...document.querySelectorAll('ol li strong')].map(
                (item) => item.textContent,
            ),
            ['+1 Xu', '+1 Xu', '+1 Xu', '+2 Xu', '+2 Xu', '+3 Xu', '+5 Xu'],
        );
        assert.match(document.body.textContent, /15 Xu qua 7 ngày/);
        assert.match(document.body.textContent, /00:00 giờ Việt Nam/);
        assert.equal(
            document.querySelectorAll('ol li [aria-label="Đã nhận"]').length,
            3,
        );
        await act(async () => claimButton().click());
        assert.equal(document.querySelector('p.text-3xl').textContent, '12 Xu');
        assert.match(document.body.textContent, /Thưởng điểm danh hằng ngày/);
        assert.equal(claimButton().disabled, true);
        assert.equal(
            document.querySelectorAll('ol li [aria-label="Đã nhận"]').length,
            4,
        );
        await act(async () => claimButton().click());
        assert.equal(
            requests.filter((request) => request.method === 'POST').length,
            1,
        );
        assert.deepEqual(
            requests.find((request) => request.method === 'POST'),
            {
                url: '/api/customer/kala-xu/check-in',
                method: 'POST',
                input: {},
            },
        );
    });
});

await test('pending claim disables the button and an already claimed day cannot send a request', async () => {
    let release;
    const wait = new Promise((resolve) => {
        release = resolve;
    });
    await withPoints({ wait }, async ({ requests }) => {
        await act(async () => claimButton().click());
        assert.equal(claimButton().disabled, true);
        assert.equal(claimButton().getAttribute('aria-busy'), 'true');
        await act(async () => claimButton().click());
        assert.equal(
            requests.filter((request) => request.method === 'POST').length,
            1,
        );
        await act(async () => release());
        assert.equal(claimButton().disabled, true);
    });
    await withPoints(
        { status: { claimedToday: true, claimedDays: 7, day: 7, reward: 5 } },
        async ({ requests }) => {
            assert.equal(claimButton().disabled, true);
            assert.equal(
                document.querySelectorAll('ol li [aria-label="Đã nhận"]')
                    .length,
                7,
            );
            assert.equal(
                requests.filter((request) => request.method === 'POST').length,
                0,
            );
        },
    );
});

await test('lost claim response can be retried without showing a second credit', async () => {
    await withPoints({ loseResponse: true }, async ({ data }) => {
        await act(async () => claimButton().click());
        assert.match(
            document.querySelector('[role="alert"]').textContent,
            /Mất kết nối/,
        );
        assert.equal(claimButton().disabled, false);
        await act(async () => claimButton().click());
        assert.equal(data.balance, 12);
        assert.equal(data.transactions.data.length, 1);
        assert.equal(claimButton().disabled, true);
        assert.match(document.body.textContent, /Bạn đã nhận Xu hôm nay rồi/);
    });
});

await test('successful claim keeps its confirmed balance and disabled state if history refresh fails', async () => {
    await withPoints({ failRefresh: true }, async () => {
        await act(async () => claimButton().click());
        assert.equal(document.querySelector('p.text-3xl').textContent, '12 Xu');
        assert.equal(claimButton().disabled, true);
        assert.match(document.body.textContent, /Không tải lại được số dư/);
    });
});

await test('midnight refresh delay follows server time and the old timer is cleaned up', async () => {
    const originalSet = window.setTimeout;
    const originalClear = window.clearTimeout;
    const timers = [];
    const cleared = [];
    window.setTimeout = (callback, delay) => {
        timers.push({ callback, delay });
        return timers.length;
    };
    window.clearTimeout = (id) => cleared.push(id);
    try {
        await withPoints({}, async ({ requests }) => {
            assert.equal(timers[0].delay, 14 * 60 * 60 * 1000 + 250);
            const before = requests.length;
            await act(async () => timers[0].callback());
            assert.equal(requests.length, before + 1);
        });
        assert.ok(cleared.length > 0);
    } finally {
        window.setTimeout = originalSet;
        window.clearTimeout = originalClear;
    }
});
