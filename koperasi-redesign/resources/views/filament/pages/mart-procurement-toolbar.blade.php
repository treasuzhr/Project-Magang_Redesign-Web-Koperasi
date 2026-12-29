<div class="fi-ta-header mart-procurement-toolbar" wire:key="procurement-toolbar-{{ $eligibleCount }}"
    x-data="{
        creating: false,
        selecting: false,
        eligibleCount: @js($eligibleCount),
        pageKeys(element) {
            return [...element.closest('.fi-ta').querySelectorAll('.fi-ta-record-checkbox')].map(checkbox => checkbox.value);
        },
    }">
    <div class="mart-procurement-toolbar__action">
        <x-filament::button
            size="sm"
            x-bind:disabled="creating || selecting || !(getSelectedRecordsCount() || eligibleCount)"
            x-on:click="
                if (creating || selecting) return;
                creating = true;
                try { await $wire.createProcurement([...selectedRecords]); }
                finally { creating = false; }
            "
        >
            <span x-text="creating ? 'Membuat draf...' : 'Buat order restok (' + (getSelectedRecordsCount() || eligibleCount) + ' produk)'">
                Buat order restok ({{ $eligibleCount }} produk)
            </span>
        </x-filament::button>
    </div>

    <div class="mart-procurement-toolbar__selection" x-cloak x-show="getSelectedRecordsCount()" aria-live="polite">
        <span x-text="getSelectedRecordsCount() + ' produk dipilih.'"></span>
        <x-filament::link tag="button" x-bind:disabled="creating || selecting"
            x-on:click="deselectAllRecords()">Hapus pilihan</x-filament::link>
        <x-filament::link tag="button" x-bind:disabled="creating || selecting"
            x-show="getSelectedRecordsCount() < eligibleCount && pageKeys($el).length && areRecordsSelected(pageKeys($el))"
            x-on:click="
                if (creating || selecting) return;
                selecting = true;
                try { selectRecords(await $wire.selectableProcurementKeys()); }
                finally { selecting = false; }
            ">
            Pilih semua {{ $eligibleCount }} produk di tab ini
        </x-filament::link>
    </div>
</div>
