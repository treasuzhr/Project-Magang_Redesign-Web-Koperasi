@assets
    @vite('resources/js/filament/news-draft.js')
@endassets

<div wire:ignore data-news-draft="{{ $draftKey }}" hidden aria-live="polite" class="rounded-xl border border-gray-200 bg-white p-4">
    <p class="text-sm">Ada draf berita di peramban ini. Jika perlu, unggah ulang gambar sampul baru setelah memulihkan draf.</p>
    <div class="mt-2 flex flex-wrap gap-2">
        <x-filament::button type="button" data-news-draft-restore>Pulihkan draf</x-filament::button>
        <x-filament::button type="button" color="gray" data-news-draft-discard>Abaikan draf</x-filament::button>
    </div>
</div>
