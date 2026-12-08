<?php

namespace App\Filament\Pages;

use App\Filament\Support\PublicImageUpload;
use App\Models\SiteSetting;
use App\SiteContent;
use BackedEnum;
use Closure;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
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
            Section::make('Kontak dan footer')->schema([
                Textarea::make('footer_text')->label('Teks footer')->rows(3)->required()->maxLength(2000),
                Textarea::make('footer_address')->label('Alamat footer')->rows(3)->required()->maxLength(2000),
                Textarea::make('contact_address')->label('Alamat halaman kontak')->rows(3)->required()->maxLength(2000),
                TextInput::make('phone')->label('Telepon')->maxLength(100)->nullable(),
                TextInput::make('email')->label('Email')->email()->maxLength(255)->nullable(),
                TextInput::make('service_hours')->label('Jam layanan')->maxLength(255)->nullable(),
                TextInput::make('map_url')->label('Tautan peta')->rules([$this->safeLinkRule()])->maxLength(2048)->nullable(),
                TextInput::make('instagram_url')->label('Tautan Instagram')->rules([$this->safeLinkRule()])->maxLength(2048)->nullable(),
                TextInput::make('facebook_url')->label('Tautan Facebook')->rules([$this->safeLinkRule()])->maxLength(2048)->nullable(),
                TextInput::make('youtube_url')->label('Tautan YouTube')->rules([$this->safeLinkRule()])->maxLength(2048)->nullable(),
            ])->columns(2),
            Section::make('Banner beranda')
                ->description('Disarankan gambar lanskap 1920 × 1080 piksel (rasio 16:9). Maksimal 5 gambar, masing-masing 2 MB.')
                ->schema([
                    PublicImageUpload::make('hero_images', 'Gambar banner', 'site-content')
                        ->multiple()
                        ->reorderable()
                        ->minFiles(1)
                        ->maxFiles(5)
                        ->helperText('Urutkan dengan menyeret gambar. Format JPG, PNG, atau WebP.'),
                ]),
            Section::make('Tentang')->schema([
                PublicImageUpload::make('about_image', 'Gambar tentang', 'site-content'),
                Textarea::make('about_history')->label('Sejarah')->rows(5)->maxLength(10000)->nullable(),
                Textarea::make('about_vision')->label('Visi')->rows(3)->maxLength(5000)->nullable(),
                Textarea::make('about_mission')->label('Misi')->rows(5)->maxLength(5000)->nullable(),
                TextInput::make('home_about_title')->label('Judul ringkasan di beranda')->required()->maxLength(255),
                TextInput::make('home_about_accent')->label('Baris aksen')->required()->maxLength(255),
                Textarea::make('home_about_text')->label('Ringkasan di beranda')->rows(4)->required()->maxLength(3000)->columnSpanFull(),
            ])->columns(2),
            Section::make('Statistik beranda')->schema([
                TextInput::make('member_count_override')->label('Jumlah anggota yang ditampilkan (kosongkan untuk otomatis)')
                    ->numeric()->integer()->minValue(0)->maxValue(10000000)->nullable()
                    ->helperText('Kosongkan agar jumlah anggota aktif dihitung otomatis.'),
            ]),
        ])->statePath('data');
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
