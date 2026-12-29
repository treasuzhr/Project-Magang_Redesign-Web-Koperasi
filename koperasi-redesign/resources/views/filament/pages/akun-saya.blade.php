<x-filament-panels::page>
    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
        <x-filament::section heading="Profil">
            <dl class="space-y-4 text-sm">
                <div>
                    <dt class="text-gray-600">Nama akun</dt>
                    <dd class="mt-1 font-semibold break-words">{{ $accountName }}</dd>
                </div>
                @if ($accountUsername !== null)
                    <div>
                        <dt class="text-gray-600">Username</dt>
                        <dd class="mt-1 font-semibold break-words">{{ $accountUsername }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="text-gray-600">Peran</dt>
                    <dd class="mt-1 font-semibold">{{ $accountRole }}</dd>
                </div>
                @if ($accountUnit !== null)
                    <div>
                        <dt class="text-gray-600">Unit</dt>
                        <dd class="mt-1 font-semibold">{{ $accountUnit }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="text-gray-600">Status akun</dt>
                    <dd class="mt-1">
                        <x-filament::badge :color="$accountStatus === 'Aktif' ? 'success' : 'gray'">{{ $accountStatus }}</x-filament::badge>
                    </dd>
                </div>
            </dl>
        </x-filament::section>

        <x-filament::section heading="Keamanan">
            <form wire:submit="save" class="space-y-6">
                {{ $this->form }}
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="save">Ganti kata sandi</x-filament::button>
            </form>
        </x-filament::section>
    </div>
</x-filament-panels::page>
