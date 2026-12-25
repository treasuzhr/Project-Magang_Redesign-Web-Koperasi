<?php

namespace App\Filament\Resources\Pinjamans\Pages;

use App\Filament\Concerns\RefreshesAdminQueueTable;
use App\Filament\Resources\Pinjamans\PinjamanResource;
use App\Filament\Support\ExportActions;
use App\LoanAkadTemplate;
use App\LoanWorkflow;
use App\Models\Pinjaman;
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
                ? ['title' => 'Persetujuan', 'accent' => 'USIPA Khusus']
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
                ->modalDescription(fn (): string => 'Anggota mengunduh template ini saat mengajukan pinjaman USP Khusus. '.(app(LoanAkadTemplate::class)->activePath() === null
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
                    'status' => in_array($livewire->activeTab, Pinjaman::STATUSES, true) ? $livewire->activeTab : null,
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
        if (auth()->user()?->role === 'ketua_primkop') {
            $pendingApproval = fn (Builder $query): Builder => LoanWorkflow::waitingFor($query, 'ketua_primkop');

            return [
                'menunggu_ketua' => Tab::make('Menunggu persetujuan')
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->badge($pendingApproval(PinjamanResource::getEloquentQuery())->count())
                    ->badgeColor('warning')
                    ->modifyQueryUsing($pendingApproval),
                'semua' => Tab::make('Semua USIPA Khusus')->icon(Heroicon::OutlinedQueueList),
            ];
        }

        $counts = PinjamanResource::getEloquentQuery()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status')->all();
        $tabs = [];
        if (auth()->user()?->role === 'juru_bayar') {
            $pendingReview = fn (Builder $query): Builder => LoanWorkflow::waitingFor($query, 'juru_bayar');
            $tabs['perlu_diperiksa'] = Tab::make('Perlu diperiksa')
                ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                ->badge($pendingReview(PinjamanResource::getEloquentQuery())->count())
                ->badgeColor('warning')
                ->modifyQueryUsing($pendingReview);
        }

        if (auth()->user()?->role === 'kepala_unit') {
            $check = fn (Builder $query): Builder => LoanWorkflow::waitingFor($query, 'kepala_unit');
            $tabs['perlu_cek_berkas'] = Tab::make('Cek berkas')
                ->badge($check(PinjamanResource::getEloquentQuery())->count())->badgeColor('warning')->modifyQueryUsing($check);
        }

        $rejectionTab = Tab::make('Menunggu penolakan Kanit')
            ->badge($counts[Pinjaman::PENDING_REJECTION] ?? 0)->badgeColor('warning')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', Pinjaman::PENDING_REJECTION));

        return $tabs + ['diajukan' => Tab::make('Perlu diproses')->icon(Heroicon::OutlinedDocumentText)->badge($counts['diajukan'] ?? 0)->badgeColor('warning')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'diajukan')),
            Pinjaman::PENDING_REJECTION => $rejectionTab,
            'disetujui' => Tab::make('Siap dicairkan')->icon(Heroicon::OutlinedBanknotes)->badge($counts['disetujui'] ?? 0)->badgeColor('gray')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'disetujui')),
            'berjalan' => Tab::make('Berjalan')->icon(Heroicon::OutlinedArrowPath)->badge($counts['berjalan'] ?? 0)->badgeColor('gray')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'berjalan')),
            'lunas' => Tab::make('Lunas')->icon(Heroicon::OutlinedCheckCircle)->badge($counts['lunas'] ?? 0)->badgeColor('gray')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'lunas')),
            'ditolak' => Tab::make('Ditolak')->icon(Heroicon::OutlinedXCircle)->badge($counts['ditolak'] ?? 0)->badgeColor('gray')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'ditolak')),
            'semua' => Tab::make('Semua')->icon(Heroicon::OutlinedQueueList)->badge(array_sum($counts)),
        ];
    }
}
