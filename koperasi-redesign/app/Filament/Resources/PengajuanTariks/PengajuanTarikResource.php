<?php

namespace App\Filament\Resources\PengajuanTariks;

use App\AdminSavingsWithdrawal;
use App\Filament\Resources\AdminResource;
use App\Filament\Resources\PengajuanTariks\Pages\ListPengajuanTariks;
use App\Filament\Resources\PengajuanTariks\Pages\ViewPengajuanTarik;
use App\Models\PengajuanTarikSimpanan;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class PengajuanTarikResource extends AdminResource
{
    protected static ?string $model = PengajuanTarikSimpanan::class;

    protected static ?string $slug = 'pengajuan-tarik';

    protected static ?string $modelLabel = 'Pengajuan Tarik';

    protected static ?string $pluralModelLabel = 'Pengajuan Tarik';

    protected static ?string $recordTitleAttribute = 'id';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    public static function canViewAny(): bool
    {
        return parent::canViewAny() || (auth()->user()?->isSavingsUnitHead() ?? false);
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) PengajuanTarikSimpanan::query()->where('status', 'menunggu')->count();
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function validateAction(Component $livewire, \Closure $operation, ?string $fallback = null): mixed
    {
        try {
            return $operation();
        } catch (ValidationException $exception) {
            $messages = [];
            foreach ($exception->errors() as $field => $errors) {
                $messages[$livewire->getSchema($livewire->getMountedActionSchemaName())->getStatePath().'.'.($fallback ?? $field)] = $errors;
            }
            throw ValidationException::withMessages($messages);
        }
    }

    public static function workflowActions(): array
    {
        return [
            Action::make('approve')
                ->label('Setujui')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Setujui pengajuan tarik')
                ->modalDescription(fn (PengajuanTarikSimpanan $record): string => 'Setujui pengajuan '.$record->anggota->nama.' sebesar Rp '.number_format($record->nominal, 0, ',', '.').' dari '.PengajuanTarikSimpanan::SOURCES[$record->jenis].'? Saldo saat ini Rp '.number_format($record->anggota->saldoSimpanan($record->jenis), 0, ',', '.').'.')
                ->modalSubmitActionLabel('Setujui pengajuan')
                ->modalCancelActionLabel('Batal')
                ->schema([
                    Textarea::make('catatan_admin')->label('Catatan (opsional)')->maxLength(2000),
                ])
                ->action(fn (PengajuanTarikSimpanan $record, array $data, Component $livewire): PengajuanTarikSimpanan => static::validateAction(
                    $livewire,
                    fn (): PengajuanTarikSimpanan => app(AdminSavingsWithdrawal::class)->approve($record, $data['catatan_admin'] ?? null),
                    'catatan_admin',
                ))
                ->successNotificationTitle('Pengajuan disetujui.')
                ->visible(fn (PengajuanTarikSimpanan $record): bool => $record->status === 'menunggu' && auth()->user()?->isSavingsUnitHead()),
            Action::make('reject')
                ->label('Tolak')
                ->color('danger')
                ->modalHeading('Tolak pengajuan tarik')
                ->modalDescription('Alasan penolakan akan terlihat oleh anggota.')
                ->modalSubmitActionLabel('Tolak pengajuan')
                ->modalCancelActionLabel('Batal')
                ->schema([
                    Textarea::make('catatan_admin')->label('Alasan penolakan')->required()->maxLength(500),
                ])
                ->action(fn (PengajuanTarikSimpanan $record, array $data, Component $livewire): PengajuanTarikSimpanan => static::validateAction(
                    $livewire,
                    fn (): PengajuanTarikSimpanan => app(AdminSavingsWithdrawal::class)->reject($record, $data['catatan_admin']),
                    'catatan_admin',
                ))
                ->successNotificationTitle('Pengajuan ditolak.')
                ->visible(fn (PengajuanTarikSimpanan $record): bool => $record->status === 'menunggu' && auth()->user()?->isSavingsUnitHead()),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('tanggal_pengajuan')->label('Tanggal pengajuan')->date('d M Y')->sortable()->toggleable(),
            TextColumn::make('anggota.nama')->label('Anggota')->searchable()->sortable()->toggleable(),
            TextColumn::make('anggota.user.nip')->label('NRP')->searchable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('jenis')->label('Sumber saldo')->formatStateUsing(fn (string $state): string => PengajuanTarikSimpanan::SOURCES[$state])->toggleable(),
            TextColumn::make('nominal')->label('Nominal')->alignEnd()->toggleable()
                ->formatStateUsing(fn (int $state): string => 'Rp '.number_format($state, 0, ',', '.')),
            TextColumn::make('status')->badge()->toggleable()->color(fn (string $state): string => match ($state) {
                'menunggu' => 'warning',
                'disetujui' => 'success',
                'ditolak' => 'danger',
                default => 'gray',
            })->formatStateUsing(fn (string $state): string => ucfirst($state))->sortable(),
            TextColumn::make('catatan_admin')->label('Catatan petugas')->limit(40)
                ->tooltip(fn (PengajuanTarikSimpanan $record): ?string => $record->catatan_admin)
                ->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('diproses_pada')->label('Tanggal diproses')->dateTime('d M Y H:i', timezone: config('filament.admin_timezone'))
                ->placeholder('-')->sortable()->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            SelectFilter::make('status')->label('Status')->options(array_combine(
                PengajuanTarikSimpanan::STATUSES,
                array_map('ucfirst', PengajuanTarikSimpanan::STATUSES),
            )),
            Filter::make('tanggal_pengajuan')->label('Tanggal pengajuan')->schema([
                DatePicker::make('dari')->label('Dari'),
                DatePicker::make('sampai')->label('Sampai'),
            ])->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['dari'] ?? null, fn (Builder $builder, string $date): Builder => $builder->whereDate('tanggal_pengajuan', '>=', $date))
                ->when($data['sampai'] ?? null, fn (Builder $builder, string $date): Builder => $builder->whereDate('tanggal_pengajuan', '<=', $date))),
        ])->recordActions([
            ViewAction::make()->label('Detail'),
            ...static::workflowActions(),
        ])->recordActionsColumnLabel('Aksi')->recordActionsAlignment('end')
            ->defaultSort('id', 'desc')
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('Belum ada pengajuan tarik');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('anggota.nama')->label('Anggota'),
            TextEntry::make('anggota.user.nip')->label('NRP'),
            TextEntry::make('jenis')->label('Sumber saldo')->formatStateUsing(fn (string $state): string => PengajuanTarikSimpanan::SOURCES[$state]),
            TextEntry::make('nominal')->label('Nominal')
                ->formatStateUsing(fn (int $state): string => 'Rp '.number_format($state, 0, ',', '.')),
            TextEntry::make('tanggal_pengajuan')->label('Tanggal pengajuan')
                ->formatStateUsing(fn (mixed $state): string => Carbon::parse($state)->locale('id')->translatedFormat('d M Y')),
            TextEntry::make('status')->badge()->color(fn (string $state): string => match ($state) {
                'menunggu' => 'warning',
                'disetujui' => 'success',
                'ditolak' => 'danger',
                default => 'gray',
            })->formatStateUsing(fn (string $state): string => ucfirst($state)),
            TextEntry::make('saldo_sumber')->label(fn (PengajuanTarikSimpanan $record): string => 'Saldo '.strtolower(PengajuanTarikSimpanan::SOURCES[$record->jenis]).' saat ini')
                ->state(fn (PengajuanTarikSimpanan $record): int => $record->anggota->saldoSimpanan($record->jenis))
                ->formatStateUsing(fn (int $state): string => 'Rp '.number_format($state, 0, ',', '.')),
            TextEntry::make('catatan_admin')->label('Catatan petugas')->placeholder('-'),
            TextEntry::make('diprosesOleh.name')->label('Diproses oleh')->placeholder('-'),
            TextEntry::make('diproses_pada')->label('Tanggal diproses')->dateTime('d M Y H:i', timezone: config('filament.admin_timezone'))->placeholder('-'),
        ])->columns(2);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['anggota.user', 'diprosesOleh']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPengajuanTariks::route('/'),
            'view' => ViewPengajuanTarik::route('/{record}'),
        ];
    }
}
