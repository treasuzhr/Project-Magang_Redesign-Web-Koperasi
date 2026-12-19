<?php

namespace App\Filament\Resources\Pinjamans\Pages;

use App\Filament\Resources\Pinjamans\PinjamanResource;
use App\LoanWorkflow;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\On;

class ViewPinjaman extends ViewRecord
{
    protected static string $resource = PinjamanResource::class;

    public function getHeading(): HtmlString
    {
        return new HtmlString('Detail <span class="primkop-loan-heading-accent">pinjaman</span>');
    }

    public function getSubheading(): string
    {
        return $this->getRecord()->kode;
    }

    public function getHeader(): ?View
    {
        if (! $this->usesOfficerDetailLayout()) {
            return parent::getHeader();
        }

        return view('filament.admin.payroll-loan-header', [
            'code' => $this->getRecord()->kode,
            'status' => LoanWorkflow::label($this->getRecord()),
            'backUrl' => PinjamanResource::getUrl('index'),
        ]);
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        if (! $this->usesOfficerDetailLayout()) {
            return parent::content($schema);
        }

        return $schema->record($this->getRecord())->components([
            $this->getInfolistContentComponent(),
            Actions::make($this->loanWorkflowActions())
                ->key('payrollReview')
                ->label('Pemeriksaan pengajuan')
                ->extraAttributes(['class' => 'primkop-payroll-loan-review']),
            $this->getRelationManagersContentComponent(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        if ($this->usesOfficerDetailLayout()) {
            return [];
        }

        return [
            Action::make('backToLoans')->label('Kembali')->icon(Heroicon::OutlinedArrowLeft)->color('gray')->outlined()
                ->url(fn (): string => PinjamanResource::getUrl('index')),
            ...$this->loanWorkflowActions(),
        ];
    }

    private function usesOfficerDetailLayout(): bool
    {
        return auth()->user()?->isLoanOfficer() ?? false;
    }

    private function loanWorkflowActions(): array
    {
        return array_map(fn (Action $action): Action => $action->after(fn () => $this->dispatch('loan-updated')), PinjamanResource::workflowActions());
    }

    #[On('loan-updated')]
    public function refreshLoan(): void
    {
        $this->getRecord()->refresh();
    }
}
