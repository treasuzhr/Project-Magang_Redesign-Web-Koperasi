<header class="primkop-payroll-loan-header" aria-labelledby="payroll-loan-title">
    <x-filament::link :href="$backUrl" icon="heroicon-o-arrow-left" color="gray">
        Kembali
    </x-filament::link>

    <div class="primkop-payroll-loan-heading">
        <div>
            <h1 id="payroll-loan-title">Detail <span>pinjaman</span></h1>
            <p>{{ $code }}</p>
        </div>

        <x-filament::badge :color="$statusColor">{{ $status }}</x-filament::badge>
    </div>
</header>
