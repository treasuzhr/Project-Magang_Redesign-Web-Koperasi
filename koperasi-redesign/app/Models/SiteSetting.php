<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'id', 'footer_text', 'footer_address', 'contact_address', 'phone', 'email', 'service_hours', 'map_url',
    'instagram_url', 'facebook_url', 'youtube_url', 'hero_image', 'hero_images', 'hero_eyebrow', 'hero_title', 'hero_title_accent',
    'hero_text', 'hero_button_label', 'hero_button_url', 'about_image', 'about_history', 'about_vision',
    'about_mission', 'home_about_title', 'home_about_accent', 'home_about_text',
])]
class SiteSetting extends Model
{
    protected $table = 'site_settings';

    public $incrementing = false;

    protected $keyType = 'int';

    protected function casts(): array
    {
        return ['hero_images' => 'array'];
    }
}
