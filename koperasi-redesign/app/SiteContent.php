<?php

namespace App;

use App\Models\SiteSetting;

class SiteContent
{
    public function current(): array
    {
        $values = config('site_content.defaults');
        $record = SiteSetting::query()->find(1);

        if ($record !== null) {
            foreach (array_keys($values) as $key) {
                if ($record->getAttribute($key) !== null) {
                    $values[$key] = $record->getAttribute($key);
                }
            }
        }

        $heroImages = $record?->hero_images;
        if (! is_array($heroImages) || $heroImages === []) {
            $legacyImage = $record?->hero_image;
            $heroImages = filled($legacyImage) ? [$legacyImage] : [$values['hero_image']];
        }
        $values['hero_images'] = $heroImages;

        return $values;
    }

    public static function allowedLink(?string $value): bool
    {
        if ($value === null || trim($value) === '') {
            return true;
        }

        if (preg_match('/^#[A-Za-z][A-Za-z0-9_:.-]*$/', $value) === 1) {
            return true;
        }

        if (preg_match('/[\x00-\x20\\\\]/', $value) === 1
            || preg_match('/^([A-Za-z][A-Za-z0-9+.-]*):(.+)$/D', $value, $matches) !== 1) {
            return false;
        }

        $scheme = strtolower($matches[1]);

        if (in_array($scheme, ['http', 'https'], true)) {
            $parts = parse_url($value);

            return is_array($parts) && isset($parts['host']);
        }

        return in_array($scheme, ['mailto', 'tel'], true);
    }

    public function memberCountLabel(?array $settings = null): string
    {
        $settings ??= $this->current();
        $override = $settings['member_count_override'] ?? null;

        if ($override !== null && $override !== '') {
            return (string) $override;
        }

        $count = AnggotaCount::active();

        if ($count < 10) {
            return (string) $count;
        }

        $roundingUnit = $count >= 50 ? 10 : 5;

        return (string) (intdiv($count, $roundingUnit) * $roundingUnit).'+';
    }
}
