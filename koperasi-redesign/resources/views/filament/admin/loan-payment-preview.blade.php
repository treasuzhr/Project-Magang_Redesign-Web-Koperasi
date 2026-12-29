<section class="space-y-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700" aria-live="polite" aria-label="Rincian pembayaran">
    <h3 class="text-sm font-semibold">Rincian pembayaran</h3>

    @if ($error !== null)
        <p class="text-sm text-gray-600 dark:text-gray-400">{{ $error }}</p>
    @else
        @php
            $rupiah = fn (int $value): string => 'Rp '.number_format($value, 0, ',', '.');
            $rows = $type === 'tenor_maju'
                ? [
                    'Angsuran bulan ini' => $rupiah($plan['monthly_total']),
                    'Tambahan pokok' => $rupiah($plan['extra']),
                ] : [];
            $rows[$type === 'lunas_sekaligus' ? 'Total yang dibayar' : 'Total diterima'] = $rupiah($plan['total']);
            $rows += match ($type) {
                'lunas_sekaligus' => [],
                'tenor_maju' => [
                    'Sisa pokok setelah pembayaran' => $rupiah($plan['remaining_principal']),
                    'Sisa jumlah angsuran' => $plan['remaining_installments'].' angsuran',
                ],
                default => [
                    'Sisa pokok setelah pembayaran' => $rupiah($plan['remaining_principal']),
                    'Sisa tenor setelah pembayaran' => $plan['remaining_installments'].' bulan',
                ],
            };
        @endphp

        <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
            @foreach ($rows as $label => $value)
                <dt>{{ $label }}</dt>
                <dd class="text-right font-medium tabular-nums">{{ $value }}</dd>
            @endforeach
        </dl>

        @if ($type === 'lunas_sekaligus')
            <p class="text-sm">Status pinjaman akan menjadi <strong>Lunas</strong>.</p>
        @elseif ($type === 'tenor_maju')
            @if ($plan['extra'] > 0 && $plan['extra'] === $plan['max_extra'])
                <p class="text-sm">Tambahan pokok menghabiskan sisa pokok. Pertimbangkan pilihan <strong>Pelunasan sekaligus</strong>.</p>
            @endif
            <p class="text-sm text-gray-600 dark:text-gray-400">Jasa dihitung tetap dari pokok awal.</p>
        @endif
    @endif
</section>
