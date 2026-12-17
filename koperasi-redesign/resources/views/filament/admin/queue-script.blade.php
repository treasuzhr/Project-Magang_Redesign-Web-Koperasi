<div
    hidden
    id="admin-queue-config"
    data-echo="{{ json_encode(config('filament.broadcasting.echo'), JSON_THROW_ON_ERROR) }}"
    data-login-url="{{ route('login', absolute: false) }}"
    data-request-debug="{{ config('app.debug') ? '1' : '0' }}"
    data-session-url="{{ route('admin.queue.session', absolute: false) }}"
    data-orders-url="{{ \App\Filament\Resources\Pesanans\PesananResource::getUrl('index', ['tab' => 'baru']) }}"
    data-withdrawals-url="{{ \App\Filament\Resources\PengajuanTariks\PengajuanTarikResource::getUrl('index', ['tab' => 'menunggu']) }}"
    data-loans-url="{{ \App\Filament\Resources\Pinjamans\PinjamanResource::getUrl('index', ['tab' => 'diajukan']) }}"
></div>
<div id="admin-queue-notices" role="status" aria-live="polite" class="primkop-queue-notices"></div>
<template id="admin-queue-notice">
    <div class="primkop-queue-notice">
        <span data-admin-queue-label></span>
        <span data-admin-queue-links></span>
        <button type="button" class="primkop-queue-notice-close" data-admin-queue-close aria-label="Tutup notifikasi">×</button>
    </div>
</template>
@vite('resources/js/filament/admin-queue.js')
