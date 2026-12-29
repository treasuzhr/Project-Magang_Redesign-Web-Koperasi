<?php

namespace App\Filament\Resources\Pinjamans\Pages;

use App\Filament\Concerns\RefreshesAdminQueueTable;
use App\Filament\Resources\Pinjamans\PinjamanResource;
use App\Filament\Support\ExportActions;
use App\LoanAkadTemplate;
use App\LoanWorkflow;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class ListPinjamans extends ListRecords
{
    use RefreshesAdminQueueTable;

    protected static string $resource = PinjamanResource::class;

    public function getHeader(): ?View
    {
        return auth()->user()?->isLoanOfficer()
            ? view('filament.admin.payroll-page-header', auth()->user()->role === 'ketua_primkop'
                ? ['title' => 'Persetujuan', 'accent' => PinjamanJenis::UNIT_LABELS[PinjamanJenis::USP_KHUSUS]]
                : ['title' => 'Daftar', 'accent' => 'pinjaman'])
            : parent::getHeader();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('akadTemplate')
                ->label('Kelola template akad')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('gray')
                ->visible(fn (): bool => auth()->user()?->role === 'admin')
                ->modalHeading('Template akad murabahah')
                ->modalDescription(fn (): string => 'Anggota mengunduh template ini saat mengajukan pinjaman '.PinjamanJenis::UNIT_LABELS[PinjamanJenis::USP_KHUSUS].'. '.(app(LoanAkadTemplate::class)->activePath() === null
                    ? 'Belum ada template.'
                    : 'Template tersedia. Simpan file baru untuk menggantinya.'))
                ->modalSubmitActionLabel('Simpan template')
                ->schema([
                    FileUpload::make('template')
                        ->label('File template akad')
                        ->required()
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'])
                        ->maxSize(LoanAkadTemplate::MAX_SIZE_KB)
                        ->storeFiles(false)
                        ->previewable(false)
                        ->helperText('Format Word (.docx), maksimal 2 MB.'),
                ])
                ->action(function (array $data): void {
                    $statePath = $this->getMountedActionSchema()->getStatePath();
                    app(LoanAkadTemplate::class)->save($data['template'] ?? null, $statePath.'.template');

                    Notification::make()->title('Template akad berhasil disimpan')->success()->send();
                }),
            ExportActions::make('admin.export.pinjaman', function (self $livewire): array {
                $range = $livewire->getTableFilterState('tanggal_pengajuan') ?? [];

                return [
                    'status' => in_array($livewire->activeTab, ['berjalan', 'lunas', 'ditolak'], true) ? $livewire->activeTab : null,
                    'dalam_proses' => $livewire->activeTab === 'diajukan' ? 1 : null,
                    'tahap' => $livewire->getTableFilterState('status')['value'] ?? null,
                    'jenis' => $livewire->getTableFilterState('pinjaman_jenis_id')['value'] ?? null,
                    'dari' => $range['dari'] ?? null,
                    'sampai' => $range['sampai'] ?? null,
                    'search' => $livewire->getTableSearch(),
                ];
            })->visible(fn (): bool => auth()->user()?->role === 'admin'),
        ];
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    public function getTabs(): array
    {
        $role = auth()->user()?->role;
        $counts = PinjamanResource::getEloquentQuery()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status')->all();
        $tab = fn (string $status, Heroicon $icon): Tab => Tab::make(LoanWorkflow::PANEL_LABELS[$status])
            ->icon($icon)->badge($counts[$status] ?? 0)->badgeColor(LoanWorkflow::panelColor($status))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status));
        $history = [
            'diajukan' => Tab::make('Dalam proses')->icon(Heroicon::OutlinedDocumentText)
                ->badge(array_sum(array_intersect_key($counts, array_flip(LoanWorkflow::IN_PROCESS_STATUSES))))
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', LoanWorkflow::IN_PROCESS_STATUSES)),
            'berjalan' => $tab('berjalan', Heroicon::OutlinedArrowPath),
            'lunas' => $tab('lunas', Heroicon::OutlinedCheckCircle),
            'ditolak' => $tab('ditolak', Heroicon::OutlinedXCircle),
            'semua' => Tab::make('Semua')->icon(Heroicon::OutlinedQueueList)->badge(array_sum($counts)),
        ];

        $queueTab = match ($role) {
            'kepala_unit' => 'perlu_cek_berkas',
            'juru_bayar' => 'perlu_diperiksa',
            'ketua_primkop' => 'menunggu_ketua',
            default => null,
        };
        if ($queueTab === null) {
            return $history;
        }

        $waiting = fn (Builder $query): Builder => $query->where(function (Builder $queue) use ($role): void {
            $queue->where(fn (Builder $stage): Builder => LoanWorkflow::waitingFor($stage, $role));
            if ($role === 'kepala_unit') {
                $queue->orWhereIn('status', [Pinjaman::PENDING_REJECTION, 'disetujui']);
            }
        });

        return [
            $queueTab => Tab::make('Perlu tindakan saya')
                ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                ->badge($waiting(PinjamanResource::getEloquentQuery())->count())->badgeColor('warning')
                ->modifyQueryUsing($waiting),
        ] + $history;
    }
}
