@php
    use App\Filament\Pages\MonitoringKetua;
    use App\Filament\Pages\MonitoringMart;
    use App\Filament\Resources\PengajuanTariks\PengajuanTarikResource;
    use App\Filament\Resources\Pinjamans\PinjamanResource;
    use App\Filament\Resources\SimpananTransaksis\SimpananTransaksiResource;
    use App\Models\PinjamanJenis;
    use Filament\Enums\UserMenuPosition;
    use Filament\Support\Facades\FilamentView;
    use Filament\View\PanelsRenderHook;
@endphp

<div class="fi-topbar-ctn primkop-payroll-topbar">
    <nav class="primkop-payroll-nav" aria-label="{{ filament()->getBrandName() }}">
        {{ FilamentView::renderHook(PanelsRenderHook::TOPBAR_START) }}

        <a href="{{ filament()->getHomeUrl() }}" class="primkop-payroll-brand">
            @include('filament.admin.brand')
        </a>

        @if (auth()->user()?->isSavingsUnitHead())
            <div class="order-last flex w-full flex-wrap items-center gap-2 sm:order-none sm:w-auto">
                @foreach ([PinjamanResource::class => 'Pinjaman', SimpananTransaksiResource::class => 'Simpanan', PengajuanTarikResource::class => 'Pengajuan Tarik'] as $resource => $label)
                    @php($active = request()->routeIs($resource::getRouteBaseName().'.*'))
                    <x-filament::button tag="a" :color="$active ? 'primary' : 'gray'" :href="$resource::getUrl('index')" :aria-current="$active ? 'page' : null">
                        {{ $label }}
                    </x-filament::button>
                @endforeach
            </div>
        @endif

        @if (auth()->user()?->isStoreUnitHead())
            <div class="order-last flex w-full flex-wrap items-center gap-2 sm:order-none sm:w-auto">
                @php($monitoring = request()->routeIs('filament.admin.pages.monitoring-mart'))
                @php($loans = request()->routeIs(PinjamanResource::getRouteBaseName().'.*'))
                <x-filament::button tag="a" :color="$loans ? 'primary' : 'gray'" :href="PinjamanResource::getUrl('index')" :aria-current="$loans ? 'page' : null">
                    Pinjaman
                </x-filament::button>
                <x-filament::button tag="a" :color="$monitoring ? 'primary' : 'gray'" :href="MonitoringMart::getUrl()" :aria-current="$monitoring ? 'page' : null">
                    Monitoring Mart
                </x-filament::button>
            </div>
        @endif

        @if (MonitoringKetua::canAccess())
            <div class="order-last flex w-full flex-wrap items-center gap-2 sm:order-none sm:w-auto">
                @php($monitoring = request()->routeIs('filament.admin.pages.monitoring-ketua'))
                @php($approvals = request()->routeIs(PinjamanResource::getRouteBaseName().'.*'))
                <x-filament::button tag="a" :color="$monitoring ? 'primary' : 'gray'" :href="MonitoringKetua::getUrl()" :aria-current="$monitoring ? 'page' : null">
                    Monitoring
                </x-filament::button>
                <x-filament::button tag="a" :color="$approvals ? 'primary' : 'gray'" :href="PinjamanResource::getUrl('index')" :aria-current="$approvals ? 'page' : null">
                    Persetujuan {{ PinjamanJenis::UNIT_LABELS[PinjamanJenis::USP_KHUSUS] }}
                </x-filament::button>
            </div>
        @endif

        <x-filament-panels::user-menu :position="UserMenuPosition::Topbar" />

        {{ FilamentView::renderHook(PanelsRenderHook::TOPBAR_END) }}
    </nav>

    <x-filament-actions::modals />
</div>
