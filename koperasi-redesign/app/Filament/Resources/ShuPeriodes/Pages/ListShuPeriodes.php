<?php

namespace App\Filament\Resources\ShuPeriodes\Pages;

use App\Filament\Resources\ShuPeriodes\ShuPeriodeResource;
use App\Models\Anggota;
use App\Models\ShuPeriode;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\View\PanelsRenderHook;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;

class ListShuPeriodes extends ListRecords
{
    protected static string $resource = ShuPeriodeResource::class;

    #[Url(as: 'shu_tahun', except: '')]
    public string $filterYear = '';

    #[Url(as: 'shu_anggota', except: '')]
    public string $filterMember = '';

    public function updatedFilterYear(): void
    {
        $this->resetPage('shu_page');
    }

    public function updatedFilterMember(): void
    {
        $this->resetPage('shu_page');
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.shu.member-table')->viewData(fn (): array => $this->memberTableData()),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            Section::make('Tahun SHU dan Penetapan')
                ->description('Impor memperbarui pasangan anggota dan tahun yang tercantum di file. Tetapkan tahun setelah data diperiksa agar dapat dilihat anggota.')
                ->schema([EmbeddedTable::make()]),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('template')
                ->label('Unduh Template')
                ->color('gray')
                ->url(fn (): string => route('admin.shu.template')),
            Action::make('import')->label('Impor SHU per Anggota')->color('gray')->url(ShuPeriodeResource::getUrl('import')),
            Action::make('export')->label('Ekspor')->color('gray')->url(fn (self $livewire): string => route('admin.export.shu', array_filter([
                'shu_tahun' => $livewire->filterYear ?: null,
                'shu_anggota' => $livewire->filterMember ?: null,
            ]))),
        ];
    }

    private function memberTableData(): array
    {
        $periods = ShuPeriode::query()
            ->when($this->filterYear !== '', fn ($query) => $query->where('tahun', $this->filterYear))
            ->when($this->filterMember !== '', fn ($query) => $query->whereHas('shuAnggotas', fn ($allocations) => $allocations->where('anggota_id', $this->filterMember)))
            ->with(['shuAnggotas.anggota.user'])
            ->orderByDesc('tahun')->get();
        $rows = [];

        foreach ($periods as $period) {
            $report = $period->parameter['report'] ?? [];
            foreach ($period->shuAnggotas->groupBy('anggota_id') as $memberId => $allocations) {
                if ($this->filterMember !== '' && (string) $memberId !== $this->filterMember) {
                    continue;
                }

                $member = $allocations->first()->anggota;
                if ($member === null) {
                    continue;
                }
                $importedValues = $report['import_rows'][$memberId] ?? null;
                $rows[] = [
                    'detail_key' => $period->id.'-'.$memberId,
                    'name' => $member->nama,
                    'nip' => $member->user->nip,
                    'year' => $period->tahun,
                    'total' => (int) $allocations->sum('shu'),
                    'status' => $period->status,
                    'source' => $importedValues !== null ? 'Impor' : 'Data tercatat',
                    'details' => $this->details($member, $period, $allocations, $importedValues, $report),
                ];
            }
        }

        usort($rows, fn (array $a, array $b): int => $b['year'] <=> $a['year'] ?: strcasecmp($a['name'], $b['name']));
        $lastPage = max(1, (int) ceil(count($rows) / 25));
        $page = min(max(1, (int) $this->getPage('shu_page')), $lastPage);
        $paginator = new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * 25, 25),
            count($rows),
            25,
            $page,
            ['path' => request()->url(), 'pageName' => 'shu_page'],
        );
        $years = ShuPeriode::query()->orderByDesc('tahun')->pluck('tahun', 'tahun');
        $members = Anggota::query()
            ->whereHas('shuAnggotas', fn ($query) => $query->when($this->filterYear !== '', fn ($allocations) => $allocations->whereHas('periode', fn ($period) => $period->where('tahun', $this->filterYear))))
            ->orderBy('nama')->pluck('nama', 'id');

        return ['rows' => $paginator, 'years' => $years, 'members' => $members];
    }

    private function details(Anggota $member, ShuPeriode $period, $allocations, ?array $imported, array $report): array
    {
        if ($imported !== null) {
            return [
                ['label' => 'Simpanan Pokok', 'amount' => $imported['simpanan_pokok'], 'shu' => '-'],
                ['label' => 'Simpanan Wajib', 'amount' => $imported['simpanan_wajib'], 'shu' => $imported['shu_simpanan_wajib']],
                ['label' => 'Simpanan Sukarela', 'amount' => $imported['simpanan_sukarela'], 'shu' => $imported['shu_simpanan_sukarela']],
                ['label' => 'Jumlah Belanja', 'amount' => $imported['jumlah_belanja'], 'shu' => $imported['shu_belanja']],
                ['label' => 'Jasa Sipa Angg', 'amount' => $imported['jasa_sipa_angg'], 'shu' => $imported['shu_jasa_sipa_angg']],
                ['label' => 'Jasa Sipa Sus', 'amount' => $imported['jasa_sipa_sus'], 'shu' => $imported['shu_jasa_sipa_sus']],
                ['label' => 'Jasa Umum', 'amount' => null, 'shu' => $imported['shu_jasa_umum']],
            ];
        }

        $byCode = $allocations->keyBy('kode_komponen');
        $balances = $report['savings_breakdown'][$member->id] ?? [];
        foreach (['pokok', 'wajib'] as $type) {
            if (! array_key_exists($type, $balances)) {
                $balances[$type] = (int) $member->simpananTransaksis()->where('jenis', $type)->where('tanggal', '<=', $period->tahun.'-12-31')
                    ->selectRaw("COALESCE(SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END), 0) AS saldo")->value('saldo');
            }
        }
        $row = fn (string $code, string $label, bool $hasAmount = true): array => [
            'label' => $label,
            'amount' => $hasAmount ? (int) ($byCode->get($code)?->jumlah_dasar ?? 0) : null,
            'shu' => (int) ($byCode->get($code)?->shu ?? 0),
        ];

        return [
            ['label' => 'Simpanan Pokok', 'amount' => (int) $balances['pokok'], 'shu' => '-'],
            ['label' => 'Simpanan Wajib', 'amount' => (int) $balances['wajib'], 'shu' => (int) ($byCode->get('simpanan_pokok_wajib')?->shu ?? 0)],
            $row('simpanan_sukarela', 'Simpanan Sukarela'),
            $row('belanja', 'Jumlah Belanja'),
            $row('jasa_usipa_anggota', 'Jasa Sipa Angg'),
            $row('jasa_usipa_khusus', 'Jasa Sipa Sus'),
            $row('jasa_umum', 'Jasa Umum', false),
        ];
    }
}
