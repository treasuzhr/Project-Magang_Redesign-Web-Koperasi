@php
    $rupiah = fn (int $value): string => 'Rp '.number_format($value, 0, ',', '.');
    $heading = $payoff === null ? 'Angsuran bulan ini' : 'Rincian pelunasan';
@endphp

<section class="space-y-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700" aria-live="polite" aria-label="{{ $heading }}">
    <h3 class="text-sm font-semibold">{{ $heading }}</h3>

    @if ($payoff === null)
        @php
            $rows = [
                'Angsuran ke' => $installment->angsuran_ke.' dari '.$term,
                'Pokok' => $rupiah($installment->pokok),
                'Jasa' => $rupiah($scheduledPlan['interest'] ?? $installment->bunga),
                'Total angsuran' => $rupiah($scheduledPlan['monthly_total'] ?? $installment->total),
            ];
        @endphp
    @elseif ($payoff['plan'] !== null)
        @php
            $rows = [
                'Sisa pokok' => $rupiah($payoff['plan']['principal']),
                'Jasa bulan berjalan' => $rupiah($payoff['plan']['interest']),
            ];
        @endphp
    @else
        @php($rows = [])
        <p class="text-sm text-gray-600 dark:text-gray-400">{{ $payoff['error'] }}</p>
    @endif

    @if ($rows !== [])
        <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
            @foreach ($rows as $label => $value)
                <dt>{{ $label }}</dt>
                <dd class="text-right font-medium tabular-nums">{{ $value }}</dd>
            @endforeach
        </dl>
    @endif
</section>
