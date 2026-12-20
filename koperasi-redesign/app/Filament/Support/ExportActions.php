<?php

namespace App\Filament\Support;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Livewire\Component;

class ExportActions
{
    public static function make(string $route, Closure $filters): ActionGroup
    {
        return ActionGroup::make([
            Action::make('export')->label('Excel (.xlsx)')
                ->url(fn (Component $livewire): string => route($route, array_filter($filters($livewire)))),
            Action::make('exportCsv')->label('CSV')
                ->url(fn (Component $livewire): string => route($route, ['format' => 'csv'] + array_filter($filters($livewire)))),
            Action::make('exportPrint')->label('Cetak / Simpan PDF')
                ->url(fn (Component $livewire): string => route($route, ['format' => 'print'] + array_filter($filters($livewire))), shouldOpenInNewTab: true),
        ])->button()->label('Ekspor')->color('gray');
    }
}
