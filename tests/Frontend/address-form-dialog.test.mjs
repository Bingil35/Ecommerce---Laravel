import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInThisContext } from 'node:vm';
import { JSDOM } from 'jsdom';
import ts from 'typescript';

const dom = new JSDOM('<!doctype html><html><body></body></html>', {
    url: 'http://localhost/account/addresses',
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
    'sessionStorage',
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
// jsdom không đo kích thước; các test này chỉ kiểm tra sự kiện và dữ liệu form.
globalThis.ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};
const { act, createElement } = await import('react');
const { createRoot } = await import('react-dom/client');
const icons = await import('lucide-react');
const require = createRequire(import.meta.url);

// Nạp component sản phẩm cùng React/Radix thật; chỉ giả lập các phản hồi mạng.
function loadDialog() {
    const modules = new Map();
    const load = (specifier) => {
        if (specifier === 'lucide-react') return icons;
        if (specifier === '@/routes') return { login: { url: () => '/login' } };
        if (!specifier.startsWith('@/')) return require(specifier);
        if (modules.has(specifier)) return modules.get(specifier).exports;
        const base = new URL(
            `../../resources/js/${specifier.slice(2)}`,
            import.meta.url,
        );
        let filename;
        let source;
        for (const extension of ['.ts', '.tsx']) {
            try {
                filename = new URL(`${base.href}${extension}`);
                source = readFileSync(filename, 'utf8');
                break;
            } catch (error) {
                if (error.code !== 'ENOENT') throw error;
            }
        }
        if (source === undefined)
            throw new Error(`Missing module: ${specifier}`);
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
        const execute = runInThisContext(
            `(function(require, module, exports) { ${compiled.outputText}\n})`,
            { filename: filename.pathname },
        );
        execute(load, module, module.exports);
        return module.exports;
    };
    return load('@/components/address-form-dialog').default;
}

const address = {
    id: '12345678-1234-4234-8234-123456789012',
    recipientName: 'Huy Phạm',
    recipientPhone: '0901234567',
    provinceCity: 'Hà Nội',
    provinceCode: '01',
    ward: 'Phường Ba Đình',
    wardCode: '00004',
    addressDetail: 'Địa chỉ chưa lưu',
    isDefault: true,
    createdAt: null,
    updatedAt: null,
};

async function withDialog(props, check) {
    const requests = [];
    const originalFetch = globalThis.fetch;
    globalThis.fetch = async (url, options = {}) => {
        if (typeof url !== 'string')
            throw new Error('Expected a string API URL');
        const method = options.method ?? 'GET';
        const input = options.body ? JSON.parse(options.body) : undefined;
        requests.push({ url, method, input });
        const data =
            method === 'GET'
                ? url.includes('/wards')
                    ? [
                          {
                              code: '00004',
                              name: 'Ba Đình',
                              type: 'Phường',
                              province_code: '01',
                          },
                      ]
                    : [{ code: '01', name: 'Hà Nội' }]
                : { ...address, ...input };
        return new Response(JSON.stringify({ success: true, data }), {
            headers: { 'Content-Type': 'application/json' },
        });
    };
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    let closed = 0;
    try {
        const Dialog = loadDialog();
        await act(async () => {
            root.render(
                createElement(Dialog, {
                    address,
                    firstAddress: false,
                    onClose: () => {
                        closed++;
                        root.render(null);
                    },
                    onSaved: async () => {},
                    ...props,
                }),
            );
        });
        await check({ requests, closed: () => closed });
    } finally {
        await act(async () => root.unmount());
        container.remove();
        globalThis.fetch = originalFetch;
    }
}

async function save() {
    await act(async () => {
        document.querySelector('form').dispatchEvent(
            new Event('submit', {
                bubbles: true,
                cancelable: true,
            }),
        );
    });
}

await test('form tải tỉnh và xã từ cùng API nội bộ dùng để kiểm tra địa chỉ', async () => {
    await withDialog({}, async ({ requests }) => {
        assert.deepEqual(
            requests.map((request) => request.url),
            [
                '/api/customer/addresses/catalog/provinces',
                '/api/customer/addresses/catalog/provinces/01/wards',
            ],
        );
        assert.equal(document.getElementById('provinceCode').value, 'Hà Nội');
        assert.equal(
            document.getElementById('wardCode').value,
            'Phường Ba Đình',
        );
        assert.equal(
            document.querySelector('button[type="submit"]').disabled,
            false,
        );
    });
});

await test('sửa địa chỉ từng mặc định không gửi lại lựa chọn mặc định cũ', async () => {
    await withDialog({}, async ({ requests }) => {
        assert.equal(
            document.querySelector('#isDefault').getAttribute('aria-checked'),
            'true',
        );
        await save();
        const write = requests.find((request) => request.method === 'PUT');
        assert.ok(write);
        assert.equal(write.input.isDefault, false);
    });
});

await test('form địa chỉ đầu tiên để backend quyết định mặc định khi lưu', async () => {
    await withDialog(
        { address: null, firstAddress: true },
        async ({ requests }) => {
            assert.equal(
                document
                    .querySelector('#isDefault')
                    .getAttribute('aria-checked'),
                'true',
            );
            await save();
            const write = requests.find((request) => request.method === 'POST');
            assert.ok(write);
            assert.equal(write.input.isDefault, false);
        },
    );
});

await test('chỉ thao tác chọn mặc định chủ động mới gửi isDefault true', async () => {
    await withDialog(
        { address: { ...address, isDefault: false } },
        async ({ requests }) => {
            await act(async () => document.querySelector('#isDefault').click());
            await save();
            assert.equal(
                requests.find((request) => request.method === 'PUT').input
                    .isDefault,
                true,
            );
        },
    );
});

for (const field of ['provinceCode', 'wardCode']) {
    await test(`Escape đóng riêng danh sách ${field}, giữ form và dữ liệu`, async () => {
        await withDialog({}, async ({ closed }) => {
            const unsaved = 'Thông tin mới chưa lưu';
            await act(async () => {
                const detail = document.getElementById('addressDetail');
                Object.getOwnPropertyDescriptor(
                    HTMLInputElement.prototype,
                    'value',
                ).set.call(detail, unsaved);
                detail.dispatchEvent(new Event('input', { bubbles: true }));
            });
            const input = document.getElementById(field);
            await act(async () => input.focus());
            assert.equal(input.getAttribute('aria-expanded'), 'true');
            assert.ok(document.querySelector('[role="listbox"]'));
            await act(async () =>
                input.dispatchEvent(
                    new KeyboardEvent('keydown', {
                        key: 'Escape',
                        bubbles: true,
                        cancelable: true,
                    }),
                ),
            );
            assert.equal(closed(), 0);
            assert.ok(document.querySelector('[role="dialog"]'));
            assert.equal(document.querySelector('[role="listbox"]'), null);
            assert.equal(
                document.getElementById('addressDetail').value,
                unsaved,
            );
            await act(async () =>
                input.dispatchEvent(
                    new KeyboardEvent('keydown', {
                        key: 'Escape',
                        bubbles: true,
                        cancelable: true,
                    }),
                ),
            );
            assert.equal(closed(), 1);
        });
    });
}

dom.window.close();
