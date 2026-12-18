<?php

namespace App\Filament\Resources\Anggotas\RelationManagers;

use App\Filament\Resources\SimpananTransaksis\SimpananTransaksiResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SimpananTransaksisRelationManager extends RelationManager
{
    protected static string $relationship = 'simpananTransaksis';

    protected static ?string $title = 'Riwayat transaksi simpanan';

    public function isReadOnly(): bool
    {
        return true;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public function table(Table $table): Table
    {
        $columns = array_values(array_filter(
            SimpananTransaksiResource::columns(),
            fn (TextColumn $column): bool => ! in_array($column->getName(), ['anggota.nama', 'anggota.user.nip'], true),
        ));

        return $table->columns($columns)->recordActions([])->toolbarActions([])->defaultSort('tanggal', 'desc')->defaultPaginationPageOption(25)
            ->emptyStateHeading('Belum ada transaksi simpanan')
            ->emptyStateDescription('Transaksi simpanan anggota akan muncul di sini setelah dicatat.');
    }
}
