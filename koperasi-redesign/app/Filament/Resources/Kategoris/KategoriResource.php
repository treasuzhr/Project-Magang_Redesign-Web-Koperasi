<?php

namespace App\Filament\Resources\Kategoris;

use App\AdminCatalog;
use App\Filament\Resources\AdminResource;
use App\Filament\Resources\Kategoris\Pages\CreateKategori;
use App\Filament\Resources\Kategoris\Pages\EditKategori;
use App\Filament\Resources\Kategoris\Pages\ListKategoris;
use App\Filament\Support\PublicImageUpload;
use App\Models\Kategori;
use App\PublicImageUrl;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions as SchemaActions;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class KategoriResource extends AdminResource
{
    protected static ?string $model = Kategori::class;

    protected static ?string $slug = 'kategori';

    protected static ?string $modelLabel = 'Kategori';

    protected static ?string $pluralModelLabel = 'Kategori';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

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
        return auth()->user()?->isMarketAdmin() && ((int) ($record->produks_count ?? $record->produks()->count()) === 0);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'lg' => 2])->components([
            Section::make('Informasi kategori')->extraAttributes(['class' => 'kategori-form-card'])->schema([
                TextInput::make('nama')->label('Nama')->required()->maxLength(255)
                    ->rules([fn (?Kategori $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $slug = Str::slug((string) $value);
                        if ($slug === '') {
                            $fail('Nama kategori harus menghasilkan slug yang valid.');

                            return;
                        }
                        if (Kategori::query()->where('slug', $slug)->when($record !== null, fn (Builder $query): Builder => $query->whereKeyNot($record->id))->exists()) {
                            $fail('Slug kategori sudah digunakan.');
                        }
                    }])->live(onBlur: true)->afterStateUpdated(fn (Set $set, ?string $state) => $set('slug', Str::slug($state ?? ''))),
                TextInput::make('slug')->label('Slug')->disabled()->dehydrated(false)
                    ->helperText('Slug dibuat otomatis dari nama kategori.'),
            ]),
            Section::make('Gambar kategori')->extraAttributes(['class' => 'kategori-form-card'])->schema([
                Flex::make([
                    PublicImageUpload::make('foto', 'Gambar kategori', 'kategori')
                        ->hiddenLabel()
                        ->placeholder('<svg class="kategori-image-upload-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg><span>Pilih gambar</span>')
                        ->panelLayout('integrated')
                        ->imagePreviewHeight('160')
                        ->uploadButtonPosition('right center')
                        ->uploadProgressIndicatorPosition('right center')
                        ->uploadingMessage('Gambar sedang diunggah...')
                        ->deletable(false)
                        ->live()
                        ->validationMessages([
                            'mimes' => 'Format gambar tidak didukung. Pilih JPG, PNG, atau WebP.',
                            'mimetypes' => 'Format gambar tidak didukung. Pilih JPG, PNG, atau WebP.',
                            'max' => 'Ukuran gambar melebihi 2 MB. Pilih gambar maksimal 2 MB.',
                        ])
                        ->extraAttributes([
                            'class' => 'kategori-image-upload',
                            'role' => 'button',
                            'tabindex' => '0',
                            'aria-label' => 'Pilih gambar baru',
                        ])
                        ->extraAlpineAttributes([
                            'x-on:click' => <<<'JS'
                            if ($event.target !== $refs.input && ! $event.target.closest('label, .filepond--file-action-button')) { $refs.input.click() }
                            JS,
                            'x-on:keydown.enter.prevent' => '$refs.input.click()',
                            'x-on:keydown.space.prevent' => '$refs.input.click()',
                        ])
                        ->grow(false),
                    Group::make([
                        SchemaActions::make([
                            Action::make('chooseCategoryImage')
                                ->label('Ganti gambar')
                                ->alpineClickHandler("document.getElementById('form.foto')?.querySelector('input[type=file]')?.click()")
                                ->color('gray')
                                ->outlined()
                                ->visible(fn (Get $get): bool => filled($get('foto'))),
                            Action::make('deleteCategoryImage')
                                ->label('Hapus gambar')
                                ->color('danger')
                                ->outlined()
                                ->requiresConfirmation()
                                ->modalHeading('Hapus gambar kategori?')
                                ->modalDescription('Gambar akan dihapus setelah Anda menekan Simpan. Anda dapat membatalkan perubahan sebelum menyimpan.')
                                ->visible(fn (Get $get): bool => filled($get('foto')))
                                ->action(fn (Set $set) => $set('foto', [])),
                            Action::make('cancelCategoryImageChange')
                                ->label(fn (?Kategori $record): string => filled($record?->foto) ? 'Batalkan penggantian' : 'Batalkan pilihan')
                                ->color('gray')
                                ->outlined()
                                ->visible(fn (Get $get, ?Kategori $record): bool => static::categoryPhotoHasChanged($get('foto'), $record))
                                ->action(function (Set $set, ?Kategori $record): void {
                                    $set('foto', filled($record?->foto) ? [$record->foto] : []);
                                }),
                        ])->key('categoryImageActions'),
                        Text::make('JPG, PNG, atau WebP. Maksimal 2 MB.')
                            ->size('sm')
                            ->color('gray')
                            ->extraAttributes(['class' => 'kategori-image-guidance']),
                        new HtmlString(<<<'HTML'
                        <div class="kategori-image-live-status" role="status" aria-live="polite" x-cloak x-show="uploadStatus === 'uploading' || uploadStatus === 'error'">
                            <span class="kategori-image-uploading-status" x-cloak x-show="uploadStatus === 'uploading'">
                                <span x-text="'Mengunggah gambar, ' + uploadProgress + '%.'"></span>
                                <progress max="100" x-bind:value="uploadProgress" aria-label="Progres pengunggahan gambar"></progress>
                            </span>
                            <span class="kategori-image-error-status" x-cloak x-show="uploadStatus === 'error'">
                                Pengunggahan gagal. Periksa koneksi, format JPG/PNG/WebP, dan ukuran maksimal 2 MB, lalu coba lagi.
                            </span>
                        </div>
                        HTML),
                        Text::make(fn (Get $get, ?Kategori $record): string => static::categoryPhotoHelperText($get('foto'), $record))
                            ->visible(fn (Get $get, ?Kategori $record): bool => static::categoryPhotoHasChanged($get('foto'), $record))
                            ->size('sm')
                            ->color('gray')
                            ->extraAttributes([
                                'class' => 'kategori-image-status',
                                'x-show' => "uploadStatus !== 'uploading'",
                            ]),
                    ])
                        ->grow(false)
                        ->extraAttributes(['class' => 'kategori-image-details']),
                ])->dense()
                    ->extraAttributes([
                        'class' => 'kategori-image-layout',
                        'x-data' => "{ uploadStatus: 'idle', uploadProgress: 0 }",
                        'x-init' => <<<'JS'
                        $el.addEventListener('FilePond:processfilestart', () => {
                            uploadStatus = 'uploading';
                            uploadProgress = 0;
                        });
                        $el.addEventListener('FilePond:processfileprogress', ({ detail }) => {
                            uploadProgress = Math.round(detail.progress * 100);
                        });
                        $el.addEventListener('FilePond:processfile', ({ detail }) => {
                            if (! detail.error) { uploadStatus = 'idle'; }
                        });
                        $el.addEventListener('FilePond:error', () => { uploadStatus = 'error'; });
                        $el.addEventListener('FilePond:processfileabort', () => { uploadStatus = 'idle'; });
                        $el.addEventListener('FilePond:removefile', () => { uploadStatus = 'idle'; });
                        JS,
                    ]),
            ]),
        ]);
    }

    private static function categoryPhotoHelperText(mixed $state, ?Kategori $record): string
    {
        if (! static::categoryPhotoHasChanged($state, $record)) {
            return '';
        }

        return collect(Arr::wrap($state))->filter(fn (mixed $file): bool => filled($file))->isEmpty()
            ? 'Penghapusan gambar belum disimpan. Tekan Simpan untuk mengonfirmasi.'
            : 'Pengunggahan selesai. Tekan Simpan untuk menyimpan.';
    }

    private static function categoryPhotoHasChanged(mixed $state, ?Kategori $record): bool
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

    public static function deletionAction(): DeleteAction
    {
        return DeleteAction::make()->label('Hapus')->disabled(fn (Kategori $record): bool => ! static::canDelete($record))->tooltip(fn (Kategori $record): ?string => ($count = (int) ($record->produks_count ?? $record->produks()->count())) > 0 ? 'Masih punya '.$count.' produk' : null)->authorize(fn (): bool => static::canCreate())->using(function (Kategori $record): bool {
            app(AdminCatalog::class)->deleteCategory($record);

            return true;
        });
    }

    public static function table(Table $table): Table
    {
        return $table->columns([ImageColumn::make('foto')->label('Gambar')->getStateUsing(fn (Kategori $record): string => app(PublicImageUrl::class)->resolve($record->foto))->imageSize(44)->toggleable(), TextColumn::make('nama')->label('Nama')->searchable()->toggleable(), TextColumn::make('slug')->label('Slug')->toggleable(isToggledHiddenByDefault: true), TextColumn::make('produks_count')->label('Jumlah produk')->toggleable()])->recordActions([
            EditAction::make()->label('Ubah')->authorize(fn (Model $record): bool => static::canEdit($record)),
            ActionGroup::make([
                static::deletionAction(),
                Action::make('mergeCategory')->authorize(fn (): bool => static::canCreate())->label('Gabungkan ke kategori lain')->requiresConfirmation()
                    ->modalDescription(fn (Kategori $record): string => 'Sebanyak '.$record->produks()->count().' produk akan dipindah dan kategori asal dihapus.')
                    ->schema([Select::make('kategori_id')->label('Kategori tujuan')->options(fn (Kategori $record): array => Kategori::query()->whereKeyNot($record->id)->orderBy('nama')->pluck('nama', 'id')->all())->required()->rules(fn (Kategori $record): array => ['exists:kategoris,id', Rule::notIn([$record->id])])])
                    ->action(fn (Kategori $record, array $data): int => app(AdminCatalog::class)->mergeCategory($record, $data['kategori_id']))->successNotificationTitle('Kategori digabungkan'),
            ])->visible(fn (): bool => static::canCreate())->icon(Heroicon::OutlinedEllipsisVertical)->tooltip('Aksi lainnya'),
        ])->recordActionsColumnLabel('Aksi')->recordActionsAlignment('end')->defaultPaginationPageOption(25)
            ->searchPlaceholder('Cari nama kategori')
            ->emptyStateHeading('Belum ada kategori')
            ->emptyStateDescription('Tambahkan kategori agar produk dapat dikelompokkan dengan rapi.');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('produks');
    }

    public static function getPages(): array
    {
        return ['index' => ListKategoris::route('/'), 'create' => CreateKategori::route('/create'), 'edit' => EditKategori::route('/{record}/edit')];
    }
}
