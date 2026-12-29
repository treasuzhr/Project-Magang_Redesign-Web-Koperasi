<?php

namespace App\Providers\Filament;

use App\Filament\AdminTopbar;
use App\Filament\Pages\AkunSaya;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\MonitoringKetua;
use App\Filament\Pages\MonitoringMart;
use App\Filament\Pages\PengaturanSitus;
use App\Filament\Resources\AkunPetugas\AkunPetugasResource;
use App\Filament\Resources\Anggotas\AnggotaResource;
use App\Filament\Resources\Beritas\BeritaResource;
use App\Filament\Resources\Beritas\Pages\ListBeritas;
use App\Filament\Resources\Dokumens\DokumenResource;
use App\Filament\Resources\Dokumens\Pages\ListDokumens;
use App\Filament\Resources\Kategoris\KategoriResource;
use App\Filament\Resources\PengajuanTariks\Pages\ListPengajuanTariks;
use App\Filament\Resources\PengajuanTariks\PengajuanTarikResource;
use App\Filament\Resources\Penguruses\PengurusResource;
use App\Filament\Resources\Pesanans\Pages\ListPesanans;
use App\Filament\Resources\Pesanans\PesananResource;
use App\Filament\Resources\Pinjamans\Pages\ListPinjamans;
use App\Filament\Resources\Pinjamans\PinjamanResource;
use App\Filament\Resources\Produks\Pages\ListProduks;
use App\Filament\Resources\Produks\ProdukResource;
use App\Filament\Resources\ShuPeriodes\ShuPeriodeResource;
use App\Filament\Resources\SimpananTransaksis\Pages\ListSimpananTransaksis;
use App\Filament\Resources\SimpananTransaksis\SimpananTransaksiResource;
use App\Filament\Widgets\AdminStats;
use App\Http\Middleware\EnforceSessionLifetime;
use App\Http\Middleware\PreventPrivatePageCaching;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\SetAdminLocale;
use App\Http\Responses\AdminLogoutResponse;
use App\LoanWorkflow;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Filament\Enums\UserMenuPosition;
use Filament\Forms\Components\DateTimePicker;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function register(): void
    {
        parent::register();
        $this->app->bind(LogoutResponse::class, AdminLogoutResponse::class);
    }

    public function boot(): void
    {
        DateTimePicker::configureUsing(function (DateTimePicker $picker): void {
            $picker->suffixAction(
                Action::make('openCalendar')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->label(fn (): string => 'Buka kalender untuk '.$picker->getLabel())
                    ->color('gray')
                    ->visible(fn (): bool => $picker->hasDate() && ! $picker->isNative() && ! $picker->isDisabled() && ! $picker->isReadOnly())
                    ->alpineClickHandler(<<<'JS'
                        $event.stopPropagation()
                        const trigger = $el.closest('.fi-fo-date-time-picker')?.querySelector('.fi-fo-date-time-picker-trigger')
                        if (trigger && trigger.getAttribute('aria-expanded') !== 'true') {
                            trigger.focus()
                            trigger.click()
                        }
                        JS),
                isInline: fn (): bool => ! $picker->isNative(),
            );
        });
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName(function (): string {
                $user = auth()->user();

                return match ($user?->role) {
                    'juru_bayar' => 'Primkop Juru Bayar',
                    'admin_market' => 'Primkop Admin Toko',
                    'kepala_unit' => 'Primkop '.User::STAFF_ROLE_LABELS[$user->role].($user->loanUnit === null ? '' : ' · '.$user->loanUnit->unitLabel()),
                    'ketua_primkop' => 'Ketua Primkop',
                    default => 'Primkop Admin',
                };
            })
            ->brandLogo(fn () => view('filament.admin.brand'))
            ->homeUrl(fn (): string => match (true) {
                auth()->user()?->role === 'ketua_primkop' => MonitoringKetua::getUrl(),
                auth()->user()?->isLoanOfficer() => PinjamanResource::getUrl('index'),
                auth()->user()?->isMarketAdmin() => MonitoringMart::getUrl(),
                default => Dashboard::getUrl(),
            })
            ->brandLogoHeight('2.75rem')
            ->favicon(asset('favicon.svg'))
            ->darkMode(false)
            ->font('Figtree')
            ->sidebarCollapsibleOnDesktop(fn (): bool => ! auth()->user()?->isLoanOfficer())
            ->sidebarWidth('16rem')
            ->collapsedSidebarWidth('4.5rem')
            ->topbar(fn (): bool => auth()->user()?->isLoanOfficer() ?? false)
            ->topbarLivewireComponent(AdminTopbar::class)
            ->globalSearch(false)
            ->userMenu(position: UserMenuPosition::Sidebar)
            // The queue script uses Filament's Echo factory after checking Reverb availability.
            ->broadcasting(false)
            ->renderHook(PanelsRenderHook::BODY_END, fn () => LoanWorkflow::canAccess(auth()->user()) ? view('filament.admin.queue-script') : '')
            ->renderHook(TablesRenderHook::TOOLBAR_START, fn () => view('filament.admin.queue-target', ['type' => 'orders']), ListPesanans::class)
            ->renderHook(TablesRenderHook::TOOLBAR_START, fn () => view('filament.admin.queue-target', ['type' => 'loans']), ListPinjamans::class)
            ->renderHook(TablesRenderHook::TOOLBAR_START, fn () => view('filament.admin.queue-target', ['type' => 'withdrawals']), ListPengajuanTariks::class)
            ->renderHook(PanelsRenderHook::SIDEBAR_LOGO_AFTER, fn () => view('filament.admin.brand-compact'))
            ->renderHook(TablesRenderHook::TOOLBAR_START, fn () => view('filament.admin.resource-tabs-toolbar'), ListSimpananTransaksis::class)
            ->renderHook(TablesRenderHook::TOOLBAR_START, fn () => view('filament.admin.resource-tabs-toolbar'), ListPinjamans::class)
            ->renderHook(TablesRenderHook::TOOLBAR_START, fn () => view('filament.admin.resource-tabs-toolbar'), ListPesanans::class)
            ->renderHook(TablesRenderHook::TOOLBAR_START, fn () => view('filament.admin.resource-tabs-toolbar'), ListPengajuanTariks::class)
            ->renderHook(TablesRenderHook::TOOLBAR_START, fn () => view('filament.admin.resource-tabs-toolbar'), ListProduks::class)
            ->renderHook(TablesRenderHook::TOOLBAR_START, fn () => view('filament.admin.resource-tabs-toolbar'), ListBeritas::class)
            ->renderHook(TablesRenderHook::TOOLBAR_START, fn () => view('filament.admin.resource-tabs-toolbar'), ListDokumens::class)
            ->navigation(fn (NavigationBuilder $builder): NavigationBuilder|bool => auth()->user()?->isLoanOfficer()
                ? false
                : $builder->groups([
                    NavigationGroup::make('Utama')->collapsible(false)->items([
                        ...(Dashboard::canAccess() ? Dashboard::getNavigationItems() : []),
                        ...(MonitoringMart::canAccess() ? MonitoringMart::getNavigationItems() : []),
                        ...(AnggotaResource::canAccess() ? array_map(fn (NavigationItem $item): NavigationItem => $item->icon(Heroicon::OutlinedUsers), AnggotaResource::getNavigationItems()) : []),
                        ...(AkunPetugasResource::canAccess() ? AkunPetugasResource::getNavigationItems() : []),
                    ]),
                    NavigationGroup::make('Keuangan')->collapsible(false)->items([
                        ...(SimpananTransaksiResource::canAccess() ? SimpananTransaksiResource::getNavigationItems() : []),
                        ...(PengajuanTarikResource::canAccess() ? PengajuanTarikResource::getNavigationItems() : []),
                        ...(PinjamanResource::canAccess() ? PinjamanResource::getNavigationItems() : []),
                        ...(ShuPeriodeResource::canAccess() ? ShuPeriodeResource::getNavigationItems() : []),
                    ]),
                    NavigationGroup::make('Toko')->collapsible(false)->items([
                        ...(PesananResource::canAccess() ? PesananResource::getNavigationItems() : []),
                        ...(ProdukResource::canAccess() ? ProdukResource::getNavigationItems() : []),
                        ...(KategoriResource::canAccess() ? KategoriResource::getNavigationItems() : []),
                    ]),
                    NavigationGroup::make('Konten')->collapsible(false)->items([
                        ...(BeritaResource::canAccess() ? BeritaResource::getNavigationItems() : []),
                        ...(DokumenResource::canAccess() ? DokumenResource::getNavigationItems() : []),
                        ...(PengurusResource::canAccess() ? PengurusResource::getNavigationItems() : []),
                        ...(PengaturanSitus::canAccess() ? PengaturanSitus::getNavigationItems() : []),
                    ]),
                ]))
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->userMenuItems(['akun-saya' => Action::make('akun-saya')->label('Akun saya')->icon(Heroicon::OutlinedKey)->url(fn (): string => AkunSaya::getUrl()), 'logout' => fn (Action $action) => $action->label('Keluar')])
            ->colors([
                'primary' => Color::hex('#4C7A10'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AdminStats::class,
            ])
            ->middleware([
                SetAdminLocale::class,
            ], isPersistent: true)
            ->middleware([
                PreventPrivatePageCaching::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                EnforceSessionLifetime::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                RequireRole::class.':'.implode(',', ['admin', ...User::STAFF_ACCOUNT_ROLES]),
                RequirePasswordChange::class,
                Authenticate::class,
            ], isPersistent: true);
    }
}
