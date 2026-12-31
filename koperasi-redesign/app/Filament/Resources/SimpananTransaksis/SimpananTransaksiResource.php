<?php

namespace App\Filament\Resources\SimpananTransaksis;

use App\AdminOverview;
use App\AdminSavings;
use App\Filament\Resources\AdminResource;
use App\Filament\Resources\SimpananTransaksis\Pages\ListSimpananTransaksis;
use App\Models\Anggota;
use App\Models\SimpananTransaksi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class SimpananTransaksiResource extends AdminResource
{
    protected static ?string $model = SimpananTransaksi::class;

    protected static ?string $slug = 'simpanan';

    protected static ?string $modelLabel = 'Transaksi Simpanan';

    protected static ?string $pluralModelLabel = 'Transaksi Simpanan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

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

    public static function transactionFields(): array
    {
        return [Select::make('anggota_id')->label('Anggota')->required()->searchable()
            ->getSearchResultsUsing(fn (string $search): array => Anggota::query()->with('user')->where(fn (Builder $query) => $query->where('nama', 'like', '%'.$search.'%')->orWhereHas('user', fn (Builder $user) => $user->where('nip', 'like', '%'.$search.'%')))->limit(30)->get()->mapWithKeys(fn (Anggota $member): array => [$member->id => $member->nama.' / '.$member->user->nip])->all())
            ->getOptionLabelUsing(fn ($value): ?string => Anggota::with('user')->find($value)?->nama),
            Select::make('jenis')->options(SimpananTransaksi::jenisOptions())->required()->live()
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    if ($state === SimpananTransaksi::SUKARELA_NABUNG) {
                        $set('tipe', 'setor');
                    }
                }),
            Select::make('tipe')->options(fn (Get $get): array => SimpananTransaksi::recordableTypes($get('jenis')))->required(),
            TextInput::make('nominal')->label('Jumlah (Rp)')->numeric()->rules(['integer'])->minValue(1)->required(),
            DatePicker::make('tanggal')->required()->maxDate(today())->default(today()), Textarea::make('keterangan')->maxLength(2000)];
    }

    public static function columns(): array
    {
        return [TextColumn::make('tanggal')->date('d M Y')->sortable(), TextColumn::make('anggota.nama')->label('Anggota')->searchable(),
            TextColumn::make('anggota.user.nip')->label('NIP/NRP')->searchable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('jenis')->formatStateUsing(fn (string $state): string => SimpananTransaksi::jenisLabel($state)), TextColumn::make('tipe')->badge()->color(fn (string $state): string => $state === 'setor' ? 'success' : 'warning')->formatStateUsing(fn (string $state): string => ucfirst($state)),
            TextColumn::make('nominal')->label('Jumlah')->alignEnd()->formatStateUsing(fn (int $state): string => 'Rp '.number_format($state, 0, ',', '.')),
            TextColumn::make('keterangan')->wrap()->placeholder('-')->toggleable(),
            TextColumn::make('correction_status')->label('Status koreksi')->badge()
                ->state(fn (SimpananTransaksi $record): string => $record->koreksi_dari_id !== null
                    ? 'Koreksi dari #'.$record->koreksi_dari_id
                    : ($record->dikoreksiOleh !== null ? 'Dikoreksi oleh #'.$record->dikoreksiOleh->id : '-'))
                ->color(fn (SimpananTransaksi $record): string => $record->koreksi_dari_id !== null || $record->dikoreksiOleh !== null ? 'warning' : 'gray')];
    }

    public static function table(Table $table): Table
    {
        $columns = static::columns();
        foreach ($columns as $column) {
            if (! $column->isToggleable()) {
                $column->toggleable();
            }
        }

        return $table->columns($columns)->filters([
            SelectFilter::make('tahun')->label('Tahun')
                ->options(fn (): array => collect(app(AdminOverview::class)->savingsYears(includeNabung: true))->mapWithKeys(fn (int $year): array => [$year => (string) $year])->all())
                ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $query, string $year): Builder => $query->whereYear('tanggal', $year))),
            SelectFilter::make('jenis')->label('Jenis')->options(SimpananTransaksi::jenisOptions()),
            Filter::make('anggota')->label('Anggota')->schema([
                Select::make('anggota_id')->label('Anggota')->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => Anggota::query()->with('user')
                        ->where(fn (Builder $query) => $query->where('nama', 'like', '%'.$search.'%')
                            ->orWhereHas('user', fn (Builder $user): Builder => $user->where('nip', 'like', '%'.$search.'%')))
                        ->orderBy('nama')->limit(50)->get()
                        ->mapWithKeys(fn (Anggota $member): array => [$member->id => $member->nama.' / '.$member->user->nip])->all())
                    ->getOptionLabelUsing(fn ($value): ?string => ($member = Anggota::with('user')->find($value)) ? $member->nama.' / '.$member->user->nip : null),
            ])->query(fn (Builder $query, array $data): Builder => $query->when($data['anggota_id'] ?? null, fn (Builder $query, int|string $id): Builder => $query->where('anggota_id', $id))),
            SelectFilter::make('tipe')->label('Tipe')->options(['setor' => 'Setor', 'tarik' => 'Tarik']),
            Filter::make('tanggal')->schema([DatePicker::make('dari'), DatePicker::make('sampai')])->query(fn (Builder $query, array $data): Builder => $query->when($data['dari'] ?? null, fn (Builder $q, $date): Builder => $q->whereDate('tanggal', '>=', $date))->when($data['sampai'] ?? null, fn (Builder $q, $date): Builder => $q->whereDate('tanggal', '<=', $date))),
        ])->recordActions([
            Action::make('correct')->label('Koreksi')->requiresConfirmation()
                ->modalHeading('Konfirmasi koreksi transaksi')
                ->modalDescription(fn (SimpananTransaksi $record): string => 'Transaksi yang akan dibatalkan: '.SimpananTransaksi::jenisLabel($record->jenis).' '.ucfirst($record->tipe).' Rp '.number_format($record->nominal, 0, ',', '.').' untuk '.$record->anggota->nama.' pada '.$record->tanggal->format('d M Y').'. Tindakan ini membuat transaksi pembalik; transaksi asli tetap tersimpan.')
                ->schema([Textarea::make('keterangan')->label('Alasan koreksi')->required()->maxLength(1800)])
                ->authorize(fn (): bool => auth()->user()?->isSavingsUnitHead() ?? false)
                ->visible(fn (SimpananTransaksi $record): bool => $record->koreksi_dari_id === null && ! $record->dikoreksiOleh()->exists())
                ->action(fn (SimpananTransaksi $record, array $data, Component $livewire): SimpananTransaksi => static::validateAction($livewire, fn (): SimpananTransaksi => app(AdminSavings::class)->correct($record, $data['keterangan']), 'keterangan'))
                ->successNotificationTitle('Koreksi dicatat'),
            Action::make('editNote')->label('Ubah catatan')
                ->visible(fn (): bool => auth()->user()?->role === 'admin')
                ->fillForm(fn (SimpananTransaksi $record): array => ['keterangan' => $record->keterangan])
                ->schema([Textarea::make('keterangan')->label('Catatan')->nullable()->maxLength(2000)])
                ->action(fn (SimpananTransaksi $record, array $data, Component $livewire): SimpananTransaksi => static::validateAction($livewire, fn (): SimpananTransaksi => app(AdminSavings::class)->updateNote($record, $data['keterangan'] ?? null), 'keterangan'))
                ->successNotificationTitle('Catatan diperbarui'),
        ])
            ->recordActionsColumnLabel('Aksi')->recordActionsAlignment('end')->defaultSort('id', 'desc')->defaultPaginationPageOption(25)
            ->emptyStateHeading('Belum ada transaksi simpanan yang sesuai')
            ->emptyStateDescription('Coba ubah pencarian atau filter tahun, jenis, tipe, dan anggota.');
    }

    public static function canViewAny(): bool
    {
        return parent::canViewAny() || (auth()->user()?->isSavingsUnitHead() ?? false);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['anggota.user', 'dikoreksiOleh']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSimpananTransaksis::route('/'),
            'import' => Pages\ImportSimpanan::route('/impor'),
        ];
    }
}
