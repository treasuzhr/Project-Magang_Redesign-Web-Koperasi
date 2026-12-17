<?php

namespace App\Providers;

use App\DatabaseProductSource;
use App\MemberOverview;
use App\ProductSource;
use App\SiteContent;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ProductSource::class, DatabaseProductSource::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        require base_path('routes/channels.php');

        view()->composer('components.footer', function ($view): void {
            $view->with('siteContent', app(SiteContent::class)->current());
        });
        view()->composer(['anggota.dashboard', 'anggota.ubah-avatar', 'components.anggota.sidebar'], function (View $view): void {
            $user = request()->user();
            $anggota = $user?->anggota;
            if ($anggota === null) {
                return;
            }

            $anggota->setRelation('user', $user);
            $view->with('memberProfile', app(MemberOverview::class)->memberProfile($anggota));
        });
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(10)->by('checkout:'.$request->user()->id));
        RateLimiter::for('loan-application', fn (Request $request) => Limit::perMinute(10)->by('loan-application:'.$request->user()->id)
            ->response(fn () => response('Terlalu banyak percobaan pengajuan. Coba lagi dalam satu menit.', 429))
        );
        RateLimiter::for('savings-withdrawal', fn (Request $request) => Limit::perMinute(10)->by('savings-withdrawal:'.$request->user()->id)
            ->response(fn () => response('Terlalu banyak percobaan pengajuan. Coba lagi dalam satu menit.', 429))
        );
    }
}
