<x-filament-panels::page>
    @php
        $rupiah = fn (int $amount): string => 'Rp '.number_format($amount, 0, ',', '.');
        $loanStatuses = [
            'diajukan' => 'Dalam pengajuan',
            \App\Models\Pinjaman::PENDING_REJECTION => 'Menunggu penolakan Kanit',
            'disetujui' => 'Siap dicairkan',
            'berjalan' => 'Berjalan',
            'lunas' => 'Lunas',
            'ditolak' => 'Ditolak',
        ];
    @endphp

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-filament::section heading="Saldo simpanan">
            <dl class="divide-y divide-gray-200">
                @foreach (\App\Models\SimpananTransaksi::jenisOptions() as $type => $label)
                    <div class="flex items-center justify-between gap-4 py-3">
                        <dt>{{ $label }}</dt>
                        <dd class="font-semibold tabular-nums">{{ $rupiah((int) ($savings[$type] ?? 0)) }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>

        <x-filament::section heading="Pengajuan tarik simpanan">
            <dl class="divide-y divide-gray-200">
                @foreach (\App\Models\PengajuanTarikSimpanan::STATUSES as $status)
                    @php($row = $withdrawals->get($status))
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3">
                        <dt>{{ ucfirst($status) }}</dt>
                        <dd class="text-right">
                            <span class="font-semibold tabular-nums">{{ $row?->jumlah ?? 0 }} pengajuan</span>
                            <span class="block text-sm text-gray-600">{{ $rupiah((int) ($row?->nominal_pengajuan ?? 0)) }} diajukan</span>
                        </dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>
    </div>

    <x-filament::section heading="Pinjaman lintas unit">
        @if ($loanUnits->isEmpty())
            <p class="text-gray-600">Belum ada unit pinjaman.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm" aria-label="Jumlah pinjaman menurut unit dan status">
                    <thead>
                        <tr class="border-b border-gray-200 text-left">
                            <th scope="col" class="px-3 py-3">Unit</th>
                            @foreach ($loanStatuses as $label)
                                <th scope="col" class="px-3 py-3 text-right">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach ($loanUnits as $unit)
                            <tr>
                                <th scope="row" class="px-3 py-3 text-left font-medium">{{ $unit->nama }}</th>
                                @foreach ($loanStatuses as $status => $label)
                                    <td class="px-3 py-3 text-right tabular-nums">{{ $loanCounts->get($unit->id)?->get($status, 0) ?? 0 }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-filament::section heading="SHU per periode">
            <ul class="divide-y divide-gray-200">
                @forelse ($shuPeriods as $period)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="flex items-center gap-3">
                            <span class="font-semibold">{{ $period->tahun }}</span>
                            <x-filament::badge :color="$period->status === 'ditetapkan' ? 'success' : 'gray'">
                                {{ $period->status === 'ditetapkan' ? 'Ditetapkan' : 'Draf' }}
                            </x-filament::badge>
                        </div>
                        <span class="tabular-nums">{{ $period->shu_bersih === null ? '?' : $rupiah($period->shu_bersih) }}</span>
                    </li>
                @empty
                    <li class="py-3 text-gray-600">Data SHU belum tersedia.</li>
                @endforelse
            </ul>
        </x-filament::section>

        <x-filament::section heading="Keanggotaan">
            <dl class="divide-y divide-gray-200">
                <div class="flex items-center justify-between gap-4 py-3 font-semibold">
                    <dt>Total anggota</dt>
                    <dd class="tabular-nums">{{ $members->sum() }}</dd>
                </div>
                @foreach (\App\Models\Anggota::STATUSES as $status)
                    <div class="flex items-center justify-between gap-4 py-3">
                        <dt>{{ ucfirst($status) }}</dt>
                        <dd class="tabular-nums">{{ $members[$status] ?? 0 }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>
    </div>

    <x-filament::section heading="Struktur pengurus">
        <ul class="divide-y divide-gray-200">
            @forelse ($officers as $officer)
                <li class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-3">
                    <div>
                        <p class="font-semibold">{{ $officer->nama }}</p>
                        <p>{{ $officer->jabatan }}</p>
                        @if ($officer->atasan)
                            <p class="text-sm text-gray-600">Melapor kepada {{ $officer->atasan->nama }}</p>
                        @endif
                    </div>
                    <span class="text-sm text-gray-600">{{ $officer->periode }}</span>
                </li>
            @empty
                <li class="py-3 text-gray-600">Data pengurus belum tersedia.</li>
            @endforelse
        </ul>
    </x-filament::section>
</x-filament-panels::page>
