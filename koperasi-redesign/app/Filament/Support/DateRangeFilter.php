<?php

namespace App\Filament\Support;

use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Illuminate\Database\Eloquent\Builder;

final class DateRangeFilter
{
    public static function make(string $column, string $label, bool $withTime = false): Filter
    {
        return Filter::make($column)
            ->label($label)
            ->schema([
                DatePicker::make('dari')->label('Dari')->rules(['date_format:Y-m-d']),
                DatePicker::make('sampai')->label('Sampai')->rules(['date_format:Y-m-d']),
            ])
            ->query(fn (Builder $query, array $data): Builder => self::apply($query, $column, $data, $withTime))
            ->indicateUsing(function (array $data) use ($label): array {
                $indicators = [];
                foreach (['dari', 'sampai'] as $field) {
                    $date = self::validDate($data[$field] ?? null);
                    if ($date !== null) {
                        $indicators[] = Indicator::make("{$label} {$field} {$date}")->removeField($field);
                    }
                }

                return $indicators;
            });
    }

    public static function apply(Builder $query, string $column, array $range, bool $withTime = false): Builder
    {
        $column = $query->qualifyColumn($column);
        $from = self::validDate($range['dari'] ?? null);
        $until = self::validDate($range['sampai'] ?? null);

        if (! $withTime) {
            return $query->when($from, fn (Builder $query, string $date): Builder => $query->whereDate($column, '>=', $date))
                ->when($until, fn (Builder $query, string $date): Builder => $query->whereDate($column, '<=', $date));
        }

        return $query->when($from, fn (Builder $query, string $date): Builder => $query->where($column, '>=', self::startOfDay($date)->setTimezone(config('app.timezone'))))
            ->when($until, fn (Builder $query, string $date): Builder => $query->where($column, '<', self::startOfDay($date)->addDay()->setTimezone(config('app.timezone'))));
    }

    private static function startOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, config('filament.admin_timezone'))->startOfDay();
    }

    private static function validDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $parts)) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }
}
