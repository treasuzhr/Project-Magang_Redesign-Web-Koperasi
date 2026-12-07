<?php

namespace App\Filament\Resources\Penguruses\Pages;

use App\Filament\Resources\Penguruses\PengurusResource;
use App\Models\Pengurus;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\DB;

class ListPenguruses extends ListRecords
{
    protected static string $resource = PengurusResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah pengurus'),
            Action::make('archivePeriod')->label('Arsipkan periode')->color('gray')
                ->schema([
                    Select::make('periode')->label('Periode')->options(fn (): array => Pengurus::query()->distinct()->orderByDesc('periode')->pluck('periode', 'periode')->all())->required(),
                ])
                ->action(function (array $data): void {
                    DB::transaction(fn () => Pengurus::query()->where('periode', $data['periode'])->update(['aktif' => false]));
                    Notification::make()->title('Periode pengurus diarsipkan.')->success()->send();
                }),
        ];
    }
}
