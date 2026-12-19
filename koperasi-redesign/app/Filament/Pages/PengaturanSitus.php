<?php

namespace App\Filament\Pages;

use App\Filament\Support\PublicImageUpload;
use App\Models\SiteSetting;
use App\SiteContent;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ClosureValidationRule;

/** @property-read Schema $form */
class PengaturanSitus extends Page
{
    protected static ?string $title = 'Pengaturan Situs';

    protected static ?string $slug = 'pengaturan-situs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected string $view = 'filament.pages.pengaturan-situs';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill(app(SiteContent::class)->current());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Pengaturan situs')->contained(false)->extraAttributes(['class' => 'site-settings-tabs'])->tabs([
                Tab::make('Kontak dan footer')->icon(Heroicon::OutlinedIdentification)->columns(['default' => 1, 'lg' => 2])->schema([
                    Section::make('Informasi kontak')->schema([
                        Textarea::make('contact_address')->label('Alamat halaman kontak')->rows(3)->required()->maxLength(2000)->columnSpanFull(),
                        TextInput::make('phone')->label('Telepon')->maxLength(100)->nullable(),
                        TextInput::make('email')->label('Email')->email()->maxLength(255)->nullable()
                            ->helperText('Kosongkan jika email tidak ingin ditampilkan di footer atau kontak.'),
                        TextInput::make('service_hours')->label('Jam layanan')->maxLength(255)->nullable(),
                        TextInput::make('map_url')->label('Tautan peta')->rules([$this->safeLinkRule()])->maxLength(2048)->nullable(),
                    ])->columns(['default' => 1, 'sm' => 2]),
                    Section::make('Footer')->schema([
                        Textarea::make('footer_text')->label('Teks footer')->rows(3)->required()->maxLength(2000),
                        Textarea::make('footer_address')->label('Alamat footer')->rows(3)->required()->maxLength(2000),
                    ]),
                    Section::make('Media sosial')
                        ->description('Kosongkan tautan yang tidak ingin ditampilkan.')
                        ->schema([
                            TextInput::make('instagram_url')->label('Instagram')->rules([$this->safeLinkRule()])->maxLength(2048)->nullable(),
                            TextInput::make('facebook_url')->label('Facebook')->rules([$this->safeLinkRule()])->maxLength(2048)->nullable(),
                            TextInput::make('youtube_url')->label('YouTube')->rules([$this->safeLinkRule()])->maxLength(2048)->nullable(),
                        ])->columns(['default' => 1, 'md' => 3])->columnSpanFull(),
                ]),
                Tab::make('Banner beranda')->icon(Heroicon::OutlinedPhoto)->schema([
                    Section::make('Gambar banner')
                        ->description('Disarankan gambar lanskap 1920 × 1080 piksel (rasio 16:9). Maksimal 5 gambar, masing-masing 2 MB.')
                        ->schema([
                            PublicImageUpload::make('hero_images', 'Gambar banner', 'site-content')
                                ->hiddenLabel()
                                ->multiple()
                                ->appendFiles()
                                ->maxParallelUploads(1)
                                ->reorderable()
                                ->extraAttributes(['class' => 'banner-image-order'])
                                ->panelLayout('grid')
                                ->imagePreviewHeight('130')
                                ->minFiles(1)
                                ->maxFiles(5)
                                ->helperText('Gambar nomor 1 tampil pertama di Beranda. Foto baru masuk di urutan terakhir. Setelah unggahan selesai, seret foto untuk mengubah urutannya. Format JPG, PNG, atau WebP.'),
                        ]),
                ]),
                Tab::make('Tentang')->icon(Heroicon::OutlinedInformationCircle)->schema([
                    Section::make('Halaman Tentang')->schema([
                        PublicImageUpload::make('about_image', 'Gambar tentang', 'site-content')
                            ->panelLayout('grid')
                            ->imagePreviewHeight('160'),
                        Textarea::make('about_history')->label('Sejarah')->rows(5)->maxLength(10000)->nullable(),
                        Textarea::make('about_vision')->label('Visi')->rows(3)->maxLength(5000)->nullable()
                            ->helperText('Kosongkan untuk menyembunyikan bagian ini di halaman Tentang.'),
                        Textarea::make('about_mission')->label('Misi')->rows(5)->maxLength(5000)->nullable()
                            ->helperText('Kosongkan untuk menyembunyikan bagian ini di halaman Tentang.'),
                    ])->columns(['default' => 1, 'md' => 2]),
                    Section::make('Ringkasan di beranda')->schema([
                        TextInput::make('home_about_title')->label('Judul ringkasan di beranda')
                            ->placeholder('Contoh: Mengenal koperasi')
                            ->required()->maxLength(255),
                        TextInput::make('home_about_accent')->label('Baris aksen')
                            ->helperText('Lanjutan judul di beranda, tampil berwarna hijau.')
                            ->placeholder('Contoh: yang melayani anggota')
                            ->required()->maxLength(255),
                        Textarea::make('home_about_text')->label('Ringkasan di beranda')->rows(4)->required()->maxLength(3000)->columnSpanFull(),
                    ])->columns(['default' => 1, 'md' => 2]),
                ]),
            ]),
        ])->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveSettings')
                ->label('Simpan pengaturan')
                ->submit('save')
                ->formId('site-settings-form'),
        ];
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        $old = SiteSetting::query()->find(1);
        DB::transaction(function () use ($data): void {
            SiteSetting::query()->updateOrCreate(['id' => 1], $data);
        });

        $newPaths = array_filter([
            ...($data['hero_images'] ?? []),
            $data['about_image'] ?? null,
        ]);
        $oldHeroImages = is_array($old?->hero_images) ? $old->hero_images : [];
        $oldPaths = array_unique([
            ...$oldHeroImages,
            $old?->hero_image,
            $old?->about_image,
        ]);
        foreach ($oldPaths as $oldPath) {
            if (is_string($oldPath) && str_starts_with($oldPath, 'site-content/')
                && ! in_array($oldPath, $newPaths, true)) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        $this->form->fill($data);
        Notification::make()->title('Pengaturan situs disimpan.')->success()->send();
    }

    private function safeLinkRule(): ClosureValidationRule
    {
        return new ClosureValidationRule(static function (string $attribute, mixed $value, Closure $fail): void {
            if (filled($value) && ! SiteContent::allowedLink((string) $value)) {
                $fail('Tautan hanya boleh menggunakan skema http, https, mailto, atau tel.');
            }
        });
    }
}
