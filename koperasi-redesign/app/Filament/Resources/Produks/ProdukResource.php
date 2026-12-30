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
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions as SchemaActions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;

class ProdukResource extends AdminResource
{
    protected static ?string $model = Produk::class;

    protected static ?string $slug = 'produk';

    protected static ?string $modelLabel = 'Produk';

    protected static ?string $pluralModelLabel = 'Produk';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    public static function canViewAny(): bool
    {
        return parent::canViewAny() || (auth()->user()?->isMarketAdmin() ?? false);
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isMarketAdmin() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->isMarketAdmin() ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->isMarketAdmin() && ! static::hasOrders($record);
    }

    private static function hasOrders(Produk $record): bool
    {
        return $record->pesanan_items_exists ?? $record->pesananItems()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        $isEditing = $schema->getOperation() === 'edit';

        return $schema->components([
            Section::make('Informasi produk')
                ->schema([
                    TextInput::make('nama')->label('Nama')->required()->maxLength(255)->unique(ignoreRecord: true)
                        ->columnSpanFull(),
                    Grid::make(2)->schema([
                        Select::make('kategori_id')->label('Kategori')->relationship('kategori', 'nama')->searchable()->preload()->nullable(),
                        TextInput::make('harga')->label('Harga (Rp)')->numeric()->step(1)->minValue(0)->maxValue(PHP_INT_MAX)->rules(['integer'])->required(),
                    ]),
                    TextInput::make('stok')->label($isEditing ? 'Atur stok menjadi' : 'Stok')->integer()
                        ->minValue(0)->maxValue(2147483647)->default(0)->required(! $isEditing)
                        ->formatStateUsing(fn (mixed $state): mixed => $isEditing ? null : ($state ?? 0))
                        ->hint(fn (?Produk $record): ?string => $record ? "Stok sekarang: {$record->stok}" : null)
                        ->helperText($isEditing ? 'Angka ini menggantikan stok sekarang. Untuk barang yang datang, pakai order restok.' : null),
                    Textarea::make('deskripsi')->label('Deskripsi')->maxLength(2000)->rows(4)
                        ->helperText('Jelaskan produk secara singkat: bahan, ukuran, atau keterangan lain.')
                        ->extraAttributes(['class' => 'produk-description-input'])
                        ->columnSpanFull(),
                ])
                ->extraAttributes(['class' => 'produk-form-card produk-info-card'])
                ->columnSpan(['default' => 1, 'lg' => 2]),
            Section::make('Foto dan status')
                ->schema([
                    PublicImageUpload::make('foto', 'Foto', 'produk')
                        ->placeholder('<svg class="produk-image-upload-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg><strong>Pilih foto produk</strong>')
                        ->panelLayout('integrated')
                        ->panelAspectRatio($isEditing ? null : '1:1')
                        ->imagePreviewHeight($isEditing ? '160' : '200')
                        ->uploadingMessage('Foto sedang diunggah...')
                        ->deletable(false)
                        ->live()
                        ->validationMessages([
                            'mimes' => 'Format foto tidak didukung. Pilih JPG, PNG, atau WebP.',
                            'mimetypes' => 'Format foto tidak didukung. Pilih JPG, PNG, atau WebP.',
                            'max' => 'Ukuran foto melebihi 2 MB. Pilih foto maksimal 2 MB.',
                        ])
                        ->extraAttributes([
                            'class' => 'produk-image-upload',
                            'role' => 'button',
                            'tabindex' => '0',
                            'aria-label' => 'Pilih foto produk',
                        ])
                        ->extraAlpineAttributes([
                            'x-on:click' => <<<'JS'
                                if ($event.target !== $refs.input && ! $event.target.closest('.filepond--file-action-button')) { $refs.input.click() }
                                JS,
                            'x-on:keydown.enter.prevent' => '$refs.input.click()',
                            'x-on:keydown.space.prevent' => '$refs.input.click()',
                        ])
                        ->columnSpanFull(),
                    new HtmlString(<<<'HTML'
                        <div class="produk-image-live-status" role="status" aria-live="polite" x-cloak x-show="uploadStatus !== 'idle'">
                            <span class="produk-image-uploading-status" x-cloak x-show="uploadStatus === 'uploading'">
                                <span x-text="'Mengunggah..., ' + uploadProgress + '%.'"></span>
                                <progress max="100" x-bind:value="uploadProgress" aria-label="Progres pengunggahan foto"></progress>
                            </span>
                            <span class="produk-image-success-status" x-cloak x-show="uploadStatus === 'success'">Pengunggahan selesai. Tekan Simpan untuk menyimpan.</span>
                            <span class="produk-image-error-status" x-cloak x-show="uploadStatus === 'error'" x-text="uploadError"></span>
                        </div>
                        HTML),
                    Text::make('JPG, PNG, atau WebP. Maksimal 2 MB.')
                        ->size('sm')
                        ->color('gray')
                        ->extraAttributes(['class' => 'produk-image-guidance']),
                    SchemaActions::make([
                        Action::make('pickProductImage')->label('Pilih foto')->alpineClickHandler("document.getElementById('form.foto')?.querySelector('input[type=file]')?.click()")->color('gray')->outlined()->visible(fn (Get $get): bool => ! $isEditing && blank($get('foto'))),
                        Action::make('chooseProductImage')->label('Ganti foto')->alpineClickHandler("document.getElementById('form.foto')?.querySelector('input[type=file]')?.click()")->color('gray')->outlined()->visible(fn (Get $get): bool => filled($get('foto'))),
                        Action::make('deleteProductImage')->label('Hapus foto')->color('danger')->outlined()->requiresConfirmation()->modalHeading('Hapus foto produk?')->modalDescription('Foto akan dihapus setelah Anda menekan Simpan.')->visible(fn (Get $get): bool => filled($get('foto')))->action(fn (Set $set) => $set('foto', [])),
                        Action::make('cancelProductImageChange')->label(fn (?Produk $record): string => filled($record?->foto) ? 'Batalkan penggantian' : 'Batalkan pilihan')->color('gray')->outlined()->visible(fn (Get $get, ?Produk $record): bool => static::productPhotoHasChanged($get('foto'), $record))->action(function (Set $set, ?Produk $record): void {
                            $set('foto', filled($record?->foto) ? [$record->foto] : []);
                        }),
                    ])
                        ->extraAttributes(['class' => 'produk-image-actions']),
                    Toggle::make('aktif')->label('Aktif')->default(true)->required()->markAsRequired(false)
                        ->helperText('Produk nonaktif tidak tampil di toko.'),
                ])
                ->extraAttributes([
                    'class' => 'produk-image-layout produk-form-card produk-photo-card',
                    'x-data' => "{ uploadStatus: 'idle', uploadProgress: 0, uploadError: '' }",
                    'x-init' => <<<'JS'
                        $el.addEventListener('FilePond:processfilestart', () => {
                            uploadStatus = 'uploading';
                            uploadProgress = 0;
                        });
                        $el.addEventListener('FilePond:processfileprogress', ({ detail }) => {
                            uploadProgress = Math.round(detail.progress * 100);
                        });
                        $el.addEventListener('FilePond:processfile', ({ detail }) => {
                            if (! detail.error) { uploadStatus = 'success'; }
                        });
                        $el.addEventListener('FilePond:error', ({ detail }) => {
                            uploadStatus = 'error';
                            uploadError = [detail.status?.main, detail.status?.sub].filter(Boolean).join(' ') ||
                                'Pengunggahan gagal. Periksa koneksi, format JPG/PNG/WebP, dan ukuran maksimal 2 MB, lalu coba lagi.';
                        });
                        $el.addEventListener('FilePond:processfileabort', () => { uploadStatus = 'idle'; });
                        $el.addEventListener('FilePond:removefile', () => {
                            if (uploadStatus === 'success') { uploadStatus = 'idle'; }
                        });
                        JS,
                ])
                ->columnSpan(['default' => 1, 'lg' => 1]),
            Section::make('Penjualan')
                ->description('Dihitung dari pesanan yang sudah selesai.')
                ->schema([
                    TextEntry::make('units_sold')->label('Jumlah terjual')
                        ->state(fn (Produk $record): string => number_format($record->completedOrderItems()->sum('qty'), 0, ',', '.')),
                    Text::make('Pernah dipesan. Nonaktifkan produk lewat kolom Aktif.')
                        ->visible(fn (?Produk $record): bool => $record !== null && static::hasOrders($record))
                        ->size('sm')->color('gray')->columnSpanFull(),
                ])
                ->visible($isEditing)
                ->columnSpanFull(),
        ])->columns(['default' => 1, 'lg' => 3]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query->withSum('completedOrderItems as units_sold', 'qty'))->columns([
            ImageColumn::make('foto')->label('Gambar')->getStateUsing(fn (Produk $record): string => app(PublicImageUrl::class)->resolve($record->foto))->imageSize(44),
            TextColumn::make('nama')->label('Nama')->searchable()->sortable()
                ->description(fn (Produk $record): string => 'Terjual '.number_format($record->units_sold ?? 0, 0, ',', '.')),
            SelectColumn::make('kategori_id')->label('Kategori')->options(fn (): array => Kategori::query()->orderBy('nama')->pluck('nama', 'id')->all())->selectablePlaceholder(false)->rules(['required', 'integer', 'exists:kategoris,id'])->disabled(fn (): bool => ! static::canCreate())->updateStateUsing(function (Produk $record, mixed $state): mixed {
                app(AdminCatalog::class)->moveProducts([$record->id], $state);
                Notification::make()->title('Kategori diperbarui')->success()->send();

                return $state;
            }),
            TextColumn::make('harga')->label('Harga')->alignEnd()->formatStateUsing(fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.'))->sortable(),
            TextColumn::make('stok')->label('Stok tersedia')->sortable()->alignEnd(),
            ToggleColumn::make('aktif')->label('Aktif')->disabled(fn (): bool => ! static::canCreate())->updateStateUsing(fn (Produk $record, bool $state): bool => app(AdminCatalog::class)->setActive($record, $state)),
        ])->filters([
            SelectFilter::make('kategori_id')->label('Kategori')->relationship('kategori', 'nama'),
            TernaryFilter::make('aktif')->label('Aktif')->trueLabel('Aktif')->falseLabel('Nonaktif'),
            Filter::make('tanpa_foto')->label('Tanpa foto')
                ->query(fn (Builder $query): Builder => $query->where(fn (Builder $q): Builder => $q->whereNull('foto')->orWhere('foto', ''))),
        ])->recordActions([
            EditAction::make()->label('Ubah')->authorize(fn (Model $record): bool => static::canEdit($record)),
            ActionGroup::make([
                DeleteAction::make()->label('Hapus')->authorize(fn (Produk $record): bool => static::canDelete($record))
                    ->modalDescription('Produk ini akan dihapus dari katalog.')
                    ->failureNotificationTitle('Produk gagal dihapus. Jika sudah dipesan, nonaktifkan lewat kolom Aktif.')
                    ->using(fn (Produk $record): bool => app(AdminCatalog::class)->deleteProduct($record)),
            ])
                ->icon(Heroicon::OutlinedEllipsisVertical)->tooltip('Aksi lainnya'),
        ])->recordActionsColumnLabel('Aksi')->recordActionsAlignment('end')
            ->selectCurrentPageOnly(false)->toolbarActions([BulkAction::make('moveCategory')->authorize(fn (): bool => static::canCreate())->label('Pindahkan kategori')->schema([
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

    private static function productPhotoHasChanged(mixed $state, ?Produk $record): bool
    {
        $files = array_values(array_filter(
            Arr::wrap($state),
            fn (mixed $file): bool => filled($file),
        ));

        if ($record === null) {
            return $files !== [];
        }

        if ($files === []) {
            return filled($record->foto);
        }

        return count($files) !== 1 || ! is_string($files[0]) || $files[0] !== $record->foto;
    }

    public static function getPages(): array
    {
        return ['index' => ListProduks::route('/'), 'create' => CreateProduk::route('/create'), 'edit' => EditProduk::route('/{record}/edit')];
    }
}
