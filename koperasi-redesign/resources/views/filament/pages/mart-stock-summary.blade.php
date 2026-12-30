<dl class="mart-stock-recap__summary">
    <div class="mart-stock-recap__metric">
        <dt>{{ $includeInactive ? 'Produk dalam cakupan' : 'Produk aktif' }}</dt><dd>{{ $summary['total'] }}</dd>
    </div>
    <div class="mart-stock-recap__metric mart-stock-recap__metric--out">
        <dt>Stok habis</dt><dd>{{ $summary['out'] }}</dd>
    </div>
    <div class="mart-stock-recap__metric">
        <dt>Stok hampir habis</dt><dd>{{ $summary['low'] }}</dd><small>Ambang ≤ {{ $threshold }}</small>
    </div>
    <div class="mart-stock-recap__metric">
        <dt>Ketersediaan</dt>
        <dd>{{ $summary['percent'] === null ? '-' : number_format($summary['percent'], 1, ',', '.').'%' }}</dd>
        @if ($showMeter && $summary['percent'] !== null)
            <progress class="mart-stock-recap__meter" value="{{ $summary['percent'] }}" max="100" aria-label="Ketersediaan stok"></progress>
        @endif
    </div>
</dl>
