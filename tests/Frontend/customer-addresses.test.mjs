import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

// Chạy chính API client TypeScript trong môi trường trình duyệt giả lập, không gọi mạng.
function clientWith(fetchResponse) {
    const requests = [];
    const redirects = [];
    const storage = new Map();
    const modules = new Map();
    const context = {
        Response,
        document: { cookie: 'XSRF-TOKEN=csrf%2Btoken' },
        window: { location: { assign: (url) => redirects.push(url) } },
        sessionStorage: { setItem: (key, value) => storage.set(key, value) },
        fetch: async (url, options) => {
            requests.push({ url, options });
            return fetchResponse();
        },
    };

    const load = (specifier) => {
        if (specifier === '@/routes') return { login: { url: () => '/login' } };
        if (!specifier.startsWith('@/lib/'))
            throw new Error(`Unexpected dependency: ${specifier}`);
        if (modules.has(specifier)) return modules.get(specifier);
        const source = readFileSync(
            new URL(
                `../../resources/js/${specifier.slice(2)}.ts`,
                import.meta.url,
            ),
            'utf8',
        );
        const compiled = ts.transpileModule(source, {
            compilerOptions: {
                module: ts.ModuleKind.CommonJS,
                target: ts.ScriptTarget.ES2022,
            },
        });
        const module = { exports: {} };
        runInNewContext(compiled.outputText, {
            ...context,
            module,
            exports: module.exports,
            require: load,
        });
        modules.set(specifier, module.exports);
        return module.exports;
    };

    return {
        client: load('@/lib/customer-addresses').customerAddresses,
        requests,
        redirects,
        storage,
    };
}

await test('lỗi máy chủ không hiển thị SQL, đường dẫn database hoặc exception tiếng Anh', async () => {
    const { client } = clientWith(
        () =>
            new Response(
                JSON.stringify({
                    message:
                        'SQLSTATE[HY000]: no such table: useraddresses (Database: D:/private/database.sqlite)',
                    errors: { recipientName: ['Internal server error'] },
                }),
                { status: 500 },
            ),
    );

    await assert.rejects(client.list(), (error) => {
        assert.equal(
            error.message,
            'Không thể xử lý địa chỉ lúc này. Vui lòng thử lại sau.',
        );
        assert.equal(Object.keys(error.errors).length, 0);
        assert.doesNotMatch(
            error.message,
            /SQLSTATE|database.sqlite|Internal server error/,
        );
        return true;
    });
});

await test('giữ lỗi validation tiếng Việt theo trường và gửi cookie CSRF đúng cách', async () => {
    const { client, requests } = clientWith(
        () =>
            new Response(
                JSON.stringify({
                    message: 'Vui lòng kiểm tra thông tin địa chỉ.',
                    errors: {
                        recipientPhone: [
                            'Vui lòng nhập số điện thoại người nhận.',
                        ],
                        addressDetail: ['Vui lòng nhập địa chỉ chi tiết.'],
                    },
                }),
                { status: 422 },
            ),
    );

    await assert.rejects(
        client.save({ recipientPhone: '', addressDetail: '' }),
        (error) => {
            assert.equal(
                error.errors.recipientPhone,
                'Vui lòng nhập số điện thoại người nhận.',
            );
            assert.equal(
                error.errors.addressDetail,
                'Vui lòng nhập địa chỉ chi tiết.',
            );
            return true;
        },
    );
    assert.equal(requests[0].options.headers['X-XSRF-TOKEN'], 'csrf+token');
    assert.equal(requests[0].options.credentials, 'same-origin');
});

await test('lỗi quyền, địa chỉ không còn tồn tại, giới hạn thao tác và danh mục đều được Việt hóa', async (parent) => {
    for (const status of [403, 404, 409, 429, 503]) {
        await parent.test(String(status), async () => {
            const { client } = clientWith(
                () =>
                    new Response(
                        JSON.stringify({
                            message: 'English exception details',
                        }),
                        { status },
                    ),
            );
            await assert.rejects(client.list(), (error) => {
                assert.equal(error.name, 'AddressApiError');
                assert.match(error.message, /[àáảãạăâđêôơư]/i);
                assert.doesNotMatch(error.message, /English exception details/);
                return true;
            });
        });
    }
});

await test('lỗi mạng được thay bằng thông báo tiếng Việt', async () => {
    const { client } = clientWith(() => {
        throw new Error('Failed to fetch');
    });
    await assert.rejects(client.list(), (error) => {
        assert.match(error.message, /Không thể kết nối tới máy chủ/);
        return true;
    });
});

await test('danh sách phản hồi sai định dạng tạo thông báo thay vì làm vỡ giao diện', async () => {
    const { client } = clientWith(
        () => new Response(JSON.stringify({ success: true, data: {} })),
    );
    await assert.rejects(client.list(), (error) => {
        assert.equal(
            error.message,
            'Không đọc được danh sách địa chỉ. Vui lòng thử tải lại.',
        );
        return true;
    });
});

await test('hết phiên hoặc CSRF chuyển về đăng nhập và ghi thông báo hết phiên', async (parent) => {
    for (const status of [401, 419]) {
        await parent.test(String(status), async () => {
            const { client, redirects, storage } = clientWith(
                () => new Response('', { status }),
            );
            await assert.rejects(client.list());
            assert.deepEqual(redirects, ['/login']);
            assert.ok(storage.has('kala:session-expired'));
        });
    }
});
