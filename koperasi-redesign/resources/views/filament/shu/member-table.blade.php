<x-filament::section heading="SHU per Anggota" description="Data hasil impor menjadi sumber utama SHU anggota. Hasil hanya terlihat oleh anggota setelah tahun terkait ditetapkan.">
    <div class="mb-5 grid gap-4 sm:grid-cols-2">
        <label class="text-sm font-medium">
            Tahun
            <select wire:model.live="filterYear" class="mt-1 block h-9 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm focus-visible:outline-2 focus-visible:outline-primary-600 dark:border-white/10 dark:bg-gray-900">
                <option value="">Semua tahun</option>
                @foreach ($years as $year)
                    <option value="{{ $year }}">{{ $year }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-medium">
            Anggota
            <select wire:model.live="filterMember" class="mt-1 block h-9 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm focus-visible:outline-2 focus-visible:outline-primary-600 dark:border-white/10 dark:bg-gray-900">
                <option value="">Semua anggota</option>
                @foreach ($members as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </label>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] divide-y divide-gray-200 text-sm dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr class="text-left">
                    <th class="px-3 py-2">Nama</th>
                    <th class="px-3 py-2">NIP</th>
                    <th class="px-3 py-2">Tahun</th>
                    <th class="px-3 py-2 text-right">Total SHU</th>
                    <th class="px-3 py-2">Sumber</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                @forelse ($rows as $row)
                    @php($detailId = 'shu-detail-'.$row['detail_key'])
                    <tr wire:key="{{ $detailId }}">
                        <td class="px-3 py-2">{{ $row['name'] }}</td>
                        <td class="px-3 py-2">{{ $row['nip'] }}</td>
                        <td class="px-3 py-2">{{ $row['year'] }}</td>
                        <td class="px-3 py-2 text-right">Rp {{ number_format($row['total'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2">{{ $row['source'] }}</td>
                        <td class="px-3 py-2">{{ $row['status'] === 'ditetapkan' ? 'Ditetapkan' : 'Draf' }}</td>
                        <td class="px-3 py-2">
                            <x-filament::modal :id="$detailId" :heading="'Detail SHU '.$row['year']" :description="$row['name']" width="xl" teleport="body">
                                <x-slot name="trigger">
                                    <x-filament::link tag="button" type="button" color="gray" size="sm" :icon="\Filament\Support\Icons\Heroicon::Eye" aria-haspopup="dialog" :aria-controls="$detailId">
                                        Detail
                                    </x-filament::link>
                                </x-slot>
                                <div class="overflow-x-auto">
                                    <table class="w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                                        <thead>
                                            <tr class="text-left">
                                                <th scope="col" class="px-2 py-2">Komponen</th>
                                                <th scope="col" class="px-2 py-2 text-right">Jumlah</th>
                                                <th scope="col" class="px-2 py-2 text-right">Jml. SHU</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($row['details'] as $detail)
                                                <tr>
                                                    <td class="px-2 py-2">{{ $detail['label'] }}</td>
                                                    <td class="whitespace-nowrap px-2 py-2 text-right">{{ $detail['amount'] === null ? '-' : 'Rp '.number_format($detail['amount'], 0, ',', '.') }}</td>
                                                    <td class="whitespace-nowrap px-2 py-2 text-right">{{ $detail['shu'] === '-' ? '-' : 'Rp '.number_format($detail['shu'], 0, ',', '.') }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </x-filament::modal>
                        </td>
                    </tr>
                @empty
                    <tr><td class="px-3 py-6 text-center text-gray-500" colspan="7">Belum ada data SHU per anggota. Impor data SHU atau ubah filter tahun dan anggota.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-gray-600 dark:text-gray-300" role="status" aria-live="polite">
            Menampilkan {{ $rows->firstItem() ?? 0 }}-{{ $rows->lastItem() ?? 0 }} dari {{ $rows->total() }} data
        </p>
        @if ($rows->hasPages())
            @php($window = \Illuminate\Pagination\UrlWindow::make($rows))
            @php($pageElements = array_filter([$window['first'], is_array($window['slider']) ? '...' : null, $window['slider'], is_array($window['last']) ? '...' : null, $window['last']]))
            <nav class="flex flex-wrap items-center justify-center gap-1" aria-label="Navigasi halaman SHU">
                <button
                    type="button"
                    wire:click="previousPage('shu_page')"
                    @disabled($rows->onFirstPage())
                    class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-gray-200 px-3 py-1.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#4C7A10] disabled:cursor-not-allowed disabled:opacity-50 dark:border-white/10 dark:text-gray-200 dark:hover:bg-white/5"
                >
                    <x-filament::icon icon="heroicon-m-chevron-left" class="h-4 w-4 shrink-0" />
                    <span>Sebelumnya</span>
                </button>
                <ol class="flex flex-wrap items-center gap-1" aria-label="Nomor halaman">
                    @foreach ($pageElements as $element)
                        @if (is_string($element))
                            <li>
                                <span class="inline-flex h-9 min-w-9 items-center justify-center px-2 text-sm text-gray-500" aria-hidden="true">{{ $element }}</span>
                            </li>
                        @else
                            @foreach ($element as $page => $url)
                                <li>
                                    <button
                                        type="button"
                                        wire:click="gotoPage({{ $page }}, 'shu_page')"
                                        @if ($page === $rows->currentPage()) aria-current="page" @endif
                                        aria-label="Halaman {{ $page }}"
                                        class="{{ $page === $rows->currentPage() ? 'bg-[#4C7A10] text-white' : 'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-white/10' }} inline-flex h-9 min-w-9 items-center justify-center rounded-lg px-2 text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#4C7A10]"
                                    >
                                        {{ $page }}
                                    </button>
                                </li>
                            @endforeach
                        @endif
                    @endforeach
                </ol>
                <button
                    type="button"
                    wire:click="nextPage('shu_page')"
                    @disabled(! $rows->hasMorePages())
                    class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-gray-200 px-3 py-1.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#4C7A10] disabled:cursor-not-allowed disabled:opacity-50 dark:border-white/10 dark:text-gray-200 dark:hover:bg-white/5"
                >
                    <span>Berikutnya</span>
                    <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4 shrink-0" />
                </button>
            </nav>
        @endif
    </div>
</x-filament::section>
