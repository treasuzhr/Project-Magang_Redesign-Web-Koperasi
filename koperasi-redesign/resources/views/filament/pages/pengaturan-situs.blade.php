<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6 pt-4">
        {{ $this->form }}
        <div class="sticky bottom-0 z-10 -mx-4 border-t border-gray-200 bg-white/95 px-4 py-3 backdrop-blur dark:border-gray-700 dark:bg-gray-900/95">
            <div class="flex justify-end">
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="save">Simpan pengaturan</x-filament::button>
            </div>
        </div>
    </form>
</x-filament-panels::page>
