@extends('layouts.anggota')

@section('member-content')
    @include('anggota.partials.pinjaman-styles')
    @php
        $rupiah = fn ($value) => 'Rp '.number_format($value, 0, ',', '.');
        $monthly = $loan['monthly_installment'];
        $monthlyRows = $monthly === null ? [] : ($monthly['estimated'] ? [
            'Estimasi pokok per bulan' => $rupiah($monthly['principal']),
            'Estimasi jasa per bulan' => $rupiah($monthly['interest']),
            'Estimasi total per bulan' => $rupiah($monthly['total']),
        ] : [
            'Pokok angsuran berikutnya' => $rupiah($monthly['principal']),
            'Jasa angsuran berikutnya' => $rupiah($monthly['interest']),
            'Total angsuran berikutnya' => $rupiah($monthly['total']),
        ]);
        $summaryRows = collect([
            'No. pengajuan' => $loan['application_number'],
            'Jenis pinjaman' => $loan['loan_type'],
            'Jumlah pinjaman' => $rupiah($loan['total']),
            'Tenor' => $loan['term'].' bulan',
            'Bunga per bulan' => rtrim(rtrim($loan['interest_rate'], '0'), '.').'%',
            ...$monthlyRows,
            'Metode bayar' => $loan['payment_method'],
            'Tanggal pengajuan' => \Illuminate\Support\Carbon::parse($loan['date'])->locale('id')->translatedFormat('j F Y'),
            'Tanggal disetujui' => $loan['approved_date'],
            ...(!empty($loan['disbursed_date']) ? ['Dicairkan pada' => $loan['disbursed_date']] : []),
            'Total sudah dibayar' => $rupiah($loan['paid_total']),
            'Sisa pokok' => $rupiah($loan['remaining']),
            'Sisa angsuran' => $loan['remaining_installments'].' angsuran',
            ...($loan['rejection_reason'] ? ['Alasan penolakan' => $loan['rejection_reason']] : []),
            'Jumlah tunggakan' => $loan['overdue_count'].' angsuran',
        ])->map(fn ($value, $label) => [
            'label' => $label,
            'value' => $value,
            'identifier' => ['value' => $label === 'No. pengajuan'],
            'numeric' => ['value' => str_starts_with((string) $value, 'Rp ')],
            'nowrap' => ['value' => $label === 'Tenor' || str_starts_with($label, 'Tanggal ') || $label === 'Dicairkan pada'],
        ])->values()->all();
        $summaryColumns = [['key' => 'label', 'label' => 'Informasi'], ['key' => 'value', 'label' => 'Rincian']];
        $scheduleColumns = [
            ['key' => 'number', 'label' => 'Angsuran ke'],
            ['key' => 'period', 'label' => 'Periode angsuran', 'nowrap' => true],
            ['key' => 'principal', 'label' => 'Pokok', 'format' => 'currency', 'align' => 'right'],
            ['key' => 'interest', 'label' => 'Bunga', 'format' => 'currency', 'align' => 'right'],
            ['key' => 'total', 'label' => 'Total', 'format' => 'currency', 'align' => 'right'],
            ['key' => 'status', 'label' => 'Status', 'format' => 'badge'],
            ['key' => 'paid_date', 'label' => 'Tanggal pembayaran'],
            ['key' => 'payment_type', 'label' => 'Jenis pembayaran'],
        ];
    @endphp
    <div class="member-shell page-width">
        <x-anggota.sidebar active="pinjaman" />
        <div class="member-main">
            <x-anggota.page-header eyebrow="Pinjaman" title="Detail" accent="pinjaman" :subtitle="$loan['application_number']">
                <x-slot:actions>
                    <x-anggota.back-button :href="route('anggota.pinjaman.riwayat')" />
                </x-slot:actions>
            </x-anggota.page-header>
            @fragment('loan-summary')
            <x-anggota.info-box data-member-region="loan-status">
                Status: @include('anggota.pinjaman.status-badge', ['status' => $loan['status']])
            </x-anggota.info-box>
            <x-anggota.data-table table-id="loan-summary" realtime-region="loan-summary" caption="Ringkasan pinjaman" title="Ringkasan pinjaman" :columns="$summaryColumns" :rows="$summaryRows" :show-controls="false" />
            @endfragment
            @if ($loan['needs_akad'] || $loan['akad_available'])
                <section class="loan-panel">
                    <h2 class="loan-panel__title">Dokumen akad murabahah</h2>
                    @if ($loan['akad_available'])
                        <a class="member-table-action" href="{{ route('anggota.pinjaman.akad', ['id' => $loan['id']]) }}">Unduh dokumen akad</a>
                    @else
                        <x-anggota.info-box>Dokumen akad belum tersedia.</x-anggota.info-box>
                    @endif
                </section>
            @endif
            @fragment('loan-installments')
            <x-anggota.data-table table-id="loan-installments" table-class="loan-installments-table" realtime-region="loan-installments" caption="Jadwal angsuran pinjaman" title="Jadwal angsuran" :columns="$scheduleColumns" :rows="$loan['schedule']" :show-controls="false" empty-text="Belum ada jadwal angsuran." stack-mobile />
            @endfragment
        </div>
    </div>
@endsection
