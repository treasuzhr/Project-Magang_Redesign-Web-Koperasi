<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Impor SHU per Anggota">
            <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">
                Unggah Excel dengan satu sheet SHU koperasi atau gunakan templat CSV. Simpan NRP/NIP sebagai teks di Excel agar seluruh digit tetap utuh.
                Baris valid baru disimpan setelah dikonfirmasi.
                Tahun yang sudah Ditetapkan terkunci. Pratinjau berlaku 30 menit dan hanya dapat dikonfirmasi sekali.
            </p>
            <div class="mb-5 flex flex-wrap gap-3">
                <x-filament::button tag="a" :href="route('admin.shu.template', ['format' => 'xlsx'])" icon="heroicon-m-arrow-down-tray">
                    Unduh templat Excel
                </x-filament::button>
                <x-filament::button tag="a" :href="route('admin.shu.template')" icon="heroicon-m-arrow-down-tray">
                    Unduh templat CSV
                </x-filament::button>
            </div>
            <form wire:submit="preview" class="space-y-4">
                {{ $this->form }}
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="preview">
                    Pratinjau Impor
                </x-filament::button>
            </form>
        </x-filament::section>

        @if ($preview)
            <x-filament::section heading="Pratinjau file">
                <p class="mb-4 text-sm">
                    Baris baru: <strong>{{ $preview['counts']['new'] }}</strong> ·
                    Akan diperbarui: <strong>{{ $preview['counts']['updated'] }}</strong> ·
                    Baris salah: <strong>{{ $preview['counts']['errors'] }}</strong>
                </p>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead>
                            <tr class="text-left">
                                <th class="px-3 py-2">Baris</th>
                                <th class="px-3 py-2">Anggota / NIP</th>
                                <th class="px-3 py-2">Tahun</th>
                                <th class="px-3 py-2">Status</th>
                                <th class="px-3 py-2">Rincian nilai</th>
                                <th class="px-3 py-2">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($preview['rows'] as $row)
                                <tr>
                                    <td class="px-3 py-2">{{ $row['line'] }}</td>
                                    <td class="px-3 py-2">{{ $row['name'] ?? 'Tidak ditemukan' }}<br><span class="text-gray-500">{{ $row['nip'] }}</span></td>
                                    <td class="px-3 py-2">{{ $row['year'] }}</td>
                                    <td class="px-3 py-2">{{ ['new' => 'Baru', 'updated' => 'Perbarui', 'error' => 'Salah'][$row['kind']] }}</td>
                                    <td class="px-3 py-2">
                                        @if ($row['new'])
                                            <details>
                                                <summary class="cursor-pointer">Nilai baru{{ $row['old'] ? ' dan lama' : '' }}</summary>
                                                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                                    @if ($row['old'])
                                                        <div><strong>Nilai lama</strong><pre class="whitespace-pre-wrap text-xs">{{ json_encode($row['old'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>
                                                    @endif
                                                    <div><strong>Nilai baru</strong><pre class="whitespace-pre-wrap text-xs">{{ json_encode($row['new'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>
                                                </div>
                                            </details>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-danger-600">{{ $row['reason'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-5 flex flex-wrap gap-3">
                    <x-filament::button color="success" wire:click="confirmImport" :disabled="$preview['counts']['new'] + $preview['counts']['updated'] === 0" wire:loading.attr="disabled" wire:target="confirmImport">
                        Konfirmasi Impor
                    </x-filament::button>
                    <x-filament::button color="gray" wire:click="cancelImport" wire:loading.attr="disabled" wire:target="cancelImport">
                        Batal
                    </x-filament::button>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
