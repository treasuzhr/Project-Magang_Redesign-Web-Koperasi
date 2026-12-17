import assert from 'node:assert/strict';
import test from 'node:test';
import { createAdminQueueNotices } from '../../resources/js/filament/admin-queue-notices.js';

test('orders, withdrawals and loans expire after 30 seconds or can be dismissed earlier', ({ mock }) => {
    mock.timers.enable({ apis: ['Date', 'setTimeout'] });
    let groups;
    const queue = createAdminQueueNotices((current) => { groups = current; });

    queue.add('withdrawals', 'Pengajuan tarik baru');
    queue.add('loans', 'Pengajuan pinjaman baru');
    queue.add('orders', 'Pesanan baru');
    mock.timers.tick(29_999);
    assert.deepEqual(groups.map(([notice]) => notice.type), ['orders', 'loans', 'withdrawals']);

    mock.timers.tick(1);
    assert.deepEqual(groups, []);
    mock.timers.tick(60_000);
    assert.deepEqual(groups, []);

    queue.add('withdrawals', 'Pengajuan tarik baru');
    queue.add('loans', 'Pengajuan pinjaman baru');
    queue.dismiss(groups[0]);
    assert.deepEqual(groups.map(([notice]) => notice.type), ['withdrawals']);
});

test('a fourth notice creates one summary and dismissing one category preserves the others', ({ mock }) => {
    mock.timers.enable({ apis: ['Date', 'setTimeout'] });
    let groups;
    const queue = createAdminQueueNotices((current) => { groups = current; });

    queue.add('orders', 'Pesanan baru');
    mock.timers.tick(1_000);
    queue.add('withdrawals', 'Pengajuan tarik baru');
    queue.add('loans', 'Pengajuan pinjaman baru');
    queue.add('orders', 'Pesanan baru');
    assert.equal(groups.length, 1);
    assert.deepEqual(groups[0].map((notice) => notice.type), ['orders', 'loans', 'withdrawals', 'orders']);

    queue.dismiss(groups[0].filter((notice) => notice.type === 'loans'));
    assert.equal(groups.length, 3);
    mock.timers.tick(29_000);
    assert.deepEqual(groups.map(([notice]) => notice.type), ['orders', 'withdrawals']);
    mock.timers.tick(1_000);
    assert.deepEqual(groups, []);
});

test('opening a list dismisses that category across pages and preserves the original expiry of other notices', ({ mock }) => {
    mock.timers.enable({ apis: ['Date', 'setTimeout'] });
    const saved = new Map();
    const storage = {
        getItem: (key) => saved.get(key),
        setItem: (key, value) => saved.set(key, value),
        removeItem: (key) => saved.delete(key),
    };
    const previousPage = createAdminQueueNotices(() => {}, storage);
    previousPage.add('orders', 'Pesanan baru');
    previousPage.add('withdrawals', 'Pengajuan tarik baru');
    previousPage.add('loans', 'Pengajuan pinjaman baru');
    previousPage.add('orders', 'Pesanan baru');
    mock.timers.tick(10_000);
    previousPage.pause();

    let groups;
    const list = createAdminQueueNotices((current) => { groups = current; }, storage);
    list.restore('orders');
    assert.deepEqual(groups.map(([notice]) => notice.type), ['loans', 'withdrawals']);

    list.restore('loans');
    assert.deepEqual(groups.map(([notice]) => notice.type), ['withdrawals']);

    mock.timers.tick(19_999);
    list.restore('dashboard');
    assert.deepEqual(groups.map(([notice]) => notice.type), ['withdrawals']);
    mock.timers.tick(1);
    assert.deepEqual(groups, []);

    list.add('withdrawals', 'Pengajuan tarik baru');
    list.restore('withdrawals');
    assert.deepEqual(groups, []);
    assert.equal(saved.size, 0);
});
