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
            Section::make('Banner beranda')->schema([
                PublicImageUpload::make('hero_image', 'Gambar banner', 'site-content'),
                TextInput::make('hero_eyebrow')->label('Teks pengantar')->required()->maxLength(255),
                TextInput::make('hero_title')->label('Judul')->required()->maxLength(255),
                TextInput::make('hero_title_accent')->label('Baris judul kedua')->maxLength(255)->nullable(),
                Textarea::make('hero_text')->label('Teks')->required()->maxLength(2000)->columnSpanFull(),
                TextInput::make('hero_button_label')->label('Label tombol')->required()->maxLength(100),
                TextInput::make('hero_button_url')->label('Tautan tombol')->required()->rules([$this->safeLinkRule()])->maxLength(2048),
            ])->columns(2),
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

        $newPaths = array_filter([$data['hero_image'] ?? null, $data['about_image'] ?? null]);
        foreach (['hero_image', 'about_image'] as $field) {
            $oldPath = $old?->getAttribute($field);
            if (is_string($oldPath) && $oldPath !== '' && ! in_array($oldPath, $newPaths, true)
                && ! str_starts_with($oldPath, 'assets/') && ! str_starts_with($oldPath, 'images/demo/')) {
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
