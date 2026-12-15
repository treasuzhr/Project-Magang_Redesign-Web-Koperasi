<?php

namespace App\Filament\Concerns;

trait RefreshesAdminQueueTable
{
    public function refreshAdminQueue(): void
    {
        // Livewire re-renders with the existing filters, search, tab, and paginator.
    }
}
