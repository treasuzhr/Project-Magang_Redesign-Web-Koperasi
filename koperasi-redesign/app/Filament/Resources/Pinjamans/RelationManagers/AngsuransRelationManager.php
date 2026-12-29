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
use Filament\Schemas\Components\View;
use Filament\Support\RawJs;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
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
        $dateField = fn (): array => [DatePicker::make('tanggal_bayar')->label('Tanggal pembayaran')->required()
            ->default(fn (): string => today(config('filament.admin_timezone'))->toDateString())
            ->maxDate(fn (): string => today(config('filament.admin_timezone'))->toDateString())
            ->native(false)->locale('id')->format('Y-m-d')->displayFormat('d M Y')->live()];

        return $table->columns([
            TextColumn::make('angsuran_ke')->label('Angsuran ke'), TextColumn::make('jatuh_tempo')->label('Periode angsuran')->formatStateUsing(fn (mixed $state): string => Carbon::parse($state)->locale('id')->translatedFormat('F Y')),
            TextColumn::make('pokok')->alignEnd()->formatStateUsing(fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.')), TextColumn::make('bunga')->alignEnd()->formatStateUsing(fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.')),
            TextColumn::make('total')->alignEnd()->formatStateUsing(fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.')),
            TextColumn::make('status')->badge()->formatStateUsing(fn (Angsuran $record): string => $record->statusLabel()),
            TextColumn::make('jenis_pembayaran')->label('Jenis pembayaran')->formatStateUsing(fn (string $state): string => AdminLoans::PAYMENT_TYPES[$state] ?? $state)->placeholder('-'),
            TextColumn::make('tanggal_bayar')->label('Tanggal pembayaran')->formatStateUsing(fn (mixed $state): string => Carbon::parse($state)->locale('id')->translatedFormat('d M Y'))->placeholder('-'),
        ])->defaultPaginationPageOption(25)->emptyStateHeading('Belum ada jadwal angsuran')
            ->emptyStateDescription('Jadwal tersedia setelah tanggal pencairan dicatat.')
            ->defaultSort('angsuran_ke')->recordActions([
                Action::make('markPaid')->label('Catat pembayaran')
                    ->modalDescription(fn (): string => $this->paymentModalDescription())
                    ->modalSubmitActionLabel('Catat pembayaran')
                    ->schema(fn (Angsuran $record): array => [
                        View::make('filament.admin.loan-payment-scheduled')->key('scheduledPayment')
                            ->viewData(fn (Get $get): array => [
                                'installment' => $record,
                                'term' => $this->getOwnerRecord()->tenor_bulan,
                                'payoff' => $get->string('jenis_pembayaran') === 'lunas_sekaligus'
                                    ? $this->paymentPreview($record, $get) : null,
                            ]),
                        ...$dateField(),
                        Select::make('jenis_pembayaran')->label('Jenis pembayaran')->required()->default('biasa')->live()
                            ->helperText(fn (Get $get): ?string => match ($get('jenis_pembayaran')) {
                                'biasa' => 'Sesuai jadwal. Tenor berkurang 1 bulan.',
                                'lunas_sekaligus' => 'Sisa pokok + jasa bulan berjalan. Pinjaman menjadi Lunas.',
                                'tenor_maju' => 'Angsuran bulan ini ditambah pembayaran pokok. Jadwal menjadi lebih pendek.',
                                default => null,
                            })
                            ->options(fn (): array => $this->getOwnerRecord()->angsurans()->where('status', '!=', 'lunas')->orderBy('angsuran_ke')->value('id') === $record->id
                                ? AdminLoans::PAYMENT_TYPES : array_intersect_key(AdminLoans::PAYMENT_TYPES, ['biasa' => true])),
                        TextInput::make('pokok_tambahan')->label('Tambahan pokok')->prefix('Rp')->inputMode('numeric')
                            ->default(0)
                            ->helperText('Dibayar di luar angsuran bulan ini. Mengurangi sisa pokok dan memperpendek jadwal.')
                            ->mask(RawJs::make('$money($input, ",", ".", 0)'))
                            ->stripCharacters('.')->rules(['integer', 'min:1'])->live(debounce: 300)
                            ->visible(fn (Get $get): bool => $get('jenis_pembayaran') === 'tenor_maju')
                            ->required(fn (Get $get): bool => $get('jenis_pembayaran') === 'tenor_maju'),
                        View::make('filament.admin.loan-payment-preview')->key('paymentPreview')
                            ->viewData(fn (Get $get): array => $this->paymentPreview($record, $get)),
                    ])
                    ->visible(fn (Angsuran $record): bool => ! $this->isReadOnly() && $record->status !== 'lunas' && $this->getOwnerRecord()->status === 'berjalan')
                    ->action(function (Angsuran $record, array $data): void {
                        app(AdminLoans::class)->markPaid($this->getOwnerRecord(), [$record->id], $data['tanggal_bayar'], $data['jenis_pembayaran'] ?? 'biasa', $data['pokok_tambahan'] ?? null);
                    })
                    ->after(fn () => $this->dispatch('loan-updated'))->successNotificationTitle('Angsuran ditandai terbayar.'),
            ])->toolbarActions([
                BulkAction::make('markPaid')->label('Catat pembayaran angsuran terpilih')
                    ->modalDescription('Catat pembayaran bulanan untuk angsuran yang dipilih.')
                    ->modalSubmitActionLabel('Catat pembayaran')->schema($dateField)
                    ->visible(fn (): bool => ! $this->isReadOnly() && $this->getOwnerRecord()->status === 'berjalan')
                    ->action(function (Collection $records, array $data): void {
                        app(AdminLoans::class)->markPaid($this->getOwnerRecord(), $records->modelKeys(), $data['tanggal_bayar']);
                    })
                    ->after(fn () => $this->dispatch('loan-updated'))->deselectRecordsAfterCompletion()->successNotificationTitle('Angsuran terpilih ditandai terbayar.'),
            ]);
    }

    private function paymentModalDescription(): string
    {
        $loan = $this->getOwnerRecord();
        $balance = app(AdminLoans::class)->paymentBalance($loan);

        return 'Anggota: '.$loan->anggota->nama.' · Kode pinjaman: '.$loan->kode.' · Sisa pokok saat ini: Rp '.number_format($balance, 0, ',', '.');
    }

    private function paymentPreview(Angsuran $record, Get $get): array
    {
        $type = $get->string('jenis_pembayaran');
        $extra = $type === 'tenor_maju' ? $get('pokok_tambahan') : null;
        // At zero, preview the scheduled payment. Recording additional principal still requires a positive amount.
        $previewType = in_array($extra, [0, '0'], true) ? 'biasa' : $type;

        try {
            $plan = app(AdminLoans::class)->previewPayment($this->getOwnerRecord(), $record->id, $get->string('tanggal_bayar'), $previewType, $previewType === 'tenor_maju' ? $extra : null);

            return ['type' => $type, 'plan' => $plan, 'error' => null];
        } catch (ValidationException $exception) {
            return ['type' => $type, 'plan' => null, 'error' => $exception->validator->errors()->first()];
        }
    }
}
