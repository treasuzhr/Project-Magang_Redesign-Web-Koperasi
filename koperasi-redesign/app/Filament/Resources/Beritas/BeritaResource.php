<?php

namespace App\Filament\Resources\Beritas;

use App\AdminNews;
use App\Filament\Resources\AdminResource;
use App\Filament\Resources\Beritas\Pages\CreateBerita;
use App\Filament\Resources\Beritas\Pages\EditBerita;
use App\Filament\Resources\Beritas\Pages\ListBeritas;
use App\Filament\Support\DateRangeFilter;
use App\Filament\Support\PublicImageUpload;
use App\Models\Berita;
use App\PublicImageUrl;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BeritaResource extends AdminResource
{
    protected static ?string $model = Berita::class;

    protected static ?string $slug = 'berita';

    protected static ?string $modelLabel = 'Berita';

    protected static ?string $pluralModelLabel = 'Berita';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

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
            View::make('filament.admin.news-draft')
                ->viewData(fn (?Berita $record): array => ['draftKey' => 'primkop.admin.berita.v1.'.auth()->id().'.'.($record?->getKey() ?? 'baru')])
                ->columnSpanFull(),
            TextInput::make('judul')->label('Judul')->required()->maxLength(255)->live(onBlur: true)
                ->extraInputAttributes(['data-news-draft-title' => true])
                ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create'
                    ? $set('slug', app(AdminNews::class)->uniqueSlug($state ?? ''))
                    : null),
            Textarea::make('ringkasan')->required()->maxLength(5000),
            Section::make('Pengaturan lanjutan')->schema([
                TextInput::make('slug')->label('Slug')->nullable()->maxLength(255)->unique(ignoreRecord: true)
                    ->helperText('Dibuat otomatis dari judul. Anda dapat mengubahnya saat membuat berita.'),
            ])->collapsed()->columnSpanFull(),
            RichEditor::make('isi')->label('Isi')
                ->extraAttributes(['data-news-draft-editor' => true])
                ->toolbarButtons([['h2', 'h3', 'bold', 'italic'], ['bulletList', 'orderedList', 'blockquote', 'link', 'attachFiles'], ['undo', 'redo']])
                ->json(false)
                ->fileAttachmentsDisk('public')
                ->fileAttachmentsDirectory('berita/isi')
                ->fileAttachmentsVisibility('public')
                ->fileAttachmentsAcceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->fileAttachmentsMaxSize(2048)
                ->required()
                ->columnSpanFull(),
            PublicImageUpload::make('foto', 'Gambar sampul', 'news'),
            Toggle::make('is_published')->label('Terbit')->default(false)->live(),
            DateTimePicker::make('published_at')->label('Tanggal tayang (WIB)')->timezone(config('filament.admin_timezone'))
                ->default(now())->required(fn (Get $get): bool => (bool) $get('is_published'))->visible(fn (Get $get): bool => (bool) $get('is_published')),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([ImageColumn::make('foto')->label('Gambar')->getStateUsing(fn (Berita $record): string => app(PublicImageUrl::class)->resolve($record->foto))->imageSize(44), TextColumn::make('judul')->searchable()->wrap(),
            TextColumn::make('status')->state(fn (Berita $record): string => $record->published_at === null ? 'Draf' : ($record->published_at->isFuture() ? 'Terjadwal' : 'Terbit'))->badge()->color(fn (string $state): string => match ($state) {
                'Terbit' => 'success','Terjadwal' => 'info',default => 'gray'
            }),
            TextColumn::make('published_at')->label('Tanggal tayang')->dateTime('d M Y H:i', timezone: config('filament.admin_timezone'))->placeholder('-')->sortable(),
        ])->filters([
            DateRangeFilter::make('created_at', 'Tanggal dibuat', withTime: true),
            SelectFilter::make('status')->options(['draf' => 'Draf', 'terjadwal' => 'Terjadwal', 'terbit' => 'Terbit'])
                ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                    'draf' => $query->whereNull('published_at'),
                    'terjadwal' => $query->where('published_at', '>', now()),
                    'terbit' => $query->where('published_at', '<=', now()),
                    default => $query,
                }),
        ])->recordActions([
            EditAction::make()->label('Ubah'),
            ActionGroup::make([DeleteAction::make()->label('Hapus')->authorize(fn (): bool => static::canViewAny())])
                ->icon(Heroicon::OutlinedEllipsisVertical)->tooltip('Aksi lainnya'),
        ])->recordActionsColumnLabel('Aksi')->recordActionsAlignment('end')->defaultSort('id', 'desc')->defaultPaginationPageOption(25)
            ->emptyStateHeading('Belum ada berita pada tab ini')
            ->emptyStateDescription('Coba ubah pencarian atau tab, atau buat berita baru untuk ditampilkan di situs.');
    }

    public static function getPages(): array
    {
        return ['index' => ListBeritas::route('/'), 'create' => CreateBerita::route('/create'), 'edit' => EditBerita::route('/{record}/edit')];
    }
}
