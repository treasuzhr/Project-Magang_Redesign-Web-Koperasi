@php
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

        <x-filament-panels::user-menu :position="UserMenuPosition::Topbar" />

        {{ FilamentView::renderHook(PanelsRenderHook::TOPBAR_END) }}
    </nav>

    <x-filament-actions::modals />
</div>
