<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(Request $request, LoginCaptchaController $captcha): View|RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route($request->user()->must_change_password ? 'password.edit' : self::dashboardRoute($request->user()));
        }
        $captcha->issue($request);

        return view('login');
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route($request->user()->must_change_password ? 'password.edit' : self::dashboardRoute($request->user()));
        }
        $rawNip = $request->input('member_id', '');
        $nip = is_string($rawNip) ? trim($rawNip) : '';
        // Keep capitalization variants in the same rate-limit bucket.
        $rateLimitNip = mb_strtolower($nip);
        $key = 'login:'.hash('sha256', $rateLimitNip.'|'.$request->ip());
        $ipKey = 'login-ip:'.hash('sha256', (string) $request->ip());
        $nipKey = 'login-nip:'.hash('sha256', $rateLimitNip);
        if (RateLimiter::tooManyAttempts($key, 5) || RateLimiter::tooManyAttempts($ipKey, 30) || RateLimiter::tooManyAttempts($nipKey, 10)) {
            return back()->withErrors(['member_id' => 'Terlalu banyak percobaan masuk. Coba lagi beberapa saat lagi.'])->withInput($request->only('member_id'));
        }
        RateLimiter::hit($key, 60);
        RateLimiter::hit($ipKey, 60);
        $expected = (string) $request->session()->pull('captcha_answer', '');
        $createdAt = $request->session()->pull('captcha_answer_created_at');
        $validator = Validator::make($request->all(), [
            'member_id' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
            'captcha' => ['required', 'string', 'size:6', 'alpha_num:ascii'],
        ], [
            'member_id.required' => 'Username wajib diisi.', 'member_id.string' => 'Username harus berupa teks.', 'member_id.max' => 'Username maksimal 255 karakter.',
            'password.required' => 'Password wajib diisi.', 'password.string' => 'Password harus berupa teks.', 'password.max' => 'Password terlalu panjang.',
            'captcha.required' => 'Kode verifikasi wajib diisi.', 'captcha.string' => 'Kode verifikasi tidak sesuai.',
            'captcha.size' => 'Kode verifikasi harus berisi 6 karakter.', 'captcha.alpha_num' => 'Kode verifikasi tidak sesuai.',
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->only('member_id'));
        }
        if ($expected === '' || ! hash_equals($expected, $request->input('captcha'))) {
            return back()->withErrors(['captcha' => 'Kode verifikasi tidak sesuai.'])->withInput($request->only('member_id'));
        }
        if (! is_numeric($createdAt) || now()->timestamp - (int) $createdAt > 180) {
            return back()->withErrors(['captcha' => 'Kode sudah kedaluwarsa, muat ulang gambar.'])->withInput($request->only('member_id'));
        }
        $authenticated = Auth::attemptWhen(['nip' => $nip, 'password' => $request->input('password')],
            fn (User $user): bool => $user->nip === $nip
                && ($user->hasStaffAccess() || ($user->role === 'anggota' && $user->anggota()->where('status', 'aktif')->exists())));
        if (! $authenticated) {
            RateLimiter::hit($nipKey, 900);

            return back()->withErrors(['member_id' => 'Username atau password tidak sesuai'])->withInput($request->only('member_id'));
        }
        RateLimiter::clear($key);
        RateLimiter::clear($nipKey);
        $request->session()->regenerate();
        $now = now()->timestamp;
        $request->session()->put([
            'auth_session_started_at' => $now,
            'auth_last_activity_at' => $now,
            'password_hash_'.Auth::getDefaultDriver() => Auth::guard()->hashPasswordForCookie($request->user()->getAuthPassword()),
        ]);
        $intended = $request->session()->get('url.intended');
        if ($request->user()->role === 'anggota' && is_string($intended) && parse_url($intended, PHP_URL_PATH) === '/keranjang') {
            $request->session()->put('checkout.return_to_cart', true);
        }
        $intendedPath = $request->user()->must_change_password ? null : static::pullIntendedPath($request);
        $request->session()->forget(['member', 'captcha_question']);
        if (! $request->user()->must_change_password && $request->user()->role === 'anggota' && $request->session()->pull('checkout.return_to_cart', false)) {
            return redirect()->route('cart.index');
        }

        if ($request->user()->must_change_password) {
            return redirect()->route('password.edit');
        }

        return redirect()->to($intendedPath ?? route(self::dashboardRoute($request->user())));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public static function dashboardRoute(User $user): string
    {
        if ($user->isMarketAdmin()) {
            return 'filament.admin.pages.monitoring-mart';
        }

        if ($user->role === 'ketua_primkop') {
            return 'filament.admin.pages.monitoring-ketua';
        }

        if ($user->isLoanOfficer()) {
            return 'filament.admin.resources.pinjaman.index';
        }

        return $user->role === 'admin' ? 'filament.admin.pages.dashboard' : 'anggota.dashboard';
    }

    public static function pullIntendedPath(Request $request): ?string
    {
        $intended = $request->session()->pull('url.intended');
        if (! is_string($intended) || $intended === '') {
            return null;
        }

        $parts = parse_url($intended);
        $path = $parts['path'] ?? null;
        if (! is_string($path) || ! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }
        if (isset($parts['host']) && ! hash_equals(strtolower($request->getHost()), strtolower($parts['host']))) {
            return null;
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
