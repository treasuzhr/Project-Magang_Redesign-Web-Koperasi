<?php

namespace App\Filament\Resources\Pinjamans\RelationManagers;

use App\AdminLoans;
use App\LoanWorkflow;
use App\Models\Angsuran;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\RawJs;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->addSelect(['next_unpaid_id' => Angsuran::query()
                ->select('next_installment.id')->whereColumn('next_installment.pinjaman_id', 'angsurans.pinjaman_id')
                ->from('angsurans as next_installment')->where('next_installment.status', '!=', 'lunas')
                ->orderBy('next_installment.angsuran_ke')->limit(1)]))
            ->columns([
                TextColumn::make('angsuran_ke')->label('Angsuran ke'), TextColumn::make('jatuh_tempo')->label('Periode angsuran')->formatStateUsing(fn (mixed $state): string => Carbon::parse($state)->locale('id')->translatedFormat('F Y')),
                TextColumn::make('pokok')->alignEnd()->formatStateUsing(fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.')), TextColumn::make('bunga')->label('Jasa')->alignEnd()->formatStateUsing(fn (mixed $state): string => 'Rp '.number_format((float) $state, 0, ',', '.')),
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
                    ->schema(fn (Angsuran $record): array => $this->paymentFields($record))
                    ->visible(fn (Angsuran $record): bool => ! $this->isReadOnly()
                        && $record->id === (int) $record->next_unpaid_id && $this->getOwnerRecord()->status === 'berjalan')
                    ->action(function (Angsuran $record, array $data): void {
                        app(AdminLoans::class)->markPaid($this->getOwnerRecord(), [$record->id], $data['tanggal_bayar'], $data['jenis_pembayaran'] ?? 'biasa', $data['pokok_tambahan'] ?? null);
                    })
                    ->after(fn () => $this->dispatch('loan-updated'))->successNotificationTitle('Angsuran ditandai terbayar.'),
            ]);
    }

    private function paymentFields(Angsuran $record): array
    {
        return [
            View::make('filament.admin.loan-payment-scheduled')->key('scheduledPayment')
                ->viewData(function (Get $get) use ($record): array {
                    $type = $get->string('jenis_pembayaran');
                    $preview = in_array($type, ['lunas_sekaligus', 'tenor_maju'], true)
                        ? $this->paymentPreview($record->id, $get)
                        : null;

                    return [
                        'installment' => $record,
                        'term' => $this->getOwnerRecord()->tenor_bulan,
                        'payoff' => $type === 'lunas_sekaligus' ? $preview : null,
                        'scheduledPlan' => $type === 'tenor_maju' ? $preview['plan'] : null,
                    ];
                }),
            DatePicker::make('tanggal_bayar')->label('Tanggal pembayaran')->required()
                ->default(fn (): string => today(config('filament.admin_timezone'))->toDateString())
                ->maxDate(fn (): string => today(config('filament.admin_timezone'))->toDateString())
                ->native(false)->locale('id')->format('Y-m-d')->displayFormat('d M Y')->live(),
            Select::make('jenis_pembayaran')->label('Jenis pembayaran')->required()->default('biasa')->live()
                ->helperText(fn (Get $get): ?string => match ($get('jenis_pembayaran')) {
                    'biasa' => 'Sesuai jadwal. Tenor berkurang 1 bulan.',
                    'lunas_sekaligus' => 'Sisa pokok + jasa bulan berjalan. Pinjaman menjadi Lunas.',
                    'tenor_maju' => 'Angsuran bulan ini ditambah pembayaran pokok. Jadwal menjadi lebih pendek.',
                    default => null,
                })
                ->options(AdminLoans::PAYMENT_TYPES),
            TextInput::make('pokok_tambahan')->label('Tambahan pokok')->prefix('Rp')->inputMode('numeric')
                ->default(0)
                ->helperText('Dibayar di luar angsuran bulan ini. Mengurangi sisa pokok dan memperpendek jadwal.')
                ->mask(RawJs::make('$money($input, ",", ".", 0)'))
                ->stripCharacters('.')->rules(['integer', 'min:1'])->live(debounce: 300)
                ->visible(fn (Get $get): bool => $get('jenis_pembayaran') === 'tenor_maju')
                ->required(fn (Get $get): bool => $get('jenis_pembayaran') === 'tenor_maju'),
            View::make('filament.admin.loan-payment-preview')->key('paymentPreview')
                ->viewData(fn (Get $get): array => $this->paymentPreview($record->id, $get)),
        ];
    }

    private function paymentModalDescription(): string
    {
        $loan = $this->getOwnerRecord();
        $balance = app(AdminLoans::class)->paymentBalance($loan);

        return 'Anggota: '.$loan->anggota->nama.' · Kode pinjaman: '.$loan->kode.' · Sisa pokok saat ini: Rp '.number_format($balance, 0, ',', '.');
    }

    private function paymentPreview(int $installment, Get $get): array
    {
        $type = $get->string('jenis_pembayaran');
        $extra = $type === 'tenor_maju' ? $get('pokok_tambahan') : null;
        try {
            $plan = app(AdminLoans::class)->previewPayment(
                $this->getOwnerRecord(), $installment, $get->string('tanggal_bayar'), $type, $extra, allowZeroExtra: true,
            );

            return ['type' => $type, 'plan' => $plan, 'error' => null];
        } catch (ValidationException $exception) {
            return ['type' => $type, 'plan' => null, 'error' => $exception->validator->errors()->first()];
        }
    }
}
