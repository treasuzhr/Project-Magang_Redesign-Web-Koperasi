<?php

namespace App\Filament\Resources\Produks;

use App\AdminCatalog;
use App\Filament\Resources\AdminResource;
use App\Filament\Resources\Produks\Pages\CreateProduk;
use App\Filament\Resources\Produks\Pages\EditProduk;
use App\Filament\Resources\Produks\Pages\ListProduks;
use App\Filament\Support\PublicImageUpload;
use App\Models\Kategori;
use App\Models\Produk;
use App\PublicImageUrl;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class ProdukResource extends AdminResource
{
    protected static ?string $model = Produk::class;

    protected static ?string $slug = 'produk';

    protected static ?string $modelLabel = 'Produk';

    protected static ?string $pluralModelLabel = 'Produk';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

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
        return static::canViewAny() && ! static::hasOrders($record);
    }

    private static function hasOrders(Produk $record): bool
    {
        return $record->pesanan_items_exists ?? $record->pesananItems()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi produk')
                ->schema([
                    TextInput::make('nama')->label('Nama')->required()->maxLength(255)->unique(ignoreRecord: true)
                        ->columnSpanFull(),
                    Grid::make(2)->schema([
                        Select::make('kategori_id')->label('Kategori')->relationship('kategori', 'nama')->searchable()->preload()->nullable(),
                        TextInput::make('harga')->label('Harga (Rp)')->numeric()->step(1)->minValue(0)->maxValue(PHP_INT_MAX)->rules(['integer'])->required(),
                    ]),
                    Textarea::make('deskripsi')->label('Deskripsi')->maxLength(2000)->rows(6)
                        ->helperText('Jelaskan produk secara singkat: bahan, ukuran, atau keterangan lain.')
                        ->columnSpanFull(),
                ])
                ->columnSpan(['default' => 1, 'lg' => 2]),
            Section::make('Foto dan status')
                ->schema([
                    PublicImageUpload::make('foto', 'Foto', 'produk')
                        ->imagePreviewHeight('280px')
                        ->panelAspectRatio('4:3')
                        ->panelLayout('integrated')
                        ->helperText('Disarankan mengunggah foto agar produk lebih menarik.'),
                    Toggle::make('aktif')->label('Aktif')->default(true)->required()->markAsRequired(false)
                        ->helperText('Produk nonaktif tidak tampil di toko.'),
                ])
                ->columnSpan(['default' => 1, 'lg' => 1]),
        ])->columns(['default' => 1, 'lg' => 3]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ImageColumn::make('foto')->label('Gambar')->getStateUsing(fn (Produk $record): string => app(PublicImageUrl::class)->resolve($record->foto))->imageSize(44),
            TextColumn::make('nama')->label('Nama')->searchable()->sortable()
                ->description(fn (Produk $record): ?string => static::hasOrders($record) ? 'Pernah dipesan. Nonaktifkan produk lewat kolom Aktif.' : null),
            SelectColumn::make('kategori_id')->label('Kategori')->options(fn (): array => Kategori::query()->orderBy('nama')->pluck('nama', 'id')->all())->selectablePlaceholder(false)->rules(['required', 'integer', 'exists:kategoris,id'])->disabled(fn (): bool => ! static::canViewAny())->updateStateUsing(function (Produk $record, mixed $state): mixed {
                app(AdminCatalog::class)->moveProducts([$record->id], $state);
                Notification::make()->title('Kategori diperbarui')->success()->send();

                return $state;
            }),
            TextColumn::make('harga')->label('Harga')->alignEnd()->formatStateUsing(fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.'))->sortable(),
            ToggleColumn::make('aktif')->label('Aktif')->disabled(fn (): bool => ! static::canViewAny())->updateStateUsing(fn (Produk $record, bool $state): bool => app(AdminCatalog::class)->setActive($record, $state)),
        ])->filters([
            SelectFilter::make('kategori_id')->label('Kategori')->relationship('kategori', 'nama'),
            TernaryFilter::make('aktif')->label('Aktif')->trueLabel('Aktif')->falseLabel('Nonaktif'),
            Filter::make('tanpa_foto')->label('Tanpa foto')
                ->query(fn (Builder $query): Builder => $query->where(fn (Builder $q): Builder => $q->whereNull('foto')->orWhere('foto', ''))),
        ])->recordActions([
            EditAction::make()->label('Ubah'),
            ActionGroup::make([
                DeleteAction::make()->label('Hapus')->authorize(fn (Produk $record): bool => static::canDelete($record))
                    ->modalDescription('Produk ini akan dihapus dari katalog.')
                    ->failureNotificationTitle('Produk gagal dihapus. Jika sudah dipesan, nonaktifkan lewat kolom Aktif.')
                    ->using(fn (Produk $record): bool => app(AdminCatalog::class)->deleteProduct($record)),
            ])
                ->icon(Heroicon::OutlinedEllipsisVertical)->tooltip('Aksi lainnya'),
        ])->recordActionsColumnLabel('Aksi')->recordActionsAlignment('end')
            ->selectCurrentPageOnly(false)->toolbarActions([BulkAction::make('moveCategory')->label('Pindahkan kategori')->schema([
                Select::make('kategori_id')->label('Kategori tujuan')->options(fn (): array => Kategori::query()->orderBy('nama')->pluck('nama', 'id')->all())->required()->rules(['exists:kategoris,id'])->searchable(),
            ])->action(function (Collection $records, array $data): void {
                app(AdminCatalog::class)->moveProducts($records->modelKeys(), $data['kategori_id']);
                Notification::make()->title('Kategori diperbarui')->success()->send();
            })->deselectRecordsAfterCompletion()])->defaultPaginationPageOption(25)->emptyStateHeading('Belum ada produk yang sesuai')
            ->emptyStateDescription('Coba ubah pencarian atau filter kategori. Anda dapat menambahkan produk jika katalog masih kosong.')
            ->defaultSort('nama', 'asc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('kategori')->withExists('pesananItems');
    }

    public static function getPages(): array
    {
        return ['index' => ListProduks::route('/'), 'create' => CreateProduk::route('/create'), 'edit' => EditProduk::route('/{record}/edit')];
    }
}
