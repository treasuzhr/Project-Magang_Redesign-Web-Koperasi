<?php

namespace App\Filament\Resources\Pinjamans\RelationManagers;

use App\AdminLoans;
use App\LoanWorkflow;
use App\Models\Angsuran;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

class AngsuransRelationManager extends RelationManager
{
    protected static string $relationship = 'angsurans';

    protected static ?string $title = 'Jadwal angsuran';

    public function isReadOnly(): bool
    {
        return ! LoanWorkflow::canRecordPayment($this->getOwnerRecord(), auth()->user());
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return LoanWorkflow::canView($ownerRecord, auth()->user());
    }

    #[On('loan-updated')]
    public function refreshSchedule(): void
    {
        $this->getOwnerRecord()->refresh();
    }

    public function table(Table $table): Table
    {
        $dateField = fn (): array => [DatePicker::make('tanggal_bayar')->label('Tanggal bayar')->required()->default(today(config('filament.admin_timezone')))->maxDate(today(config('filament.admin_timezone')))->displayFormat('d/m/Y')];

        return $table->columns([
            TextColumn::make('angsuran_ke')->label('Ke'), TextColumn::make('jatuh_tempo')->label('Periode angsuran')->formatStateUsing(fn (mixed $state): string => Carbon::parse($state)->locale('id')->translatedFormat('F Y')),
            TextColumn::make('pokok')->alignEnd()->formatStateUsing(fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.')), TextColumn::make('bunga')->alignEnd()->formatStateUsing(fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.')),
            TextColumn::make('total')->alignEnd()->formatStateUsing(fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.')),
            TextColumn::make('status')->badge()->formatStateUsing(fn (Angsuran $record): string => $record->status === 'lunas' ? 'Lunas' : ($record->jatuh_tempo->lt(today(config('filament.admin_timezone'))->startOfMonth()) ? 'Tunggak' : 'Belum')),
            TextColumn::make('jenis_pembayaran')->label('Jenis pembayaran')->formatStateUsing(fn (string $state): string => AdminLoans::PAYMENT_TYPES[$state] ?? $state)->placeholder('-'),
            TextColumn::make('tanggal_bayar')->label('Tanggal bayar')->formatStateUsing(fn (mixed $state): string => Carbon::parse($state)->locale('id')->translatedFormat('d M Y'))->placeholder('-'),
        ])->defaultPaginationPageOption(25)->emptyStateHeading('Belum ada jadwal angsuran')
            ->emptyStateDescription('Jadwal akan tersedia setelah pengajuan pinjaman disetujui.')
            ->defaultSort('angsuran_ke')->recordActions([
                Action::make('markPaid')->label('Verifikasi angsuran')->schema(fn (Angsuran $record): array => [
                    ...$dateField(),
                    Select::make('jenis_pembayaran')->label('Jenis pembayaran')->required()->default('biasa')->live()
                        ->options(fn (): array => $this->getOwnerRecord()->angsurans()->where('status', '!=', 'lunas')->orderBy('angsuran_ke')->value('id') === $record->id
                            ? AdminLoans::PAYMENT_TYPES : array_intersect_key(AdminLoans::PAYMENT_TYPES, ['biasa' => true])),
                    TextInput::make('pokok_tambahan')->label('Pokok tambahan')->numeric()->minValue(1)
                        ->visible(fn (Get $get): bool => $get('jenis_pembayaran') === 'tenor_maju')
                        ->required(fn (Get $get): bool => $get('jenis_pembayaran') === 'tenor_maju'),
                ])
                    ->visible(fn (Angsuran $record): bool => ! $this->isReadOnly() && $record->status !== 'lunas' && $this->getOwnerRecord()->status === 'berjalan')
                    ->action(function (Angsuran $record, array $data): void {
                        app(AdminLoans::class)->markPaid($this->getOwnerRecord(), [$record->id], $data['tanggal_bayar'], $data['jenis_pembayaran'] ?? 'biasa', $data['pokok_tambahan'] ?? null);
                    })
                    ->after(fn () => $this->dispatch('loan-updated'))->successNotificationTitle('Angsuran ditandai lunas.'),
            ])->toolbarActions([
                BulkAction::make('markPaid')->label('Verifikasi angsuran biasa')->schema($dateField)
                    ->visible(fn (): bool => ! $this->isReadOnly() && $this->getOwnerRecord()->status === 'berjalan')
                    ->action(function (Collection $records, array $data): void {
                        app(AdminLoans::class)->markPaid($this->getOwnerRecord(), $records->modelKeys(), $data['tanggal_bayar']);
                    })
                    ->after(fn () => $this->dispatch('loan-updated'))->deselectRecordsAfterCompletion()->successNotificationTitle('Angsuran terpilih ditandai lunas.'),
            ]);
    }
}
