<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminShuEstablishmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_guest_member_and_changed_password_guards_are_preserved(): void
    {
        $this->get('/admin/shu')->assertRedirect('/login');
        $member = User::factory()->create(['role' => 'anggota', 'must_change_password' => false]);
        $this->actingAs($member)->get('/admin/shu')->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => true]);
        $this->actingAs($admin)->get('/admin/shu')->assertRedirect('/ganti-password');
    }
}
