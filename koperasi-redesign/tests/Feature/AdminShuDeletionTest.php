<?php

namespace Tests\Feature;

use App\AdminShu;
use App\Filament\Resources\ShuPeriodes\Pages\ListShuPeriodes;
use App\Filament\Resources\ShuPeriodes\ShuPeriodeResource;
use App\Models\Anggota;
use App\Models\ShuPeriode;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminShuDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_an_admin_can_confirm_deletion_of_a_draft_and_its_results(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $member = Anggota::factory()->create();
        $period = $this->createPeriodWithResults($member, 2090);
        $otherPeriod = $this->createPeriodWithResults($member, 2091);

        Livewire::test(ListShuPeriodes::class)
            ->assertTableActionVisible('deleteDraft', $period)
            ->mountTableAction('deleteDraft', $period)
            ->assertMountedActionModalSee('Hapus periode SHU tahun 2090')
            ->assertMountedActionModalSee('2 baris hasil anggota akan terhapus')
            ->assertMountedActionModalSee('Tindakan ini tidak dapat dibatalkan')
            ->call('callMountedAction')
            ->assertHasNoTableActionErrors()
            ->assertNotified('Periode SHU berhasil dihapus')
            ->assertRedirect(ShuPeriodeResource::getUrl('index'));

        $this->assertDatabaseMissing('shu_periodes', ['id' => $period->id]);
        $this->assertDatabaseMissing('shu_anggotas', ['shu_periode_id' => $period->id]);
        $this->assertDatabaseMissing('shu_komponens', ['shu_periode_id' => $period->id]);
        $this->assertSame(2, $otherPeriod->refresh()->shuAnggotas()->count());
        $this->assertSame(2, $otherPeriod->komponens()->count());
        $this->assertModelExists($member);
        $this->assertDatabaseHas('users', ['id' => $member->user_id]);
    }

    #[TestWith(['ditetapkan', true])]
    #[TestWith(['ditetapkan', false])]
    #[TestWith(['draft', true])]
    public function test_locked_periods_hide_the_action_and_reject_direct_deletion(string $status, bool $hasEstablishmentDate): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $draft = $this->createPeriodWithResults(Anggota::factory()->create(), 2090);
        $locked = $draft->fresh();
        $locked->update(['status' => $status, 'ditetapkan_at' => $hasEstablishmentDate ? now() : null]);

        Livewire::test(ListShuPeriodes::class)
            ->assertTableActionHidden('deleteDraft', $locked)
            ->call('mountAction', 'deleteDraft', [], ['table' => true, 'recordKey' => (string) $locked->id])
            ->assertTableActionNotMounted('deleteDraft');

        $this->assertThrows(
            fn () => app(AdminShu::class)->deleteDraft($draft),
            fn (HttpException $exception): bool => $exception->getStatusCode() === 403,
        );

        $this->assertModelExists($locked);
        $this->assertSame(2, $locked->shuAnggotas()->count());
        $this->assertSame(2, $locked->komponens()->count());
    }

    public function test_a_member_cannot_delete_a_draft_period(): void
    {
        $user = User::factory()->create(['role' => 'anggota', 'must_change_password' => false]);
        $member = Anggota::factory()->for($user)->create();
        $period = $this->createPeriodWithResults($member, 2090);

        $this->actingAs($user)->get('/admin/shu')->assertForbidden();
        $this->assertThrows(
            fn () => app(AdminShu::class)->deleteDraft($period),
            fn (HttpException $exception): bool => $exception->getStatusCode() === 403,
        );

        $this->assertModelExists($period);
        $this->assertSame(2, $period->shuAnggotas()->count());
        $this->assertSame(2, $period->komponens()->count());
    }

    public function test_failure_to_delete_the_period_rolls_back_the_results_and_components(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $period = $this->createPeriodWithResults(Anggota::factory()->create(), 2090);

        ShuPeriode::deleting(function (ShuPeriode $record): bool {
            $this->assertDatabaseMissing('shu_anggotas', ['shu_periode_id' => $record->id]);
            $this->assertDatabaseMissing('shu_komponens', ['shu_periode_id' => $record->id]);

            return false;
        });

        $this->assertThrows(
            fn () => app(AdminShu::class)->deleteDraft($period),
            ValidationException::class,
            'Periode SHU gagal dihapus.',
        );

        $this->assertModelExists($period);
        $this->assertSame(2, $period->shuAnggotas()->count());
        $this->assertSame(2, $period->komponens()->count());
    }

    private function createPeriodWithResults(Anggota $member, int $year): ShuPeriode
    {
        $period = ShuPeriode::create(['tahun' => $year, 'status' => 'draft', 'shu_bersih' => 2000]);

        foreach (['belanja', 'simpanan_sukarela'] as $code) {
            $component = $period->komponens()->create(['kode' => $code, 'unit' => 'toko', 'metode' => 'impor']);
            $period->shuAnggotas()->create([
                'shu_komponen_id' => $component->id,
                'anggota_id' => $member->id,
                'kode_komponen' => $code,
                'shu' => 1000,
            ]);
        }

        return $period;
    }
}
