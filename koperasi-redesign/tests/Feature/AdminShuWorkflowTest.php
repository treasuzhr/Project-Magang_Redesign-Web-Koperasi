<?php

namespace Tests\Feature;

use App\MemberOverview;
use App\Models\User;
use Database\Seeders\CooperativeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminShuWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_shu_seed_is_idempotent_and_existing_settled_results_remain_available(): void
    {
        $this->withoutVite();
        $this->seed(CooperativeDemoSeeder::class);
        $before = DB::table('shu_anggotas')->where('anggota_id', function ($query): void {
            $query->select('anggotas.id')->from('anggotas')
                ->join('users', 'users.id', '=', 'anggotas.user_id')
                ->where('users.nip', CooperativeDemoSeeder::ANGGOTA_NIP);
        })->count();

        $this->seed(CooperativeDemoSeeder::class);
        $this->assertSame($before, DB::table('shu_anggotas')->where('anggota_id', function ($query): void {
            $query->select('anggotas.id')->from('anggotas')
                ->join('users', 'users.id', '=', 'anggotas.user_id')
                ->where('users.nip', CooperativeDemoSeeder::ANGGOTA_NIP);
        })->count());

        $user = User::where('nip', CooperativeDemoSeeder::ANGGOTA_NIP)->firstOrFail();
        $user->update(['must_change_password' => false]);
        $member = $user->anggota;
        $this->actingAs($user)->get('/anggota/shu')->assertOk()->assertViewHas('rows', fn (array $rows): bool => $rows !== []);
        $this->assertNotNull(app(MemberOverview::class)->latestShu($member));
    }
}
