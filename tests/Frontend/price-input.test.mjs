import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ts from 'typescript';

// Nạp chính lib/price-input.ts (không phụ thuộc module nào) sau khi biên dịch TypeScript sang ESM.
const source = readFileSync(
    new URL('../../resources/js/lib/price-input.ts', import.meta.url),
    'utf8',
);
const { outputText } = ts.transpileModule(source, {
    compilerOptions: {
        module: ts.ModuleKind.ESNext,
        target: ts.ScriptTarget.ES2022,
    },
});
const { normalizePrice, comparePrices } = await import(
    `data:text/javascript;base64,${Buffer.from(outputText).toString('base64')}`
);

await test('giữ nguyên giá thập phân thường và chuỗi rỗng', () => {
    assert.equal(normalizePrice(''), '');
    assert.equal(normalizePrice('   '), '');
    assert.equal(normalizePrice('199500'), '199500');
    assert.equal(normalizePrice(' 199500.5 '), '199500.5');
    assert.equal(normalizePrice('0'), '0');
    assert.equal(normalizePrice('9999999999999999'), '9999999999999999');
});

await test('đổi dạng số mũ sang thập phân mà không làm tròn', () => {
    assert.equal(normalizePrice('1e5'), '100000');
    assert.equal(normalizePrice('1.5E5'), '150000');
    assert.equal(normalizePrice('25e-1'), '2.5');
    assert.equal(normalizePrice('.5e2'), '50');
    assert.equal(normalizePrice('1e-16'), '0.0000000000000001');
    assert.equal(normalizePrice('9.999999999999999e15'), '9999999999999999');
    assert.equal(
        normalizePrice('123456789012345.6789e0'),
        '123456789012345.6789',
    );
    assert.equal(normalizePrice('0e999'), '0');
});

await test('báo lỗi thay vì đổi giá khi không biểu diễn chính xác được trong phạm vi hỗ trợ', () => {
    assert.equal(normalizePrice('1e-999'), null);
    assert.equal(normalizePrice('1e-17'), null);
    assert.equal(normalizePrice('1e16'), null);
    assert.equal(normalizePrice('1e999'), null);
    assert.equal(normalizePrice(`1e${'9'.repeat(400)}`), null);
    assert.equal(normalizePrice(`1e-${'9'.repeat(400)}`), null);
    assert.equal(normalizePrice('12345678901234567'), null);
});

await test('từ chối giá không phải số không âm dạng thập phân', () => {
    for (const value of [
        '-1',
        'abc',
        '0x10',
        '1e',
        'e5',
        '.',
        '1,5',
        'Infinity',
        '1e5.5',
    ]) {
        assert.equal(normalizePrice(value), null, value);
    }
});

await test('so sánh giá chính xác, kể cả 16 chữ số kèm phần thập phân', () => {
    assert.equal(comparePrices('100000', '100000'), 0);
    assert.ok(comparePrices('2.5', '10') < 0);
    assert.ok(comparePrices('0.5', '5') < 0);
    assert.ok(comparePrices('199500.5', '199500') > 0);
    assert.ok(comparePrices('9999999999999998.99', '9999999999999998.98') > 0);
    assert.equal(comparePrices('1.10', '1.1'), 0);
});
