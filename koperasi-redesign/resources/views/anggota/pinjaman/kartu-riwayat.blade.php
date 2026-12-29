@php
    // TODO: petakan status asli ke warna badge.
    $statusClass = match ($row['status']) {
        'Lunas' => 'loan-history-card__status--paid',
        'Ditolak' => 'member-loan-status--rejected',
        default => 'loan-history-card__status--neutral',
    };
@endphp

<article class="loan-history-card" aria-labelledby="loan-history-number-{{ $row['id'] }}">
    <header class="loan-history-card__header">
        <div class="loan-history-card__reference">
            <p class="loan-history-card__label">No. pengajuan</p>
            <h3 id="loan-history-number-{{ $row['id'] }}">{{ $row['application_number'] }}</h3>
        </div>
        <x-anggota.badge class="loan-history-card__status {{ $statusClass }}">{{ $row['status'] }}</x-anggota.badge>
    </header>

    <dl class="loan-history-card__facts">
        <div class="loan-history-card__type">
            <dt>Jenis pinjaman</dt>
            <dd>{{ $row['loan_type'] }}</dd>
        </div>
        <div class="loan-history-card__date">
            <dt>Tanggal</dt>
            <dd><time datetime="{{ $row['date'] }}">{{ \Illuminate\Support\Carbon::parse($row['date'])->locale('id')->translatedFormat('j F Y') }}</time></dd>
        </div>
        <div class="loan-history-card__total">
            <dt>Total</dt>
            <dd>Rp {{ number_format($row['total'], 0, ',', '.') }}</dd>
        </div>
        <div class="loan-history-card__term">
            <dt>Tenor</dt>
            <dd>{{ $row['term'] }} bulan</dd>
        </div>
        <div class="loan-history-card__remaining">
            <dt>Sisa</dt>
            <dd>Rp {{ number_format($row['remaining'], 0, ',', '.') }}</dd>
        </div>
    </dl>

    <footer class="loan-history-card__footer">
        <a class="loan-history-card__detail" href="{{ $row['action_url'] }}" aria-label="{{ $row['action_aria_label'] }}">
            <x-heroicon-o-magnifying-glass aria-hidden="true" />
            Detail
        </a>
    </footer>
</article>
