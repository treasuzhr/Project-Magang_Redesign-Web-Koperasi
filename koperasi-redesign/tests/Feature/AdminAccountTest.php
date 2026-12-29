<?php

namespace Tests\Feature;

use App\Filament\Pages\AkunSaya;
use App\Models\Anggota;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AdminAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false, 'password' => Hash::make('PasswordAwal!2026')]);
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_wrong_old_password_short_password_and_confirmation_are_rejected(): void
    {
        foreach ([
            ['salah', 'PasswordBaru!2026', 'PasswordBaru!2026', 'current_password', 'Kata sandi lama tidak sesuai.'],
            ['PasswordAwal!2026', 'short', 'short', 'password', 'Kata sandi baru minimal 8 karakter.'],
            ['PasswordAwal!2026', 'PasswordBaru!2026', 'berbeda', 'password', 'Konfirmasi kata sandi baru tidak sesuai.'],
        ] as [$current, $password, $confirmation, $field, $message]) {
            Livewire::test(AkunSaya::class)->fillForm([
                'current_password' => $current, 'password' => $password, 'password_confirmation' => $confirmation,
            ])->call('save')->assertHasFormErrors([$field])->assertSee($message);
            $this->assertTrue(Hash::check('PasswordAwal!2026', $this->admin->fresh()->password));
        }
    }

    public function test_password_is_hashed_form_cleared_session_maintained_and_not_logged(): void
    {
        Log::spy();
        $new = 'PasswordBaru!2026';
        Livewire::test(AkunSaya::class)->fillForm(['current_password' => 'PasswordAwal!2026', 'password' => $new, 'password_confirmation' => $new])->call('save')->assertHasNoFormErrors()->assertNotified('Kata sandi berhasil diubah.')->assertDontSee($new);
        $this->assertTrue(Hash::check($new, $this->admin->fresh()->password));
        $this->assertNotSame($new, $this->admin->fresh()->password);
        $this->get('/admin')->assertOk();
        foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency', 'log'] as $method) {
            Log::shouldNotHaveReceived($method);
        }
    }

    public function test_chair_password_change_reloads_the_page_with_the_new_csrf_token(): void
    {
        $chair = $this->loanOfficer('ketua_primkop');
        $this->actingAs($chair)->get('/admin/akun-saya')->assertOk();
        $oldToken = session()->token();

        Livewire::test(AkunSaya::class)->fillForm([
            'current_password' => 'password',
            'password' => 'SandiBaru-Uji-2026',
            'password_confirmation' => 'SandiBaru-Uji-2026',
        ])->call('save')->assertHasNoFormErrors()->assertRedirect(AkunSaya::getUrl());

        $this->assertNotSame($oldToken, session()->token());
        $this->assertTrue(Hash::check('SandiBaru-Uji-2026', $chair->refresh()->password));
        $this->get('/admin/akun-saya')->assertOk()->assertSeeHtml('data-csrf="'.session()->token().'"');
    }

    #[TestWith(['kepala_unit', 'Kepala Unit', 'toko', 'Unit Toko'])]
    #[TestWith(['kepala_unit', 'Kepala Unit', 'usipa', 'Unit Simpan Pinjam Anggota'])]
    #[TestWith(['kepala_unit', 'Kepala Unit', 'usipa_khusus', 'Unit Simpan Pinjam Khusus'])]
    #[TestWith(['juru_bayar', 'Juru Bayar', null, null])]
    #[TestWith(['ketua_primkop', 'Ketua Primkop', null, null])]
    #[TestWith(['admin_market', 'Admin Toko', null, null])]
    public function test_staff_profile_only_displays_own_account_details(string $role, string $roleLabel, ?string $unitCode, ?string $unitLabel): void
    {
        $staff = $unitCode === null ? $this->loanOfficer($role) : $this->loanUnitHead($unitCode);
        $staff->update(['name' => 'Petugas Uji Profil', 'nip' => 'petugas.uji-001']);
        $staff->setRememberToken('token-privat-petugas-uji');
        $staff->save();
        $other = User::factory()->create(['name' => 'Nama Akun Lain Uji', 'nip' => 'nip-rahasia-akun-lain-uji']);

        $response = $this->actingAs($staff)->get('/admin/akun-saya?user_id='.$other->id)->assertOk()
            ->assertSeeInOrder([
                'Profil', 'Nama akun', $staff->name, 'Username', $staff->nip, 'Peran', '>'.$roleLabel.'</dd>',
                ...($unitLabel === null ? [] : ['>Unit</dt>', '>'.$unitLabel.'</dd>']),
                'Status akun', 'Aktif', 'Keamanan',
            ], false)
            ->assertSeeInOrder(['Kata sandi lama', 'Kata sandi baru', 'Konfirmasi kata sandi baru', 'Ganti kata sandi'])
            ->assertDontSee($staff->password)->assertDontSee($staff->getRememberToken())
            ->assertDontSee($other->name)->assertDontSee($other->nip)->assertDontSee('NIP/NRP');
        if ($unitLabel === null) {
            $response->assertDontSeeHtml('>Unit</dt>');
        }

        $this->get('/admin/akun-petugas')->assertForbidden();
    }

    public function test_password_form_does_not_update_profile_fields(): void
    {
        $staff = $this->loanUnitHead();
        $originalProfile = $staff->only(['name', 'nip', 'role', 'unit_pinjaman_id']);
        $newPassword = 'SandiBaru-Uji-2026';

        $component = Livewire::actingAs($staff)->test(AkunSaya::class);
        $this->assertSame(['current_password', 'password', 'password_confirmation'], array_keys($component->instance()->form->getFlatFields()));
        $component->set('data', [
            'current_password' => 'password', 'password' => $newPassword, 'password_confirmation' => $newPassword,
            'name' => 'Profil Uji Diubah', 'nip' => 'uji.diubah', 'role' => 'admin', 'unit_pinjaman_id' => null,
        ])->call('save')->assertHasNoFormErrors();

        $this->assertSame($originalProfile, $staff->refresh()->only(array_keys($originalProfile)));
        $this->assertTrue(Hash::check($newPassword, $staff->password));
    }

    public function test_only_admin_can_open_account_page(): void
    {
        $this->get('/admin/akun-saya')->assertOk()->assertDontSee('Email');
        auth()->logout();
        $this->get('/admin/akun-saya')->assertRedirect('/login');
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
        $this->actingAs($member->user)->get('/admin/akun-saya')->assertForbidden();
        $this->assertFalse(AkunSaya::canAccess());
    }
}
