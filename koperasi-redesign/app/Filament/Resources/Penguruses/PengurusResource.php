<?php

namespace App\Filament\Resources\Penguruses;

use App\Filament\Resources\AdminResource;
use App\Filament\Resources\Penguruses\Pages\CreatePengurus;
use App\Filament\Resources\Penguruses\Pages\EditPengurus;
use App\Filament\Resources\Penguruses\Pages\ListPenguruses;
use App\Filament\Support\PublicImageUpload;
use App\Models\Pengurus;
use App\PublicImageUrl;
use BackedEnum;
use Closure;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ClosureValidationRule;

class PengurusResource extends AdminResource
{
    protected static ?string $model = Pengurus::class;

    protected static ?string $slug = 'pengurus';

    protected static ?string $modelLabel = 'Pengurus';

    protected static ?string $pluralModelLabel = 'Pengurus';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('periode')->label('Periode')->required()->maxLength(32)->placeholder('2024-2027')->live(onBlur: true),
            TextInput::make('nama')->label('Nama')->required()->maxLength(255),
            TextInput::make('jabatan')->label('Jabatan')->required()->maxLength(255),
            Select::make('kelompok')->label('Kelompok')->options([
                'pembina' => 'Pembina',
                'pengurus' => 'Pengurus',
                'unit' => 'Unit',
            ])->required(),
            Select::make('atasan_id')->label('Melapor kepada')
                ->options(fn (Get $get, ?Pengurus $record): array => blank($get('periode')) ? [] : Pengurus::query()
                    ->where('periode', $get('periode'))
                    ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                    ->orderBy('urutan')->pluck('nama', 'id')->all())
                ->searchable()->nullable()
                ->rules(fn (Get $get, ?Pengurus $record): array => [
                    new ClosureValidationRule(function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                        if (blank($value)) {
                            return;
                        }

                        if ($record !== null && (string) $record->getKey() === (string) $value) {
                            $fail('Pengurus tidak dapat melapor kepada dirinya sendiri.');

                            return;
                        }

                        $parent = Pengurus::query()->find($value);
                        if ($parent === null || $parent->periode !== $get('periode')) {
                            $fail('Atasan harus dipilih dari pengurus pada periode yang sama.');

                            return;
                        }

                        $visited = [];
                        while ($parent !== null) {
                            if ($record !== null && $parent->is($record)) {
                                $fail('Hubungan atasan dan bawahan tidak boleh membentuk siklus.');

                                return;
                            }
                            if (isset($visited[$parent->getKey()])) {
                                $fail('Hubungan atasan dan bawahan tidak boleh membentuk siklus.');

                                return;
                            }

                            $visited[$parent->getKey()] = true;
                            $parent = $parent->atasan;
                        }
                    }),
                ]),
            TextInput::make('urutan')->label('Urutan')->numeric()->integer()->minValue(0)->default(0)->required(),
            Toggle::make('aktif')->label('Tampil di situs')->default(true)->required(),
            PublicImageUpload::make('foto', 'Foto', 'pengurus')
                ->helperText('Opsional. JPG, PNG, atau WebP; maksimal 2 MB.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ImageColumn::make('foto')->label('Foto')
                ->getStateUsing(fn (Pengurus $record): string => app(PublicImageUrl::class)->resolve($record->foto))
                ->checkFileExistence(false)
                ->imageSize(44)->toggleable(),
            TextColumn::make('nama')->label('Nama')->searchable()->sortable()->toggleable(),
            TextColumn::make('jabatan')->label('Jabatan')->searchable()->toggleable(),
            TextColumn::make('kelompok')->label('Kelompok')->toggleable()->formatStateUsing(fn (?string $state): string => match ($state) {
                'pembina' => 'Pembina',
                'unit' => 'Unit',
                default => 'Pengurus',
            }),
            TextColumn::make('periode')->label('Periode')->sortable()->toggleable(),
            TextColumn::make('urutan')->label('Urutan')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ToggleColumn::make('aktif')->label('Aktif')->toggleable()->disabled(fn (): bool => ! static::canViewAny()),
        ])->recordActions([
            EditAction::make()->label('Ubah'),
            ActionGroup::make([DeleteAction::make()->label('Hapus')->authorize(fn (): bool => static::canViewAny())])
                ->icon(Heroicon::OutlinedEllipsisVertical)->tooltip('Aksi lainnya'),
        ])->recordActionsColumnLabel('Aksi')->recordActionsAlignment('end')->defaultSort('urutan')
            ->emptyStateHeading('Belum ada data pengurus')
            ->emptyStateDescription('Tambahkan pengurus dan susun hubungan pelaporannya untuk ditampilkan di situs.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPenguruses::route('/'),
            'create' => CreatePengurus::route('/create'),
            'edit' => EditPengurus::route('/{record}/edit'),
        ];
    }
}
