const notices = {
    'order.diproses': 'Pesanan Anda sedang diproses.',
    'order.siap': 'Pesanan Anda sudah siap diambil.',
    'order.selesai': 'Pesanan Anda telah selesai.',
    'order.batal': 'Pesanan Anda dibatalkan.',
    'loan.berkas-lengkap': 'Berkas pinjaman lengkap dan sedang diperiksa Juru Bayar.',
    'loan.menunggu-ketua': 'Pengajuan pinjaman menunggu persetujuan Ketua.',
    'loan.menunggu-penolakan': 'Pengajuan pinjaman menunggu konfirmasi Kepala Unit.',
    'loan.disetujui': 'Pinjaman Anda disetujui.',
    'loan.berjalan': 'Pinjaman Anda sudah dicairkan.',
    'loan.lunas': 'Pinjaman Anda sudah lunas.',
    'loan.ditolak': 'Pengajuan pinjaman Anda ditolak.',
    'loan.angsuran-dibayar': 'Angsuran Anda telah ditandai terbayar.',
    'withdrawal.disetujui': 'Pengajuan tarik simpanan Anda disetujui.',
    'withdrawal.ditolak': 'Pengajuan tarik simpanan Anda ditolak.',
    'savings.dicatat': 'Transaksi simpanan Anda sudah dicatat.',
    'savings.dikoreksi': 'Transaksi simpanan Anda sudah dikoreksi.',
    'savings.diimpor': 'Riwayat simpanan Anda diperbarui.',
};

export function memberRealtimeNotice(type) {
    return Object.hasOwn(notices, type) ? notices[type] : null;
}
