<?php

namespace Tests\Feature;

use App\Models\Anggota;
use App\Models\User;
use Database\Seeders\CooperativeDemoSeeder;
use Database\Seeders\DemoStaffSeeder;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $attributes = [], string $status = 'aktif'): User
    {
        $user = User::factory()->create(array_merge(['must_change_password' => false], $attributes));
        Anggota::factory()->create(['user_id' => $user->id, 'status' => $status]);

        return $user;
    }

    private function login(User $user, string $password = 'password'): TestResponse
    {
        return $this->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp])->post('/login', [
            'member_id' => $user->nip, 'password' => $password, 'captcha' => 'AB2CDE',
        ]);
    }

    public function test_active_member_logs_in_using_nip_and_regenerates_the_session(): void
    {
        $user = $this->member(['nip' => 'NRP/AB-123']);
        $this->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp, 'member.authenticated' => true]);
        $sessionId = session()->getId();
        $this->post('/login', ['member_id' => $user->nip, 'password' => 'password', 'captcha' => 'AB2CDE'])
            ->assertRedirect('/anggota')->assertSessionMissing('captcha_answer')->assertSessionMissing('captcha_answer_created_at')->assertSessionMissing('member');
        $this->assertIsInt(session('auth_session_started_at'));
        $this->assertIsInt(session('auth_last_activity_at'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($sessionId, session()->getId());
        $this->get('/anggota')->assertOk();
    }

    public function test_footer_member_services_link_directly_to_protected_destinations(): void
    {
        $response = $this->get('/')->assertOk();
        foreach ([
            'anggota.dashboard', 'anggota.simpanan.index', 'anggota.pinjaman.index',
            'anggota.shu.index', 'anggota.pesanan.index', 'anggota.pinjaman.ajukan',
        ] as $route) {
            $response->assertSeeHtml('href="'.route($route).'"');
        }

        $destination = route('anggota.pinjaman.ajukan');
        $this->get($destination)->assertRedirect('/login')->assertSessionHas('url.intended', $destination);
        $this->get('/login')->assertOk()->assertSeeHtml('<label for="memberId">Username</label>');
        $this->login($this->member())->assertRedirect('/anggota')->assertSessionMissing('url.intended');
        $this->get($destination)->assertOk();
    }

    public function test_required_password_change_comes_first_and_then_returns_to_member_dashboard(): void
    {
        $destination = route('anggota.pesanan.index', ['status' => 'selesai']);
        $this->get($destination)->assertRedirect('/login')->assertSessionHas('url.intended', $destination);
        $this->login($this->member(['must_change_password' => true]))
            ->assertRedirect('/ganti-password')->assertSessionMissing('url.intended');
        $this->get('/ganti-password')->assertOk();
        $this->post('/ganti-password', ['password' => 'AkunBaruTes123', 'password_confirmation' => 'AkunBaruTes123'])
            ->assertRedirect('/anggota')->assertSessionMissing('url.intended');
        $this->get($destination)->assertOk();
    }

    public function test_unknown_nip_and_wrong_password_have_the_same_generic_error(): void
    {
        $user = $this->member(['password' => 'ContohSandi123']);
        foreach ([[$user->nip, 'incorrect'], [$user->nip, 'contohsandi123'], ['DOES-NOT-EXIST', 'password']] as [$nip, $password]) {
            $this->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp])->from('/login')->post('/login', [
                'member_id' => $nip, 'password' => $password, 'captcha' => 'AB2CDE',
            ])->assertRedirect('/login')->assertSessionHasErrors(['member_id' => 'Username atau password tidak sesuai'])
                ->assertSessionHasInput('member_id', $nip)
                ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.captcha');
            $this->assertGuest();
        }
    }

    public function test_login_rejects_different_nip_case_even_if_the_provider_finds_the_account(): void
    {
        $user = $this->member(['nip' => 'NrP-Ab12']);
        // Only the lookup is mocked, so the real guard still verifies the password and authorizes login.
        $provider = \Mockery::mock(EloquentUserProvider::class, [app('hash'), User::class])->makePartial();
        $provider->shouldReceive('retrieveByCredentials')->once()->andReturn($user);
        Auth::guard()->setProvider($provider);

        $this->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp])
            ->from('/login')->post('/login', ['member_id' => 'nrp-ab12', 'password' => 'password', 'captcha' => 'AB2CDE'])
            ->assertRedirect('/login')->assertSessionHasErrors(['member_id' => 'Username atau password tidak sesuai']);
        $this->assertGuest();
    }

    public function test_login_accepts_exact_credentials_with_spaces_around_the_nip(): void
    {
        $user = $this->member(['nip' => 'NrP-Ab12', 'password' => 'ContohSandi123']);
        $this->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp])
            ->post('/login', ['member_id' => '  NrP-Ab12  ', 'password' => 'ContohSandi123', 'captcha' => 'AB2CDE'])
            ->assertRedirect('/anggota');
        $this->assertAuthenticatedAs($user);
        $this->get('/anggota')->assertOk();
    }

    public function test_inactive_members_and_accounts_without_a_member_profile_cannot_login(): void
    {
        foreach (['keluar', 'pensiun', 'pindah'] as $status) {
            $this->login($this->member([], $status))->assertSessionHasErrors(['member_id' => 'Username atau password tidak sesuai']);
            $this->assertGuest();
        }
        $user = User::factory()->create(['must_change_password' => false]);
        $this->login($user)->assertSessionHasErrors(['member_id' => 'Username atau password tidak sesuai']);
        $this->assertGuest();
    }

    public function test_admin_logs_in_without_member_profile_and_redirects_to_admin_dashboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $this->login($admin)->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin')->assertOk()->assertSee('Dashboard Admin')->assertSee('Keluar');
        $this->get('/login')->assertRedirect('/admin');
    }

    public static function loginDestinations(): array
    {
        return [
            'Anggota' => ['anggota', '/admin/akun-petugas', '/logout', '/', '/anggota', null],
            'Admin Sistem' => ['admin', '/anggota/pinjaman', '/admin/logout', '/login', '/admin', null],
            'Admin Toko' => ['admin_market', '/admin/akun-petugas', '/admin/logout', '/login', '/admin', 'filament.admin.pages.monitoring-mart'],
            'Juru Bayar' => ['juru_bayar', '/admin/akun-petugas', '/admin/logout', '/login', '/admin', 'filament.admin.resources.pinjaman.index'],
            'Kepala Unit' => ['kepala_unit', '/admin/akun-petugas', '/admin/logout', '/login', '/admin', 'filament.admin.resources.pinjaman.index'],
            'Ketua Primkop' => ['ketua_primkop', '/admin/akun-petugas', '/admin/logout', '/login', '/admin', 'filament.admin.pages.monitoring-ketua'],
        ];
    }

    #[DataProvider('loginDestinations')]
    public function test_login_after_forbidden_page_and_logout_uses_the_role_dashboard(
        string $role,
        string $forbidden,
        string $logout,
        string $logoutDestination,
        string $dashboard,
        ?string $workspace,
    ): void {
        $user = match ($role) {
            'anggota' => $this->member(),
            'kepala_unit' => $this->loanUnitHead(),
            default => $this->loanOfficer($role),
        };

        $this->actingAs($user)->withSession(['url.intended' => url($forbidden)])
            ->get($forbidden)->assertForbidden()->assertSessionMissing('url.intended');

        $this->withSession([
            '_token' => 'logout-test-token',
            'url.intended' => url($forbidden),
            'checkout.return_to_cart' => true,
            '_previous.url' => url($forbidden),
        ])->post($logout)->assertRedirect($logoutDestination)
            ->assertSessionMissing('url.intended')->assertSessionMissing('checkout.return_to_cart')
            ->assertSessionMissing('_previous.url');
        $this->assertGuest();
        $this->assertNotSame('logout-test-token', session()->token());

        $this->get($forbidden)->assertRedirect('/login')->assertSessionHas('url.intended', url($forbidden));
        $this->login($user)->assertRedirect($dashboard)->assertSessionMissing('url.intended');
        $this->assertAuthenticatedAs($user);
        if ($workspace === null) {
            $this->get($dashboard)->assertOk();
        } else {
            $this->get($dashboard)->assertRedirect(route($workspace));
            $this->get(route($workspace))->assertOk();
        }
    }

    public function test_authenticated_pages_send_no_store_without_changing_public_cache_headers(): void
    {
        $this->withoutVite();
        $public = $this->get('/')->assertOk()->headers->get('Cache-Control');

        $this->actingAs($this->member());
        foreach (['/anggota', '/anggota/pinjaman', '/checkout'] as $path) {
            $this->get($path)->assertOk()
                ->assertHeaderContains('Cache-Control', 'no-store')
                ->assertHeader('Pragma', 'no-cache')
                ->assertHeader('Expires', 'Fri, 01 Jan 1990 00:00:00 GMT');
        }
        $this->get('/')->assertOk()->assertHeader('Cache-Control', $public);
        $this->post('/logout')->assertRedirect('/');
        $this->get('/anggota')->assertRedirect('/login')->assertHeaderContains('Cache-Control', 'no-store');

        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]))
            ->get('/admin/pinjaman')->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertHeader('Pragma', 'no-cache')
            ->assertHeader('Expires', 'Fri, 01 Jan 1990 00:00:00 GMT');
    }

    public function test_member_routes_require_authentication_even_with_forged_legacy_session(): void
    {
        $this->withSession(['member.authenticated' => true])->get('/anggota')->assertRedirect('/login');
        $this->get('/anggota/pinjaman')->assertRedirect('/login');
        $this->post('/anggota/pinjaman/ajukan')->assertRedirect('/login');
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'anggota')) {
                $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
                $this->assertContains('role:anggota', $route->gatherMiddleware(), $route->uri());
            }
        }
    }

    public function test_roles_cannot_open_each_others_pages_and_403_uses_shared_layout(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $this->actingAs($admin);
        foreach (['/anggota', '/anggota/simpanan/pokok', '/anggota/shu', '/anggota/pesanan', '/anggota/ubah-password'] as $path) {
            $this->get($path)->assertForbidden()->assertSee('Akses ditolak')->assertSee('site-header')->assertSee('site-footer');
        }
        $this->actingAs($this->member())->get('/admin')->assertForbidden();
    }

    public function test_mandatory_password_change_blocks_other_pages_for_both_roles(): void
    {
        foreach (['admin', 'anggota'] as $role) {
            $user = $role === 'admin' ? User::factory()->create(['role' => 'admin']) : $this->member(['must_change_password' => true]);
            $this->actingAs($user);
            foreach (['/', '/produk', '/berita', $role === 'admin' ? '/admin' : '/anggota'] as $path) {
                $this->get($path)->assertRedirect('/ganti-password');
            }
            $this->get('/ganti-password')->assertOk()->assertSee('Anda wajib mengganti password')->assertSee('Password baru');
            $this->post('/logout')->assertRedirect('/');
            $this->assertGuest();
        }
    }

    public function test_password_must_be_at_least_eight_characters_confirmed_and_different(): void
    {
        $user = $this->member(['must_change_password' => true]);
        $this->actingAs($user);
        foreach ([['short', 'short'], ['password', 'password'], ['NewPassword123!', 'Different123!']] as [$password, $confirmation]) {
            $this->from('/ganti-password')->post('/ganti-password', [
                'password' => $password, 'password_confirmation' => $confirmation,
            ])->assertRedirect('/ganti-password')->assertSessionHasErrors()
                ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
            $this->assertTrue($user->fresh()->must_change_password);
            $this->assertTrue(Hash::check('password', $user->fresh()->password));
        }
    }

    public function test_changing_password_updates_hash_and_flag_then_redirects_by_role(): void
    {
        foreach (['admin', 'anggota'] as $role) {
            auth()->logout();
            session()->flush();
            $user = $role === 'admin' ? User::factory()->create(['role' => 'admin']) : $this->member(['must_change_password' => true]);
            $this->actingAs($user)->post('/ganti-password', [
                'password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!',
            ])->assertRedirect($role === 'admin' ? '/admin' : '/anggota');
            $this->assertFalse($user->fresh()->must_change_password);
            $this->assertTrue(Hash::check('NewPassword123!', $user->fresh()->password));
            $this->get($role === 'admin' ? '/admin' : '/anggota')->assertOk();
        }
    }

    public function test_loan_staff_password_change_uses_the_staff_layout_and_panel_entry(): void
    {
        $staff = $this->loanOfficer('juru_bayar');
        $staff->update(['must_change_password' => true]);

        $this->actingAs($staff)->get('/admin/pinjaman')->assertRedirect('/ganti-password');
        $this->get('/ganti-password')->assertOk()
            ->assertSeeHtml('member-shell page-width account-password--admin')
            ->assertSee('Anda wajib mengganti password');
        $this->post('/ganti-password', [
            'password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!',
        ])->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/admin/pinjaman');
        $this->assertFalse($staff->refresh()->must_change_password);
        $this->get('/admin/pinjaman')->assertOk();
    }

    public function test_session_idle_limits_are_role_specific_and_absolute_limit_is_eight_hours(): void
    {
        foreach ([
            ['role' => 'admin', 'path' => '/admin', 'minutes' => 60],
            ['role' => 'anggota', 'path' => '/anggota', 'minutes' => 120],
        ] as $case) {
            $this->travelTo(now()->startOfMinute());
            $user = $case['role'] === 'admin'
                ? User::factory()->create(['role' => 'admin', 'must_change_password' => false])
                : $this->member(['must_change_password' => false]);
            $now = now()->timestamp;
            $this->actingAs($user)->withSession([
                'auth_session_started_at' => $now,
                'auth_last_activity_at' => $now,
                'password_hash_web' => auth()->guard()->hashPasswordForCookie($user->getAuthPassword()),
            ])->get($case['path'])->assertOk();

            $this->travel($case['minutes'] - 1)->minutes();
            $this->get($case['path'])->assertOk();

            $this->travel($case['minutes'])->minutes();
            $this->get($case['path'])->assertRedirect('/login')->assertSessionHas('status', 'Sesi Anda berakhir. Silakan masuk kembali.');
            $this->assertGuest();
        }

        auth()->logout();
        session()->flush();
        $this->travelTo(now()->startOfMinute());
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        config(['session.idle_timeout_admin' => 480]);
        $startedAt = now()->timestamp;
        $this->actingAs($admin)->withSession([
            'auth_session_started_at' => $startedAt,
            'auth_last_activity_at' => $startedAt,
            'password_hash_web' => auth()->guard()->hashPasswordForCookie($admin->getAuthPassword()),
        ])->get('/admin')->assertOk();

        $this->travel(7)->hours();
        $this->get('/admin')->assertOk();
        $this->travel(61)->minutes();
        $this->get('/admin')->assertRedirect('/login')->assertSessionHas('status', 'Sesi Anda berakhir. Silakan masuk kembali.');
        $this->assertGuest();
    }

    public function test_expired_session_redirects_to_login_and_shows_indonesian_message(): void
    {
        $user = $this->member(['must_change_password' => false]);
        $now = now()->timestamp;
        $this->actingAs($user)->withSession([
            'auth_session_started_at' => $now,
            'auth_last_activity_at' => $now - 7200,
            'password_hash_web' => auth()->guard()->hashPasswordForCookie($user->getAuthPassword()),
        ])->get('/anggota')->assertRedirect('/login');

        $this->get('/login')->assertOk()->assertSee('Sesi Anda berakhir. Silakan masuk kembali.');
    }

    public function test_old_member_session_is_rejected_after_password_change_while_current_session_survives(): void
    {
        $user = $this->member(['must_change_password' => false]);
        $this->actingAs($user)->get('/anggota')->assertOk();
        $previousSession = session()->all();

        $this->post('/ganti-password', [
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])->assertRedirect('/anggota');
        $this->get('/anggota')->assertOk();
        $this->assertAuthenticatedAs($user);

        $this->withSession($previousSession)->get('/anggota')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_is_throttled_after_five_failed_attempts(): void
    {
        $user = $this->member();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->login($user, 'wrong-password')->assertSessionHasErrors('member_id');
        }
        $this->login($user)->assertSessionHasErrors(['member_id' => 'Terlalu banyak percobaan masuk. Coba lagi beberapa saat lagi.']);
        $this->assertGuest();
    }

    public function test_login_is_throttled_per_nip_across_different_ips(): void
    {
        $user = $this->member(['nip' => 'CROSS-IP-NIP']);
        $nipKey = 'login-nip:'.hash('sha256', mb_strtolower($user->nip));

        foreach (['192.0.2.10', '192.0.2.20'] as $ip) {
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $this->withServerVariables(['REMOTE_ADDR' => $ip])
                    ->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp])
                    ->from('/login')->post('/login', [
                        'member_id' => $user->nip, 'password' => 'wrong-password', 'captcha' => 'AB2CDE',
                    ])->assertSessionHasErrors(['member_id' => 'Username atau password tidak sesuai']);
            }
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.30'])
            ->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp])
            ->from('/login')->post('/login', [
                'member_id' => mb_strtolower($user->nip), 'password' => 'wrong-password', 'captcha' => 'AB2CDE',
            ])->assertSessionHasErrors(['member_id' => 'Terlalu banyak percobaan masuk. Coba lagi beberapa saat lagi.']);

        $this->assertSame(10, RateLimiter::attempts($nipKey));
    }

    public function test_login_is_throttled_after_thirty_attempts_from_one_ip(): void
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.40'])
                ->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp])
                ->from('/login')->post('/login', [
                    'member_id' => 'UNKNOWN-NIP-'.$attempt, 'password' => 'wrong-password', 'captcha' => 'AB2CDE',
                ])->assertSessionHasErrors(['member_id' => 'Username atau password tidak sesuai']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.40'])
            ->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp])
            ->from('/login')->post('/login', [
                'member_id' => 'ANOTHER-UNKNOWN-NIP', 'password' => 'wrong-password', 'captcha' => 'AB2CDE',
            ])->assertSessionHasErrors(['member_id' => 'Terlalu banyak percobaan masuk. Coba lagi beberapa saat lagi.']);
    }

    public function test_successful_login_clears_the_cross_ip_nip_bucket(): void
    {
        $user = $this->member(['nip' => 'CLEAR-NIP-BUCKET']);
        $nipKey = 'login-nip:'.hash('sha256', mb_strtolower($user->nip));
        foreach (range(1, 3) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.50'])
                ->login($user, 'wrong-password')->assertSessionHasErrors('member_id');
        }
        $this->assertSame(3, RateLimiter::attempts($nipKey));

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.51'])
            ->login($user)->assertRedirect('/anggota');

        $this->assertSame(0, RateLimiter::attempts($nipKey));
    }

    public function test_invalid_input_has_indonesian_errors_and_does_not_flash_passwords(): void
    {
        $this->from('/login')->post('/login', ['member_id' => [], 'password' => [], 'captcha' => []])
            ->assertRedirect('/login')->assertSessionHasErrors([
                'member_id' => 'Username wajib diisi.', 'password' => 'Password wajib diisi.', 'captcha' => 'Kode verifikasi wajib diisi.',
            ])->assertSessionMissing('_old_input.password');
    }

    public function test_captcha_cannot_be_reused_after_an_attempt(): void
    {
        $user = $this->member();
        $this->login($user, 'wrong-password')->assertSessionHasErrors('member_id');
        $this->post('/login', ['member_id' => $user->nip, 'password' => 'password', 'captcha' => 'AB2CDE'])
            ->assertSessionHasErrors('captcha');
        $this->assertGuest();
    }

    public function test_logout_invalidates_session_and_requires_post(): void
    {
        $user = $this->member();
        $this->actingAs($user)->withSession(['private_test' => 'value'])->post('/logout')
            ->assertRedirect('/')->assertSessionMissing('private_test');
        $this->assertGuest();
        $this->get('/logout')->assertStatus(405);
        $this->get('/anggota')->assertRedirect('/login');
    }

    public function test_guest_navbar_is_unchanged_and_authenticated_navbar_has_user_menu(): void
    {
        $this->get('/')->assertOk()->assertSee('>Masuk</a>', false)->assertDontSee('class="nav-user"', false)
            ->assertDontSee('nav-member-dashboard', false);
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $this->actingAs($admin)->get('/')->assertOk()->assertSee($admin->name)
            ->assertSee('href="'.route('filament.admin.pages.dashboard').'"', false)->assertSee('action="'.route('logout').'"', false);

        $member = $this->member();
        $member->anggota->update(['nama' => 'Anggota Uji']);
        $this->actingAs($member)->get('/')->assertOk()
            ->assertSeeInOrder(['id="primary-navigation"', '>Kontak</a>', 'nav-member-dashboard', 'class="nav-actions"', 'aria-label="Keranjang"', 'class="nav-user"'], false)
            ->assertSee('href="'.route('anggota.dashboard').'"', false)
            ->assertSeeInOrder(['class="nav-user__avatar" aria-label="Menu pengguna: Anggota Uji"', '<span aria-hidden="true">AU</span>', 'class="nav-user__name">Anggota Uji</p>'], false)
            ->assertDontSee('&#8964;', false);

        Storage::fake('public')->put('avatars/anggota-uji.png', 'foto');
        $member->anggota->update(['avatar_path' => 'avatars/anggota-uji.png']);
        $this->get('/')->assertOk()->assertSeeInOrder([
            'class="nav-user__avatar"', '<img src="'.url(Storage::disk('public')->url('avatars/anggota-uji.png')).'?v=', 'class="nav-user__name"',
        ], false);
    }

    public function test_staff_password_change_navbar_displays_initials_in_the_avatar(): void
    {
        foreach ([
            [$this->loanOfficer('admin_market'), 'Clara', 'C'],
            [$this->loanOfficer('juru_bayar'), 'Juru Bayar Demo', 'JB'],
            [$this->loanUnitHead(), 'Kanit USP Demo', 'KU'],
        ] as [$staff, $name, $initials]) {
            $staff->update(['name' => $name, 'must_change_password' => true]);
            $this->flushSession()->actingAs($staff)->get('/ganti-password')->assertOk()->assertSeeInOrder([
                'class="nav-user__avatar" aria-label="Menu pengguna: '.$name.'"',
                '<span aria-hidden="true">'.$initials.'</span>',
                'class="nav-user__name">'.$name.'</p>',
            ], false)->assertDontSee('nav-user__trigger', false);
        }
    }

    public function test_deactivated_member_is_logged_out_on_the_next_request(): void
    {
        $user = $this->member();
        $this->actingAs($user);
        $user->anggota->update(['status' => 'pensiun']);
        $this->get('/anggota')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_there_is_no_registration_or_self_service_password_reset(): void
    {
        foreach (['/register', '/forgot-password', '/reset-password', '/reset-password/example-token'] as $path) {
            $this->get($path)->assertNotFound();
            $this->post($path)->assertNotFound();
        }
        foreach (Route::getRoutes() as $route) {
            $this->assertStringNotContainsString('register', $route->uri());
            $this->assertStringNotContainsString('reset-password', $route->uri());
        }
    }

    public function test_seeded_demo_accounts_login_and_are_required_to_change_password(): void
    {
        $this->seed(CooperativeDemoSeeder::class);
        foreach ([CooperativeDemoSeeder::ADMIN_NIP, CooperativeDemoSeeder::ANGGOTA_NIP, CooperativeDemoSeeder::ANGGOTA_KEDUA_NIP] as $nip) {
            $user = User::where('nip', $nip)->firstOrFail();
            $this->login($user, CooperativeDemoSeeder::PASSWORD)->assertRedirect('/ganti-password');
            $this->assertAuthenticatedAs($user);
            $this->post('/logout')->assertRedirect('/');
        }
    }

    public function test_demo_staff_seeder_sets_roles_and_preserves_existing_credentials(): void
    {
        $this->seed([CooperativeDemoSeeder::class, DemoStaffSeeder::class]);
        $head = User::query()->where('nip', 'DEMO-KEPALA-USIPA')->sole();
        $this->assertTrue($head->isSavingsUnitHead());
        $this->assertTrue($head->must_change_password);
        $this->assertTrue(Hash::check(CooperativeDemoSeeder::PASSWORD, $head->password));
        $this->assertSame(6, User::query()->whereIn('role', User::STAFF_ACCOUNT_ROLES)->count());

        $head->update(['password' => 'SandiFiktifYangDiganti123!', 'must_change_password' => false]);
        $this->seed(DemoStaffSeeder::class);
        $head->refresh();

        $this->assertTrue(Hash::check('SandiFiktifYangDiganti123!', $head->password));
        $this->assertFalse($head->must_change_password);
        $this->assertSame(6, User::query()->whereIn('role', User::STAFF_ACCOUNT_ROLES)->count());
    }
}
