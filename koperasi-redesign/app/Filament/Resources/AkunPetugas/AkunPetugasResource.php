<?php

namespace App\Filament\Resources\AkunPetugas;

use App\AdminLoanOfficerAccounts;
use App\Filament\Resources\AdminResource;
use App\Filament\Resources\AkunPetugas\Pages\ListAkunPetugas;
use App\Models\PinjamanJenis;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class AkunPetugasResource extends AdminResource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'akun-petugas';

    protected static ?string $modelLabel = 'Akun pengurus';

    protected static ?string $pluralModelLabel = 'Akun Pengurus';

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    private const ROLE_LABELS = [
        'juru_bayar' => 'Juru Bayar',
        'admin_market' => 'Admin Toko',
        'kepala_unit' => 'Kanit',
        'ketua_primkop' => 'Ketua Primkop',
    ];

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('role', User::STAFF_ACCOUNT_ROLES)->with('loanUnit');
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny() && in_array($record->role, User::STAFF_ACCOUNT_ROLES, true);
    }

    public static function canEdit(Model $record): bool
    {
        return static::canView($record);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(255),
            TextInput::make('nip')->label('Username')->required()->maxLength(255)
                ->unique(ignoreRecord: true)->validationMessages(['unique' => 'Username sudah digunakan.']),
            Select::make('role')->label('Peran')->options(self::ROLE_LABELS)->required()->live(),
            Select::make('unit_pinjaman_id')->label('Unit pinjaman')
                ->options(fn (): array => PinjamanJenis::query()->whereIn('kode', PinjamanJenis::KODE)->orderBy('nama')->get()
                    ->mapWithKeys(fn (PinjamanJenis $unit): array => [$unit->id => $unit->kanitTitle()])->all())
                ->visible(fn (Get $get): bool => $get('role') === 'kepala_unit')->required(),
        ]);
    }

    private static function passwordFields(int $minimumLength): array
    {
        return [
            TextInput::make('password')->label('Kata sandi sementara')->password()->revealable()
                ->autocomplete('new-password')->required()->minLength($minimumLength)->maxLength(72)
                ->helperText("Minimal {$minimumLength} karakter."),
            TextInput::make('password_confirmation')->label('Konfirmasi kata sandi')->password()->revealable()
                ->autocomplete('new-password')->required()->maxLength(72),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nama')->searchable()->sortable(),
            TextColumn::make('nip')->label('Username')->searchable(),
            TextColumn::make('role')->label('Peran')->badge()->formatStateUsing(fn (string $state, User $record): string => $state === 'kepala_unit'
                ? ($record->loanUnit?->kanitTitle() ?? self::ROLE_LABELS[$state])
                : self::ROLE_LABELS[$state]),
            TextColumn::make('loanUnit.nama')->label('Unit')->placeholder('—'),
            TextColumn::make('status_akun')->label('Status')->badge()
                ->state(fn (User $record): string => ($record->isLoanOfficer() || $record->isMarketAdmin()) ? 'Aktif' : 'Nonaktif')
                ->color(fn (string $state): string => $state === 'Aktif' ? 'success' : 'gray'),
        ])->defaultSort('name')->filters([
            SelectFilter::make('role')->label('Peran')->options(self::ROLE_LABELS),
        ])->recordActions([
            EditAction::make()->label('Ubah')->using(fn (Component $livewire, User $record, array $data): User => static::saveFromAction(
                $livewire, fn (): User => app(AdminLoanOfficerAccounts::class)->update($record, $data),
            )),
            ActionGroup::make([
                Action::make('resetPassword')->label('Atur ulang kata sandi')->icon(Heroicon::OutlinedKey)
                    ->visible(fn (User $record): bool => $record->loan_officer_disabled_at === null)
                    ->modalDescription('Petugas wajib mengganti kata sandi sementara saat masuk kembali.')
                    ->schema(static::passwordFields(AdminLoanOfficerAccounts::PASSWORD_MIN_LENGTH))
                    ->action(fn (Component $livewire, User $record, array $data) => static::saveFromAction(
                        $livewire, fn () => app(AdminLoanOfficerAccounts::class)->resetPassword($record, $data),
                    ))
                    ->successNotificationTitle('Kata sandi berhasil diatur ulang.'),
                Action::make('disable')->label('Nonaktifkan')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (User $record): bool => $record->loan_officer_disabled_at === null)
                    ->requiresConfirmation()->modalDescription('Akses petugas akan dihentikan. Riwayat tindakannya tetap tersimpan.')
                    ->action(fn (User $record) => app(AdminLoanOfficerAccounts::class)->disable($record))
                    ->successNotificationTitle('Akun pengurus dinonaktifkan.'),
                Action::make('reactivate')->label('Aktifkan kembali')->icon(Heroicon::OutlinedCheckCircle)
                    ->visible(fn (User $record): bool => $record->loan_officer_disabled_at !== null)
                    ->modalDescription('Tetapkan kata sandi sementara baru untuk mengaktifkan akses petugas kembali.')
                    ->schema(static::passwordFields(AdminLoanOfficerAccounts::REACTIVATION_PASSWORD_MIN_LENGTH))
                    ->action(fn (Component $livewire, User $record, array $data) => static::saveFromAction(
                        $livewire, fn () => app(AdminLoanOfficerAccounts::class)->reactivate($record, $data),
                    ))
                    ->successNotificationTitle('Akun pengurus diaktifkan kembali.'),
            ])->icon(Heroicon::OutlinedEllipsisVertical)->tooltip('Aksi lainnya'),
        ])->recordActionsColumnLabel('Aksi');
    }

    public static function saveFromAction(Component $livewire, Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (ValidationException $exception) {
            $statePath = $livewire->getSchema($livewire->getMountedActionSchemaName())->getStatePath();
            $messages = [];
            foreach ($exception->errors() as $field => $errors) {
                $messages[$statePath.'.'.$field] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    public static function getPages(): array
    {
        return ['index' => ListAkunPetugas::route('/')];
    }
}
