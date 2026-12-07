<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Impor transaksi simpanan">
            <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">
                Unggah CSV untuk memeriksa data terlebih dahulu. Baris valid baru disimpan setelah dikonfirmasi.
                Pratinjau berlaku 30 menit dan hanya dapat dikonfirmasi sekali.
                Format kolom: NIP/NRP sebagai Teks (agar tidak berubah menjadi 9E+17), jenis huruf kecil (pokok / wajib / sukarela),
                jumlah angka polos tanpa titik atau Rp, tanggal YYYY-MM-DD. Simpan sebagai CSV.
                Format ini mengimpor setoran; kolom dan format template tetap.
            </p>
            <div class="mb-5">
                <x-filament::button tag="a" :href="route('admin.simpanan.template')" icon="heroicon-m-arrow-down-tray">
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
                    Baris valid: <strong>{{ $preview['counts']['valid'] }}</strong> ·
                    Baris salah: <strong>{{ $preview['counts']['errors'] }}</strong>
                </p>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead>
                            <tr class="text-left">
                                <th class="px-3 py-2">Baris</th>
                                <th class="px-3 py-2">Anggota / NIP</th>
                                <th class="px-3 py-2">Jenis</th>
                                <th class="px-3 py-2">Jumlah</th>
                                <th class="px-3 py-2">Tanggal</th>
                                <th class="px-3 py-2">Keterangan</th>
                                <th class="px-3 py-2">Status / alasan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($preview['rows'] as $row)
                                <tr>
                                    <td class="px-3 py-2">{{ $row['row'] }}</td>
                                    <td class="px-3 py-2">
                                        {{ $row['member_name'] ?? 'Tidak ditemukan' }}<br>
                                        <span class="text-gray-500">{{ $row['nip'] }}</span>
                                    </td>
                                    <td class="px-3 py-2">{{ $row['data']['jenis'] ?? '-' }}</td>
                                    <td class="px-3 py-2">{{ isset($row['data']['nominal']) ? 'Rp '.number_format((int) $row['data']['nominal'], 0, ',', '.') : (isset($row['data']['jumlah']) ? 'Rp '.number_format((int) $row['data']['jumlah'], 0, ',', '.') : '-') }}</td>
                                    <td class="px-3 py-2">{{ $row['data']['tanggal'] ?? '-' }}</td>
                                    <td class="px-3 py-2">{{ $row['data']['keterangan'] ?? '-' }}</td>
                                    <td class="px-3 py-2 {{ $row['kind'] === 'error' ? 'text-danger-600' : 'text-success-600' }}">
                                        {{ $row['kind'] === 'valid' ? 'Valid · Setor' : $row['reason'] }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-5 flex flex-wrap gap-3">
                    <x-filament::button color="success" wire:click="confirmImport" :disabled="$preview['counts']['valid'] === 0" wire:loading.attr="disabled" wire:target="confirmImport">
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
