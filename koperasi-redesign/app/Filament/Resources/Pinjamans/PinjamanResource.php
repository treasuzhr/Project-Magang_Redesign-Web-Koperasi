<?php

namespace App\Filament\Resources\Pinjamans;

use App\AdminLoans;
use App\Filament\Resources\AdminResource;
use App\Filament\Resources\Pinjamans\Pages\ListPinjamans;
use App\Filament\Resources\Pinjamans\Pages\ViewPinjaman;
use App\Filament\Resources\Pinjamans\RelationManagers\AngsuransRelationManager;
use App\Filament\Support\DateRangeFilter;
use App\LoanWorkflow;
use App\MemberOverview;
use App\Models\Pinjaman;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class PinjamanResource extends AdminResource
{
    protected static ?string $model = Pinjaman::class;

    protected static ?string $slug = 'pinjaman';

    protected static ?string $modelLabel = 'Pinjaman';

    protected static ?string $pluralModelLabel = 'Pinjaman';

    protected static ?string $recordTitleAttribute = 'kode';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    public static function getNavigationBadge(): ?string
    {
        $role = auth()->user()?->role ?? '';
        $queue = static::getEloquentQuery();
        $count = LoanWorkflow::waitingFor(clone $queue, $role)->count();
        if ($role === 'kepala_unit') {
            $count += $queue->whereIn('status', [Pinjaman::PENDING_REJECTION, 'disetujui'])->count();
        }

        return (string) $count;
    }

    public static function canViewAny(): bool
    {
        return LoanWorkflow::canAccess(auth()->user());
    }

    public static function canView(Model $record): bool
    {
        return LoanWorkflow::canView($record, auth()->user());
    }

    public static function workflowActions(): array
    {
        return [
            Action::make('checkDocuments')->label('Berkas lengkap')->requiresConfirmation()
                ->visible(fn (Pinjaman $record): bool => LoanWorkflow::canAct($record, auth()->user(), 'kepala_unit'))
                ->action(fn (Pinjaman $record): Pinjaman => app(AdminLoans::class)->checkDocuments($record))
                ->successNotificationTitle('Pemeriksaan berkas dicatat.'),
            Action::make('verify')->label('Gaji atau tunkin cukup')->requiresConfirmation()
                ->visible(fn (Pinjaman $record): bool => LoanWorkflow::canAct($record, auth()->user(), 'juru_bayar'))
                ->action(fn (Pinjaman $record): Pinjaman => app(AdminLoans::class)->verify($record))
                ->successNotificationTitle('Pemeriksaan gaji atau tunkin dicatat.'),
            Action::make('approve')->label('Setujui')->requiresConfirmation()
                ->visible(fn (Pinjaman $record): bool => LoanWorkflow::canAct($record, auth()->user(), 'ketua_primkop'))
                ->action(fn (Pinjaman $record): Pinjaman => app(AdminLoans::class)->approve($record))
                ->successNotificationTitle('Pengajuan disetujui.'),
            Action::make('reject')->label(fn (): string => auth()->user()?->role === 'kepala_unit' ? 'Tolak pengajuan' : 'Teruskan penolakan ke Kanit')
                ->color('danger')->visible(fn (Pinjaman $record): bool => LoanWorkflow::canReject($record, auth()->user()))
                ->schema([Textarea::make('catatan_admin')
                    ->label(fn (): string => auth()->user()?->role === 'kepala_unit' ? 'Alasan final untuk anggota' : 'Catatan internal untuk Kanit')
                    ->required()->maxLength(fn (): int => auth()->user()?->role === 'kepala_unit' ? 10000 : 1000)])
                ->action(fn (Pinjaman $record, array $data): Pinjaman => app(AdminLoans::class)->reject($record, $data['catatan_admin']))
                ->successNotificationTitle(fn (): string => auth()->user()?->role === 'kepala_unit' ? 'Pengajuan ditolak.' : 'Penolakan diteruskan ke Kanit.'),
            Action::make('disburse')->label('Catat pencairan')->requiresConfirmation()
                ->visible(fn (Pinjaman $record): bool => $record->status === 'disetujui' && LoanWorkflow::canRecordDisbursement($record, auth()->user()))
                ->schema([
                    DatePicker::make('tanggal_pencairan')->label('Tanggal pencairan')->required()
                        ->default(fn (): string => Carbon::today('Asia/Jakarta')->toDateString())
                        ->minDate(fn (Pinjaman $record): ?string => $record->tanggal_disetujui?->toDateString())
                        ->maxDate(fn (): string => Carbon::today('Asia/Jakarta')->toDateString())
                        ->helperText('Gunakan tanggal dana benar-benar disalurkan.'),
                ])
                ->successNotificationTitle('Pencairan dicatat dan jadwal angsuran dibuat.')
                ->action(function (Pinjaman $record, Action $action, array $data): void {
                    try {
                        app(AdminLoans::class)->disburse($record, $data['tanggal_pencairan']);

                        return;
                    } catch (ValidationException $exception) {
                        $message = collect($exception->errors())->flatten()->join(' ');
                    } catch (QueryException $exception) {
                        report($exception);
                        $message = 'Data pencairan gagal disimpan. Silakan coba lagi.';
                    }

                    $action->failureNotification(Notification::make()
                        ->title('Pencairan belum dapat dicatat')
                        ->body($message)
                        ->danger());
                    $action->failure();
                }),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('kode')->label('Kode')->searchable()->toggleable(),
            TextColumn::make('anggota.nama')->label('Anggota')->searchable()->toggleable(),
            TextColumn::make('anggota.user.nip')->label('NIP/NRP')->toggleable(isToggledHiddenByDefault: true)->searchable(),
            TextColumn::make('jenis.nama')->label('Jenis')->toggleable(),
            TextColumn::make('jumlah')->label('Jumlah')->alignEnd()->toggleable()->formatStateUsing(fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.')),
            TextColumn::make('tenor_bulan')->label('Tenor (bulan)')->toggleable(),
            TextColumn::make('metode_bayar')->label('Metode bayar')->toggleable(isToggledHiddenByDefault: true)->formatStateUsing(fn (string $state): string => $state === 'potong_gaji' ? 'Potong Gaji' : 'Tunjangan Kinerja'),
            TextColumn::make('status')->badge()->toggleable()->color(fn (string $state): string => match ($state) {
                'diajukan', Pinjaman::PENDING_REJECTION => 'warning', 'disetujui' => 'info', 'berjalan' => 'success', 'ditolak' => 'danger', default => 'gray'
            })->formatStateUsing(fn (Pinjaman $record): string => LoanWorkflow::label($record)),
            TextColumn::make('tanggal_pengajuan')->label('Tanggal pengajuan')->formatStateUsing(fn (mixed $state): string => Carbon::parse($state)->locale('id')->translatedFormat('d M Y'))->sortable()->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            DateRangeFilter::make('tanggal_pengajuan', 'Tanggal pengajuan'),
            SelectFilter::make('pinjaman_jenis_id')->label('Jenis')->relationship('jenis', 'nama'),
        ])->recordActions([ViewAction::make()->label('Detail'), ...static::workflowActions()])
            ->recordActionsColumnLabel('Aksi')->recordActionsAlignment('end')->defaultPaginationPageOption(25)
            ->emptyStateHeading(fn ($livewire): string => $livewire->activeTab === 'diajukan' ? 'Belum ada pengajuan yang perlu diproses' : 'Tidak ada data pada antrean ini')
            ->emptyStateDescription('Coba pilih antrean lain atau ubah filter tanggal dan jenis.')
            ->defaultSort('id', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        $summary = [
            TextEntry::make('kode')->label('Kode'),
            TextEntry::make('anggota.nama')->label('Anggota'),
            TextEntry::make('anggota.user.nip')->label('NIP/NRP'),
            TextEntry::make('jenis.nama')->label('Jenis pinjaman'),
            TextEntry::make('jumlah')->label('Jumlah pinjaman')->formatStateUsing(fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.')),
            TextEntry::make('tenor_bulan')->label('Tenor')->formatStateUsing(fn (int $state): string => $state.' bulan'),
            TextEntry::make('bunga_persen_per_bulan')->label('Bunga per bulan')->formatStateUsing(fn (string $state): string => (float) $state.'%'),
            TextEntry::make('metode_bayar')->label('Metode bayar')->formatStateUsing(fn (string $state): string => $state === 'potong_gaji' ? 'Potong Gaji' : 'Tunjangan Kinerja'),
            TextEntry::make('status')->badge()->color(fn (string $state): string => match ($state) {
                'diajukan', Pinjaman::PENDING_REJECTION => 'warning', 'disetujui' => 'info', 'berjalan' => 'success', 'ditolak' => 'danger', default => 'gray'
            })->formatStateUsing(fn (Pinjaman $record): string => LoanWorkflow::label($record)),
            TextEntry::make('tanggal_pengajuan')->label('Tanggal pengajuan')->formatStateUsing(fn (mixed $state): string => Carbon::parse($state)->locale('id')->translatedFormat('d M Y')),
            TextEntry::make('tanggal_disetujui')->label('Tanggal disetujui')->formatStateUsing(fn (mixed $state): string => Carbon::parse($state)->locale('id')->translatedFormat('d M Y'))->placeholder('-'),
            TextEntry::make('tanggal_pencairan')->label('Dicairkan pada')->date('d M Y')->visible(fn (Pinjaman $record): bool => $record->tanggal_pencairan !== null),
            TextEntry::make('catatan_admin')->label('Catatan admin')->placeholder('-'),
            TextEntry::make('rejected_by')->label('Asal penolakan')->visible(fn (Pinjaman $record): bool => filled($record->rejected_by)),
            TextEntry::make('rejection_note')->label('Catatan internal penolakan')->visible(fn (Pinjaman $record): bool => filled($record->rejection_note)),
            TextEntry::make('rejection_reason')->label('Alasan final')->visible(fn (Pinjaman $record): bool => filled($record->rejection_reason)),
        ];

        return $schema->components([
            Section::make('Ringkasan pinjaman')
                ->extraAttributes(['class' => 'primkop-loan-summary'])
                ->schema(array_map(fn (TextEntry $entry): TextEntry => $entry->inlineLabel(), $summary))
                ->columnSpanFull(),
            Section::make('Dokumen akad')
                ->visible(fn (Pinjaman $record): bool => $record->jenis->butuh_dokumen_akad || filled($record->dokumen_akad_path))
                ->schema([
                    TextEntry::make('akad')->hiddenLabel()
                        ->state(fn (Pinjaman $record): string => app(MemberOverview::class)->privateDocumentPath($record->dokumen_akad_path) ? 'Unduh dokumen akad' : 'Dokumen akad belum tersedia.')
                        ->url(fn (Pinjaman $record): ?string => app(MemberOverview::class)->privateDocumentPath($record->dokumen_akad_path) ? route('admin.pinjaman.akad', $record) : null),
                    TextEntry::make('asuransi')->hiddenLabel()->state('Unduh form asuransi')
                        ->visible(fn (Pinjaman $record): bool => app(MemberOverview::class)->privateDocumentPath($record->dokumen_asuransi_path) !== null)
                        ->url(fn (Pinjaman $record): string => route('admin.pinjaman.akad', ['pinjaman' => $record, 'document' => 'insurance_document'])),
                    TextEntry::make('selfie')->hiddenLabel()->state('Unduh foto selfie ahli waris')
                        ->visible(fn (Pinjaman $record): bool => app(MemberOverview::class)->privateDocumentPath($record->foto_ahli_waris_path) !== null)
                        ->url(fn (Pinjaman $record): string => route('admin.pinjaman.akad', ['pinjaman' => $record, 'document' => 'heir_selfie'])),
                ])
                ->columnSpanFull(),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return LoanWorkflow::visibleTo(parent::getEloquentQuery()->with(['anggota.user', 'jenis']), auth()->user());
    }

    public static function getRelations(): array
    {
        return [AngsuransRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListPinjamans::route('/'), 'view' => ViewPinjaman::route('/{record}')];
    }
}
