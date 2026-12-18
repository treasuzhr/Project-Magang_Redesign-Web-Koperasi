<?php

namespace App\Filament\Resources\ShuPeriodes;

use App\AdminShu;
use App\Filament\Resources\AdminResource;
use App\Models\ShuPeriode;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class ShuPeriodeResource extends AdminResource
{
    protected static ?string $model = ShuPeriode::class;

    protected static ?string $slug = 'shu';

    protected static ?string $modelLabel = 'SHU';

    protected static ?string $pluralModelLabel = 'SHU';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartPie;

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('tahun')->label('Tahun buku')->sortable(),
            TextColumn::make('status')->badge()->formatStateUsing(fn (string $state): string => $state === 'draft' ? 'Draf' : 'Ditetapkan')->color(fn (string $state): string => $state === 'draft' ? 'warning' : 'success'),
            TextColumn::make('shu_bersih')->label('Total SHU')->placeholder('-')->formatStateUsing(fn ($state): string => 'Rp '.number_format((int) $state, 0, ',', '.'))->alignEnd(),
            TextColumn::make('ditetapkan_at')->label('Tanggal penetapan')->dateTime('d M Y H:i', timezone: config('filament.admin_timezone'))->placeholder('-'),
        ])->recordActions([
            Action::make('establish')->label('Tetapkan')->color('success')->requiresConfirmation()
                ->modalHeading(fn (ShuPeriode $record): string => 'Tetapkan SHU tahun '.$record->tahun)
                ->modalDescription(fn (ShuPeriode $record): string => 'Total SHU Rp '.number_format((int) $record->shu_bersih, 0, ',', '.').'. Setelah ditetapkan, data tahun ini akan terlihat oleh anggota dan terkunci.')
                ->visible(fn (ShuPeriode $record): bool => $record->status === 'draft' && $record->shu_bersih !== null && $record->shuAnggotas()->exists())
                ->action(function (ShuPeriode $record): void {
                    try {
                        app(AdminShu::class)->establish($record);
                        Notification::make()->title('SHU berhasil ditetapkan')->success()->send();
                    } catch (ValidationException $exception) {
                        Notification::make()->title('SHU belum dapat ditetapkan')->body(collect($exception->errors())->flatten()->join(' '))->danger()->send();
                    }
                }),
            Action::make('deleteDraft')->label('Hapus periode')->color('danger')->requiresConfirmation()
                ->authorize(fn (?ShuPeriode $record): bool => $record !== null && app(AdminShu::class)->canDeleteDraft($record))
                ->modalHeading(fn (ShuPeriode $record): string => 'Hapus periode SHU tahun '.$record->tahun)
                ->modalDescription(fn (ShuPeriode $record): string => 'Periode tahun '.$record->tahun.' dan '.$record->shuAnggotas()->count().' baris hasil anggota akan terhapus. Tindakan ini tidak dapat dibatalkan.')
                ->modalSubmitActionLabel('Hapus periode')
                ->successNotificationTitle('Periode SHU berhasil dihapus')
                ->successRedirectUrl(fn (): string => static::getUrl('index'))
                ->action(fn (ShuPeriode $record) => app(AdminShu::class)->deleteDraft($record)),
        ])
            ->recordActionsColumnLabel('Aksi')->recordActionsAlignment('end')->defaultSort('tahun', 'desc')->defaultPaginationPageOption(25)
            ->emptyStateHeading('Belum ada periode SHU')
            ->emptyStateDescription('Impor data SHU per anggota untuk membuat periode tahun.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListShuPeriodes::route('/'),
            'import' => Pages\ImportShuAnggota::route('/impor'),
        ];
    }
}
