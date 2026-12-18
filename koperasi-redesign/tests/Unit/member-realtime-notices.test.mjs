import assert from 'node:assert/strict';
import test from 'node:test';
import { memberRealtimeNotice } from '../../resources/js/modules/member-realtime-notices.js';

test('member real-time events have specific Indonesian notices without amounts', () => {
    const expected = {
        'order.diproses': 'Pesanan Anda sedang diproses.',
        'order.siap': 'Pesanan Anda sudah siap diambil.',
        'order.selesai': 'Pesanan Anda telah selesai.',
        'order.batal': 'Pesanan Anda dibatalkan.',
        'loan.disetujui': 'Pinjaman Anda disetujui.',
        'loan.berjalan': 'Pinjaman Anda sudah dicairkan.',
        'loan.lunas': 'Pinjaman Anda sudah lunas.',
        'loan.ditolak': 'Pengajuan pinjaman Anda ditolak.',
        'loan.angsuran-dibayar': 'Pembayaran angsuran Anda sudah dicatat.',
        'withdrawal.disetujui': 'Pengajuan tarik simpanan Anda disetujui.',
        'withdrawal.ditolak': 'Pengajuan tarik simpanan Anda ditolak.',
        'savings.dicatat': 'Transaksi simpanan Anda sudah dicatat.',
        'savings.dikoreksi': 'Transaksi simpanan Anda sudah dikoreksi.',
        'savings.diimpor': 'Riwayat simpanan Anda diperbarui.',
    };

    for (const [type, notice] of Object.entries(expected)) {
        assert.equal(memberRealtimeNotice(type), notice, type);
    }
});

test('unknown member events leave message selection to the caller', () => {
    assert.equal(memberRealtimeNotice('order.unknown'), null);
    assert.equal(memberRealtimeNotice('constructor'), null);
});
