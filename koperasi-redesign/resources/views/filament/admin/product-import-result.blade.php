<div class="space-y-3">
    <ul class="flex flex-wrap gap-x-4 gap-y-1">
        <li>Dibuat: {{ $result['created'] }}</li>
        <li>Diperbarui: {{ $result['updated'] }}</li>
        <li>Dilewati: {{ $result['skipped'] }}</li>
    </ul>

    @if ($result['errors'])
        <h3 class="font-semibold">Baris yang dilewati</h3>
        <ul class="max-h-64 list-disc space-y-1 overflow-y-auto ps-5">
            @foreach ($result['errors'] as $error)
                <li>Baris {{ $error['row'] }}: {{ $error['reason'] }}</li>
            @endforeach
        </ul>
    @else
        <p>Tidak ada baris yang dilewati.</p>
    @endif
</div>
