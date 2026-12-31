<?php

namespace App\Filament\Resources\Anggotas;

use App\AdminMemberAccounts;
use App\Filament\Resources\Anggotas\Pages\CreateAnggota;
use App\Filament\Resources\Anggotas\Pages\EditAnggota;
use App\Filament\Resources\Anggotas\Pages\ImportAnggotas;
use App\Filament\Resources\Anggotas\Pages\ListAnggotas;
use App\Filament\Resources\Anggotas\Pages\ViewAnggota;
use App\Filament\Resources\Anggotas\RelationManagers\SimpananTransaksisRelationManager;
use App\MemberOverview;
use App\Models\Anggota;
use App\Rules\PasswordConfirmationMatches;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AnggotaResource extends Resource
{
    protected static ?string $model = Anggota::class;

    protected static ?string $slug = 'anggota';

    protected static ?string $modelLabel = 'Anggota';

    protected static ?string $pluralModelLabel = 'Anggota';

    protected static ?string $recordTitleAttribute = 'nama';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nomor_anggota')->label('Nomor anggota')
                ->helperText('Isi NIP/NRP sesuai data anggota di Excel.')
                ->required()->maxLength(255)->unique(ignoreRecord: true)
                ->validationMessages(['required' => 'Nomor anggota wajib diisi.']),
            TextInput::make('nama')->label('Nama')->required()->maxLength(255),
            TextInput::make('nip')->label('Username')->default(null)->autocomplete('off')
                ->extraInputAttributes(['name' => 'cooperative_member_reference', 'data-form-type' => 'other'])
                ->required()->maxLength(255)
                ->unique(table: 'users', column: 'nip', ignorable: fn (?Anggota $record) => $record?->user, ignoreRecord: false)
                ->validationMessages(['unique' => 'Username sudah digunakan.']),
            TextInput::make('password')->label('Kata sandi awal')->default(null)->password()->autocomplete('new-password')
                ->extraInputAttributes(['data-lpignore' => 'true', 'data-1p-ignore' => 'true', 'data-bwignore' => 'true'])
                ->revealable()->minLength(8)->maxLength(1024)
                ->required(fn (string $operation): bool => $operation === 'create')->visibleOn('create')->dehydrated(fn (string $operation): bool => $operation === 'create'),
            TextInput::make('pangkat_golongan')->label('Pangkat / golongan')->maxLength(255),
            DatePicker::make('tanggal_masuk')->label('Tanggal masuk')->required(),
            DatePicker::make('tanggal_keluar')->label('Tanggal keluar')
                ->helperText('Isi jika anggota berhenti (pensiun, pindah, atau mengundurkan diri). Kosongkan jika masih aktif.')
                ->required(fn (Get $get): bool => $get('status') !== 'aktif')
                ->afterOrEqual('tanggal_masuk')
                ->validationMessages([
                    'after_or_equal' => 'Tanggal keluar tidak boleh lebih awal dari tanggal masuk.',
                    'required' => 'Tanggal keluar wajib diisi jika status anggota tidak aktif.',
                ]),
            Select::make('status')->label('Status')->options(array_combine(Anggota::STATUSES, array_map('ucfirst', Anggota::STATUSES)))
                ->default('aktif')->required()->live()
                ->rules(fn (Get $get): array => filled($get('tanggal_keluar')) ? ['not_in:aktif'] : [])
                ->validationMessages(['not_in' => 'Pilih status nonaktif jika tanggal keluar diisi.']),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('nomor_anggota')->label('Nomor anggota')->searchable()->placeholder('-')->wrap(false)->toggleable(),
            TextColumn::make('nama')->label('Nama')->searchable()->sortable()->wrap(false)->toggleable(),
            TextColumn::make('user.nip')->label('Username')->searchable()->wrap(false)->toggleable(),
            TextColumn::make('pangkat_golongan')->label('Pangkat / golongan')->toggleable(isToggledHiddenByDefault: true)->placeholder('-'),
            TextColumn::make('tanggal_masuk')->label('Tanggal masuk')->formatStateUsing(fn (mixed $state): string => Carbon::parse($state)->locale('id')->translatedFormat('d M Y'))->sortable()->toggleable(),
            TextColumn::make('tanggal_keluar')->label('Tanggal keluar')->date('d M Y')->placeholder('-')->sortable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('status')->label('Status')->badge()->toggleable()->formatStateUsing(fn (string $state): string => ucfirst($state))
                ->color(fn (string $state): string => $state === 'aktif' ? 'success' : 'gray'),
        ])->defaultPaginationPageOption(25)->emptyStateHeading('Belum ada anggota yang sesuai')
            ->searchPlaceholder('Cari anggota')
            ->emptyStateDescription('Coba ubah kata pencarian atau filter status. Anda juga dapat menambahkan anggota baru.')
            ->defaultSort('nama')->filters([
                SelectFilter::make('status')->label('Status')->native(false)
                    ->options(array_combine(Anggota::STATUSES, array_map('ucfirst', Anggota::STATUSES))),
            ])->recordActions([
                ViewAction::make()->label('Detail'),
                EditAction::make()->label('Ubah'),
                ActionGroup::make([static::resetPasswordAction()])
                    ->icon(Heroicon::OutlinedEllipsisVertical)
                    ->tooltip('Aksi lainnya'),
            ])->recordActionsColumnLabel('Aksi')->recordActionsAlignment('end')->toolbarActions([]);
    }

    public static function resetPasswordAction(): Action
    {
        return Action::make('resetPassword')->label('Atur ulang kata sandi')
            ->modalDescription('Masukkan kata sandi baru. Anggota wajib menggantinya saat masuk.')
            ->schema([
                TextInput::make('password')->label('Kata sandi baru')->password()->revealable()->required()
                    ->rules(AdminMemberAccounts::resetPasswordRules()['password'])->autocomplete('new-password')
                    ->validationMessages([
                        'required' => 'Kata sandi baru wajib diisi.',
                        'min' => 'Kata sandi baru minimal 8 karakter.',
                        'max' => 'Kata sandi baru terlalu panjang.',
                        'regex' => 'Kata sandi harus mengandung huruf dan angka.',
                    ]),
                TextInput::make('password_confirmation')->label('Konfirmasi kata sandi')->password()->revealable()->required()
                    ->rules(['required', 'string', new PasswordConfirmationMatches])->autocomplete('new-password')
                    ->validationMessages(['required' => 'Konfirmasi kata sandi wajib diisi.']),
            ])
            ->action(function (Anggota $record, array $data): void {
                app(AdminMemberAccounts::class)->resetPassword($record, $data);
                Notification::make()->title('Kata sandi berhasil diatur ulang')
                    ->body('Anggota wajib menggantinya saat masuk.')->success()->send();
            });
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user')->whereHas('user', fn (Builder $query) => $query->where('role', 'anggota'));
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'lg' => 2])->components([
            Section::make('Identitas anggota')->schema([
                TextEntry::make('nama')->label('Nama lengkap'),
                TextEntry::make('user.nip')->label('Username'),
                TextEntry::make('nomor_anggota')->label('Nomor anggota')->placeholder('—'),
                TextEntry::make('pangkat_golongan')->label('Pangkat / golongan')->placeholder('—'),
            ])->columns(['default' => 1, 'sm' => 2]),
            Section::make('Keanggotaan')->schema([
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn (string $state): string => $state === 'aktif' ? 'success' : 'gray'),
                TextEntry::make('tanggal_masuk')->label('Tanggal masuk')->date('d M Y'),
                TextEntry::make('tanggal_keluar')->label('Tanggal keluar')->date('d M Y')->placeholder('—'),
            ])->columns(['default' => 1, 'sm' => 2]),
            Section::make('Saldo simpanan')->schema([
                RepeatableEntry::make('saldo')->hiddenLabel()
                    ->state(fn (Anggota $record): array => collect(app(MemberOverview::class)->savings($record)['summary'])
                        ->map(fn (int $saldo, string $jenis): array => ['jenis' => ucfirst($jenis), 'saldo' => $saldo])->values()->all())
                    ->grid(['default' => 1, 'sm' => 2, 'xl' => 4])
                    ->schema([
                        TextEntry::make('jenis')->hiddenLabel(),
                        TextEntry::make('saldo')->hiddenLabel()->size('lg')->weight(FontWeight::SemiBold)
                            ->formatStateUsing(fn (int $state): string => 'Rp '.number_format($state, 0, ',', '.')),
                    ]),
            ])->columnSpanFull(),
        ]);
    }

    public static function getRelations(): array
    {
        return [SimpananTransaksisRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListAnggotas::route('/'), 'create' => CreateAnggota::route('/create'), 'import' => ImportAnggotas::route('/impor'), 'edit' => EditAnggota::route('/{record}/edit'), 'view' => ViewAnggota::route('/{record}')];
    }
}
