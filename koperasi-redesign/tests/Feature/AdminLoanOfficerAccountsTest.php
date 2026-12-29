<?php

namespace Tests\Feature;

use App\Filament\Resources\AkunPetugas\Pages\ListAkunPetugas;
use App\Models\Anggota;
use App\Models\PinjamanJenis;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class AdminLoanOfficerAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_only_admin_can_open_the_officer_directory_and_it_excludes_other_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $officer = $this->loanOfficer('juru_bayar');
        $member = Anggota::factory()->create()->user;
        $this->get('/admin/akun-petugas')->assertRedirect(route('login'));
        $this->actingAs($member)->get('/admin/akun-petugas')->assertForbidden();
        $this->actingAs($officer)->get('/admin/akun-petugas')->assertForbidden();

        $this->actingAs($admin)->get('/admin/akun-petugas')->assertOk()
            ->assertSee('Akun Pengurus')->assertSee('Username')->assertDontSee('Tambah petugas')->assertSee('Nonaktifkan');
        Livewire::test(ListAkunPetugas::class)
            ->assertCanSeeTableRecords([$officer])->assertCanNotSeeTableRecords([$admin, $member])
            ->assertActionDoesNotExist('create')
            ->assertTableActionDoesNotExist('delete');
    }

    public function test_admin_can_edit_an_existing_officer_with_a_valid_role_and_unit(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $this->actingAs($admin);
        $unit = PinjamanJenis::create(['kode' => 'toko', 'nama' => 'Toko', 'bunga_persen_per_bulan' => 2, 'plafon_maks' => 10000000, 'tenor_maks' => 12]);
        $officer = $this->loanOfficer('juru_bayar');
        $officer->forceFill(['password' => 'Sementara-Akun-123', 'must_change_password' => true])->save();
        $data = ['name' => 'Petugas Fiktif', 'nip' => 'PETUGAS-FIKTIF-01', 'role' => 'kepala_unit'];

        Livewire::test(ListAkunPetugas::class)->callTableAction('edit', $officer, data: $data)
            ->assertHasTableActionErrors(['unit_pinjaman_id']);
        Livewire::test(ListAkunPetugas::class)->callTableAction('edit', $officer, data: array_replace($data, ['role' => 'admin']))
            ->assertHasTableActionErrors(['role']);
        Livewire::test(ListAkunPetugas::class)->callTableAction('edit', $officer, data: array_replace($data, ['nip' => $admin->nip, 'unit_pinjaman_id' => $unit->id]))
            ->assertHasTableActionErrors(['nip']);
        Livewire::test(ListAkunPetugas::class)->callTableAction('edit', $officer, data: $data + ['unit_pinjaman_id' => $unit->id])
            ->assertHasNoTableActionErrors();

        $officer->refresh();
        $this->assertSame('kepala_unit', $officer->role);
        $this->assertEquals($unit->id, $officer->unit_pinjaman_id);
        $this->assertTrue(Hash::check('Sementara-Akun-123', $officer->password));
        $this->assertTrue($officer->must_change_password);
        $this->assertSame($data['nip'], $officer->nip);
        $this->get('/admin/akun-petugas')->assertOk()->assertSee('Kepala Unit')->assertSee('Unit Toko');

        Livewire::test(ListAkunPetugas::class)->callTableAction('edit', $officer, data: [
            'name' => 'Juru Bayar Fiktif', 'nip' => $officer->nip, 'role' => 'juru_bayar',
        ])->assertHasNoTableActionErrors();

        $officer->refresh();
        $this->assertSame('juru_bayar', $officer->role);
        $this->assertNull($officer->unit_pinjaman_id);
        $this->assertTrue(Hash::check('Sementara-Akun-123', $officer->password));
        auth()->logout();
        $this->flushSession();
        $this->withSession(['captcha_answer' => 'ABC123', 'captcha_answer_created_at' => now()->timestamp])
            ->post('/login', ['member_id' => $officer->nip, 'password' => 'Sementara-Akun-123', 'captcha' => 'ABC123'])
            ->assertRedirect(route('password.edit'));
        $this->assertAuthenticatedAs($officer);
    }

    public function test_admin_can_disable_a_duplicate_chair_and_cannot_assign_or_reactivate_a_second_chair(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $chair = $this->loanOfficer('ketua_primkop');
        $duplicate = $this->loanOfficer('ketua_primkop');
        $officer = $this->loanOfficer('juru_bayar');
        $this->actingAs($admin);

        Livewire::test(ListAkunPetugas::class)->assertTableActionVisible('disable', $duplicate)
            ->callTableAction('disable', $duplicate)->assertHasNoTableActionErrors();
        $this->assertFalse($duplicate->refresh()->hasStaffAccess());
        $this->assertTrue($chair->refresh()->hasStaffAccess());

        Livewire::test(ListAkunPetugas::class)->callTableAction('reactivate', $duplicate, data: $this->passwordFields('Sementara-Ketua-123'))
            ->assertHasTableActionErrors(['password']);
        $data = ['name' => $officer->name, 'nip' => $officer->nip, 'role' => 'ketua_primkop'];
        Livewire::test(ListAkunPetugas::class)->callTableAction('edit', $officer, data: $data)
            ->assertHasTableActionErrors(['role']);
        $this->assertSame('juru_bayar', $officer->refresh()->role);

        Livewire::test(ListAkunPetugas::class)->callTableAction('disable', $chair)->assertHasNoTableActionErrors();
        Livewire::test(ListAkunPetugas::class)->callTableAction('reactivate', $duplicate, data: $this->passwordFields('Sementara-Ketua-123'))
            ->assertHasNoTableActionErrors();
        $this->assertFalse($chair->refresh()->hasStaffAccess());
        $this->assertTrue($duplicate->refresh()->hasStaffAccess());
    }

    public function test_console_can_provision_one_active_chair_and_rejects_a_second(): void
    {
        $this->artisan('pinjaman:buat-petugas')
            ->expectsChoice('Peran petugas', 'ketua_primkop', [...User::LOAN_OFFICER_ROLES, 'Admin Toko'])
            ->expectsQuestion('Nama petugas', 'Ketua Fiktif Pertama')
            ->expectsQuestion('Username petugas', 'KETUA-FIKTIF-01')
            ->expectsQuestion('Kata sandi sementara (minimal 8 karakter)', 'Sandi8xy')
            ->assertSuccessful();
        $this->assertDatabaseHas('users', ['nip' => 'KETUA-FIKTIF-01', 'role' => 'ketua_primkop', 'must_change_password' => true]);

        $this->artisan('pinjaman:buat-petugas')
            ->expectsChoice('Peran petugas', 'ketua_primkop', [...User::LOAN_OFFICER_ROLES, 'Admin Toko'])
            ->expectsQuestion('Nama petugas', 'Ketua Fiktif Kedua')
            ->expectsQuestion('Username petugas', 'KETUA-FIKTIF-02')
            ->expectsQuestion('Kata sandi sementara (minimal 8 karakter)', 'Sementara-Ketua-456')
            ->expectsOutputToContain('Sudah ada Ketua Primkop aktif.')
            ->assertFailed();
        $this->assertDatabaseMissing('users', ['nip' => 'KETUA-FIKTIF-02']);
    }

    public function test_console_rejects_a_temporary_password_shorter_than_eight_characters(): void
    {
        $this->artisan('pinjaman:buat-petugas')
            ->expectsChoice('Peran petugas', 'juru_bayar', [...User::LOAN_OFFICER_ROLES, 'Admin Toko'])
            ->expectsQuestion('Nama petugas', 'Petugas Fiktif')
            ->expectsQuestion('Username petugas', 'PETUGAS-FIKTIF')
            ->expectsQuestion('Kata sandi sementara (minimal 8 karakter)', 'Sandi7x')
            ->expectsOutputToContain('Kata sandi sementara minimal 8 karakter.')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['nip' => 'PETUGAS-FIKTIF']);
    }

    public function test_reset_and_deactivation_revoke_sessions_and_reactivation_requires_a_new_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $officer = $this->loanOfficer('juru_bayar');
        $this->actingAs($admin);
        config(['session.driver' => 'database']);

        $oldToken = $officer->remember_token;
        $this->storeSession($officer, 'officer-before-reset');
        $this->storeSession($admin, 'admin-session');
        Livewire::test(ListAkunPetugas::class)->callTableAction('resetPassword', $officer, data: $this->passwordFields('Sementara-Reset-456'))
            ->assertHasNoTableActionErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'officer-before-reset']);
        $this->assertDatabaseHas('sessions', ['id' => 'admin-session']);
        $this->assertNotSame($oldToken, $officer->refresh()->remember_token);
        $this->assertTrue(Hash::check('Sementara-Reset-456', $officer->password));
        $this->assertTrue($officer->must_change_password);

        $this->storeSession($officer, 'officer-before-disable');
        Livewire::test(ListAkunPetugas::class)->callTableAction('disable', $officer)->assertHasNoTableActionErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'officer-before-disable']);
        $this->assertNotNull($officer->refresh()->loan_officer_disabled_at);
        $this->assertFalse($officer->hasStaffAccess());
        $this->actingAs($officer)->get('/admin/pinjaman')->assertForbidden();
        $this->get(route('password.edit'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($admin);
        Livewire::test(ListAkunPetugas::class)->callTableAction('reactivate', $officer, data: $this->passwordFields('Sementara-Reset-456'))
            ->assertHasTableActionErrors(['password']);
        $this->assertNotNull($officer->refresh()->loan_officer_disabled_at);
        Livewire::test(ListAkunPetugas::class)->callTableAction('reactivate', $officer, data: $this->passwordFields('Sementara-Aktif-789'))
            ->assertHasNoTableActionErrors();
        $this->assertTrue($officer->refresh()->hasStaffAccess());
        $this->assertTrue($officer->must_change_password);
        $this->assertFalse(Hash::check('Sementara-Reset-456', $officer->password));
        $this->assertTrue(Hash::check('Sementara-Aktif-789', $officer->password));
    }

    public function test_disabled_officer_cannot_sign_in_with_the_correct_password(): void
    {
        $officer = $this->loanOfficer('juru_bayar');
        $officer->forceFill(['loan_officer_disabled_at' => now()])->save();

        $this->withSession(['captcha_answer' => 'ABC123', 'captcha_answer_created_at' => now()->timestamp])
            ->from('/login')->post('/login', ['member_id' => $officer->nip, 'password' => 'password', 'captcha' => 'ABC123'])
            ->assertRedirect('/login')->assertSessionHasErrors(['member_id' => 'Username atau password tidak sesuai']);
        $this->assertGuest();
    }

    public function test_admin_can_reset_the_chairs_password_and_the_chair_can_replace_it_after_sign_in(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $chair = $this->loanOfficer('ketua_primkop');
        $temporaryPassword = 'Sandi8xy';

        $this->actingAs($admin)->get('/admin/akun-petugas')->assertOk()->assertSee('Atur ulang kata sandi');
        Livewire::test(ListAkunPetugas::class)->callTableAction('resetPassword', $chair, data: $this->passwordFields('Sandi7x'))
            ->assertHasTableActionErrors(['password']);
        Livewire::test(ListAkunPetugas::class)->assertTableActionVisible('resetPassword', $chair)
            ->callTableAction('resetPassword', $chair, data: $this->passwordFields($temporaryPassword))
            ->assertHasNoTableActionErrors();

        auth()->logout();
        $this->flushSession();
        $this->withSession(['captcha_answer' => 'ABC123', 'captcha_answer_created_at' => now()->timestamp])
            ->post('/login', ['member_id' => $chair->nip, 'password' => $temporaryPassword, 'captcha' => 'ABC123'])
            ->assertRedirect('/ganti-password');
        $this->post('/ganti-password', $this->passwordFields('SandiTetap-Uji-2026'))
            ->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect(route('filament.admin.pages.monitoring-ketua'));
        $this->get('/admin/pinjaman')->assertOk();
        $this->assertFalse($chair->refresh()->must_change_password);
        $this->assertTrue(Hash::check('SandiTetap-Uji-2026', $chair->password));
    }

    public function test_reset_password_works_before_the_officer_deactivation_migration_is_applied(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('loan_officer_disabled_at'));
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $chair = $this->loanOfficer('ketua_primkop');
        $this->actingAs($admin);

        Livewire::test(ListAkunPetugas::class)->callTableAction('resetPassword', $chair, data: $this->passwordFields('Sementara-Uji-Lama-2026'))
            ->assertHasNoTableActionErrors();

        $this->assertTrue(Hash::check('Sementara-Uji-Lama-2026', $chair->refresh()->password));
        $this->assertTrue($chair->must_change_password);
    }

    private function passwordFields(string $password): array
    {
        return ['password' => $password, 'password_confirmation' => $password];
    }

    private function storeSession(User $user, string $sessionId): void
    {
        DB::table('sessions')->insert(['id' => $sessionId, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    }
}
