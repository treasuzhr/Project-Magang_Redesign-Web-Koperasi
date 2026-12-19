<?php

namespace App\Filament;

use Filament\Livewire\Topbar;
use Illuminate\Contracts\View\View;

class AdminTopbar extends Topbar
{
    public function render(): View
    {
        return view(auth()->user()?->isLoanOfficer()
            ? 'filament.admin.payroll-topbar'
            : 'filament.admin.topbar');
    }
}
