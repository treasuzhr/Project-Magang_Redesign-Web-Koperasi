<x-filament-panels::page>
    <x-filament::section heading="File daftar anggota">
        <p class="mb-4 text-sm">
            Isi satu baris per anggota. Kolom wajibnya NAMA, TGL_MSK, STATUS, NO_ANGG, dan username.
            Masukkan NO_ANGG dan username sebagai teks agar seluruh digit tetap utuh. File lama dengan sheet user terpisah juga bisa dipakai.
            Data akun yang sudah ada dilewati. Setelah akun baru dibuat, tetapkan kata sandi awal melalui Atur ulang kata sandi.
        </p>
        <x-filament::button tag="a" :href="route('admin.anggota.template')" color="gray" icon="heroicon-m-arrow-down-tray">
            Unduh template
        </x-filament::button>
        <form wire:submit="preview" class="mt-4 space-y-4">
            {{ $this->form }}
            <x-filament::button type="submit" wire:loading.attr="disabled">Pratinjau impor</x-filament::button>
        </form>
    </x-filament::section>

    @if ($rows !== null)
        <x-filament::section heading="Pratinjau file">
            <p class="mb-4 text-sm">Akan dibuat: {{ $valid }} · Dilewati: {{ count($rows) - $valid }}</p>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead><tr>
                        <th scope="col" class="p-2">Baris</th>
                        <th scope="col" class="p-2">Nama</th>
                        <th scope="col" class="p-2">Nomor anggota</th>
                        <th scope="col" class="p-2">Username</th>
                        <th scope="col" class="p-2">Tanggal masuk</th>
                        <th scope="col" class="p-2">Status</th>
                        <th scope="col" class="p-2">Hasil</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr class="border-t border-gray-200">
                                <td class="p-2">{{ $row['line'] }}</td>
                                <td class="p-2">{{ $row['data']['nama'] }}</td>
                                <td class="p-2">{{ $row['data']['nomor_anggota'] }}</td>
                                <td class="p-2">{{ $row['data']['nip'] }}</td>
                                <td class="p-2">{{ $row['data']['tanggal_masuk'] }}</td>
                                <td class="p-2">{{ $row['data']['status'] }}</td>
                                <td class="p-2">{{ $row['reason'] ?? 'Siap dibuat' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4 flex flex-wrap gap-3">
                <x-filament::button wire:click="confirmImport" :disabled="$valid === 0" wire:loading.attr="disabled">Konfirmasi impor</x-filament::button>
                <x-filament::button wire:click="cancelImport" color="gray" wire:loading.attr="disabled">Batal</x-filament::button>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
