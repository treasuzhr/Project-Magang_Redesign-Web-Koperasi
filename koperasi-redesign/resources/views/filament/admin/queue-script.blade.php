<div
    hidden
    id="admin-queue-config"
    data-echo="{{ json_encode(config('filament.broadcasting.echo'), JSON_THROW_ON_ERROR) }}"
    data-session-url="{{ route('admin.queue.session', absolute: false) }}"
    data-orders-url="{{ \App\Filament\Resources\Pesanans\PesananResource::getUrl('index') }}"
    data-withdrawals-url="{{ \App\Filament\Resources\PengajuanTariks\PengajuanTarikResource::getUrl('index') }}"
    data-loans-url="{{ \App\Filament\Resources\Pinjamans\PinjamanResource::getUrl('index') }}"
></div>
<div id="admin-queue-notices" role="status" aria-live="polite" class="primkop-queue-notices"></div>
<template id="admin-queue-notice">
    <a class="primkop-queue-notice">
        <span data-admin-queue-label></span>
        <span class="primkop-queue-notice-link">Lihat daftar</span>
    </a>
</template>
@vite('resources/js/filament/admin-queue.js')
