import { describe, expect, it } from 'vite-plus/test';
import { createSerialQueue } from './serial-queue';

const wait = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

describe('createSerialQueue', () => {
    it('việc sau chỉ bắt đầu khi việc trước xong, dù việc trước chậm hơn', async () => {
        const queue = createSerialQueue();
        const log: string[] = [];

        const first = queue.run(async () => {
            log.push('bắt đầu áp voucher');
            await wait(30);
            log.push('xong áp voucher');

            return 'GIAM10';
        });
        const second = queue.run(async () => {
            log.push('bắt đầu xóa dòng');
            await wait(1);
            log.push('xong xóa dòng');
        });

        expect(await first).toBe('GIAM10');
        await second;
        expect(log).toEqual([
            'bắt đầu áp voucher',
            'xong áp voucher',
            'bắt đầu xóa dòng',
            'xong xóa dòng',
        ]);
    });

    it('việc lỗi trả lỗi cho người gọi nhưng không chặn việc tiếp theo', async () => {
        const queue = createSerialQueue();

        const failed = queue.run(async () => {
            throw new Error('Mã voucher không hợp lệ');
        });
        const next = queue.run(async () => 'vẫn chạy');

        await expect(failed).rejects.toThrow('Mã voucher không hợp lệ');
        expect(await next).toBe('vẫn chạy');
    });
});
