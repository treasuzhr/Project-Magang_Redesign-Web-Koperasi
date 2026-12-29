<?php

namespace App\Filament\Resources\Pinjamans\Pages;

use App\Filament\Concerns\HasResourceBackAction;
use App\Filament\Resources\Pinjamans\PinjamanResource;
use App\LoanWorkflow;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\On;

class ViewPinjaman extends ViewRecord
{
    use HasResourceBackAction;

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
            'status' => LoanWorkflow::panelLabel($this->getRecord()),
            'statusColor' => LoanWorkflow::panelColor($this->getRecord()->status),
            'backUrl' => $this->resourceBackUrl ?? PinjamanResource::getUrl('index'),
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
            $this->resourceBackAction(),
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
