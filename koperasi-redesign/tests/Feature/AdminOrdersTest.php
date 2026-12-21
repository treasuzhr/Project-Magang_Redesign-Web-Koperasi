<?php

namespace Tests\Feature;

use App\AdminOrders;
use App\Filament\Pages\MonitoringMart;
use App\Filament\Resources\Pesanans\Pages\ListPesanans;
use App\Filament\Resources\Pesanans\Pages\ViewPesanan;
use App\Filament\Resources\Pesanans\PesananResource;
use App\Models\Anggota;
use App\Models\Pesanan;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    private function admin(): User
    {
        $user = User::factory()->create(['role' => 'admin_market', 'must_change_password' => false]);
        $this->actingAs($user);

        return $user;
    }

    private function order(string $status = 'baru'): Pesanan
    {
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
        $order = $member->pesanans()->create(['kode' => fake()->unique()->numerify('ADM-ORD-########'), 'status' => $status, 'total' => 14000, 'tanggal' => '2025-01-01 10:00:00']);
        $order->items()->create(['nama' => 'Barang fiktif', 'harga' => 7000, 'qty' => 2, 'subtotal' => 14000]);

        return $order;
    }

    public function test_admin_actions_follow_workflow_and_member_order_status_changes(): void
    {
        $admin = $this->admin();
        $order = $this->order();
        $before = $order->items()->get()->toArray();
        Livewire::test(ListPesanans::class)->searchTable($order->kode)->assertCanSeeTableRecords([$order])->callTableAction('diproses', $order)->assertHasNoTableActionErrors();
        $this->assertSame('diproses', $order->fresh()->status);
        Livewire::test(ViewPesanan::class, ['record' => (string) $order->id])->callAction('siap')->assertHasNoActionErrors();
        $this->actingAs($order->anggota->user)->get('/anggota/pesanan/'.$order->id)->assertOk()->assertSee('Siap diambil');
        $this->actingAs($admin);
        Livewire::test(ViewPesanan::class, ['record' => (string) $order->id])->callAction('selesai')->assertHasNoActionErrors();
        $this->assertSame('selesai', $order->fresh()->status);
        $this->assertSame('2025-01-01 10:00:00', $order->fresh()->tanggal->format('Y-m-d H:i:s'));
        $this->assertSame(14000, $order->fresh()->total);
        $this->assertSame($before, $order->items()->get()->toArray());
        $this->actingAs($order->anggota->user)->get('/anggota/pesanan/'.$order->id)->assertOk()->assertSee('Selesai');
        $response = $this->get('/anggota/pesanan?status=selesai')->assertOk()->assertSee('Selesai');
        $this->assertContains($order->id, array_column($response->viewData('rows'), 'id'));
    }

    public function test_each_allowed_cancellation_is_final_and_skipped_or_repeated_transitions_fail(): void
    {
        $this->admin();
        $service = app(AdminOrders::class);
        foreach (['baru', 'diproses', 'siap'] as $status) {
            $order = $this->order($status);
            $service->transition($order, 'batal');
            $this->assertSame('batal', $order->status);
            foreach (Pesanan::STATUSES as $target) {
                try {
                    $service->transition($order, $target);
                    $this->fail('Pesanan batal tidak boleh dilanjutkan.');
                } catch (ValidationException $exception) {
                    $this->assertArrayHasKey('status', $exception->errors());
                }
            }
        }
        foreach (Pesanan::STATUSES as $status) {
            foreach (Pesanan::STATUSES as $target) {
                if (in_array($target, AdminOrders::TRANSITIONS[$status], true)) {
                    continue;
                }
                $order = $this->order($status);
                try {
                    $service->transition($order, $target);
                    $this->fail('Transisi tidak berurutan harus ditolak.');
                } catch (ValidationException) {
                    $this->assertSame($status, $order->fresh()->status);
                }
            }
        }
    }

    public function test_admin_lists_filter_and_show_read_only_item_snapshots(): void
    {
        $this->admin();
        $one = $this->order();
        $two = $this->order('selesai');
        Livewire::test(ListPesanans::class)->set('activeTab', 'baru')->assertCanSeeTableRecords([$one])->assertCanNotSeeTableRecords([$two]);
        Livewire::test(ListPesanans::class)->searchTable($one->anggota->nama)->assertCanSeeTableRecords([$one]);
        $this->get('/admin/pesanan/'.$one->id)->assertOk()->assertSee('Barang fiktif');
        $this->assertFalse(PesananResource::canEdit($one));
        $this->assertFalse(PesananResource::canCreate());
    }

    public function test_new_orders_are_sorted_by_newest_record_first_even_when_backdated(): void
    {
        $this->admin();
        $older = $this->order();
        $newer = $this->order();
        $newer->update(['tanggal' => $older->tanggal->copy()->subDay()]);

        Livewire::test(ListPesanans::class)->assertCanSeeTableRecords([$newer, $older], inOrder: true);
    }

    public function test_order_date_filter_includes_the_full_local_day_and_respects_the_active_tab(): void
    {
        $this->admin();
        $inside = $this->order();
        $inside->update(['tanggal' => '2025-01-01 17:00:00']);
        $atEnd = $this->order();
        $atEnd->update(['tanggal' => '2025-01-02 16:59:59']);
        $before = $this->order();
        $before->update(['tanggal' => '2025-01-01 16:59:59']);
        $after = $this->order();
        $after->update(['tanggal' => '2025-01-02 17:00:00']);
        $complete = $this->order('selesai');
        $complete->update(['tanggal' => '2025-01-02 08:00:00']);
        $range = ['dari' => '2025-01-02', 'sampai' => '2025-01-02'];

        $table = Livewire::test(ListPesanans::class)->filterTable('tanggal', $range)
            ->assertCanSeeTableRecords([$inside, $atEnd])
            ->assertCanNotSeeTableRecords([$before, $after, $complete])
            ->assertActionHasUrl('export', route('admin.export.pesanan', ['status' => 'baru'] + $range));
        $this->assertNull($table->instance()->getTable()->getFilter('status'));
    }

    public function test_order_timestamps_are_displayed_in_jakarta_without_changing_stored_values(): void
    {
        $this->admin();
        $order = $this->order('selesai');
        $order->update(['tanggal' => '2026-02-01 20:30:00', 'selesai_pada' => '2026-02-02 02:15:00']);

        $this->get('/admin/pesanan?tab=selesai')->assertOk()->assertSee('02 Feb 2026 03:30');
        $this->get('/admin/pesanan/'.$order->id)->assertOk()
            ->assertSee('02 Feb 2026 03:30')
            ->assertSee('02 Feb 2026 09:15');

        $this->assertSame('2026-02-01 20:30:00', $order->refresh()->getRawOriginal('tanggal'));
        $this->assertSame('2026-02-02 02:15:00', $order->getRawOriginal('selesai_pada'));
    }

    public function test_market_report_filters_past_orders_by_jakarta_calendar_date(): void
    {
        $this->admin();
        $this->travelTo(now()->setDate(2025, 2, 6)->setTime(4, 0));
        $this->order('selesai')->update([
            'total' => 30000,
            'tanggal' => '2025-02-04 16:59:59',
            'selesai_pada' => '2025-02-04 17:00:00',
        ]);
        $this->order('selesai')->update([
            'total' => 47000,
            'tanggal' => '2025-02-05 16:59:59',
            'selesai_pada' => '2025-02-05 17:00:00',
        ]);

        Livewire::test(MonitoringMart::class)
            ->assertSee('6 Februari 2025')->assertSee('Rp 47.000')
            ->set('reportDate', '2025-02-05')
            ->assertSee('5 Februari 2025')->assertSee('Rp 30.000')->assertDontSee('Rp 47.000')
            ->assertSee('Stok tersedia saat ini')
            ->set('reportDate', '2025-02-07')
            ->assertSee('Pilih hari ini atau tanggal sebelumnya.');

        $this->get('/admin/monitoring-mart?tanggal=2025-02-05')
            ->assertOk()->assertSee('5 Februari 2025')->assertSee('Rp 30.000');
    }

    public function test_market_access_is_separate_from_system_admin_and_store_head_monitoring(): void
    {
        $market = User::factory()->create(['role' => 'admin_market', 'must_change_password' => false]);
        $this->actingAs($market)->get('/admin/monitoring-mart')->assertOk()->assertSee('Stok tersedia');
        $this->get('/admin/produk/create')->assertOk();
        $this->get('/admin/akun-petugas')->assertForbidden();
        $this->get('/admin/pinjaman')->assertForbidden();

        $systemAdmin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $this->actingAs($systemAdmin)->get('/admin/produk')->assertOk();
        $this->get('/admin/produk/create')->assertForbidden();
        $this->assertSame([], PesananResource::workflowActions());

        $this->actingAs($this->loanUnitHead('toko'))->get('/admin/monitoring-mart')->assertOk()->assertSee('Monitoring Mart');
        $this->get('/admin/produk')->assertForbidden();
        $this->get('/admin/pesanan')->assertForbidden();

        $this->actingAs($this->loanUnitHead())->get('/admin/monitoring-mart')->assertForbidden();
    }

    public function test_members_and_guests_cannot_access_order_administration(): void
    {
        $order = $this->order();
        $this->get('/admin/pesanan')->assertRedirect('/login');
        $this->actingAs($order->anggota->user);
        $this->get('/admin/pesanan')->assertForbidden();
        $this->get('/admin/pesanan/'.$order->id)->assertForbidden();
        $this->expectException(HttpException::class);
        app(AdminOrders::class)->transition($order, 'diproses');
    }
}
