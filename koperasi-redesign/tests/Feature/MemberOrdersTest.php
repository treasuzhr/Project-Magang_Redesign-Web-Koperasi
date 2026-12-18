<?php

namespace Tests\Feature;

use App\Events\AdminOrderCancelled;
use App\Events\MemberDataChanged;
use App\Models\Anggota;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\User;
use Database\Seeders\CooperativeDemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MemberOrdersTest extends TestCase
{
    use RefreshDatabase;

    private function member(): Anggota
    {
        return Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
    }

    private function order(Anggota $member, string $status = 'baru', string $date = '2025-01-01'): Pesanan
    {
        $order = $member->pesanans()->create(['kode' => fake()->unique()->numerify('ORD-########'), 'status' => $status, 'total' => 7000, 'metode_bayar' => 'potong_gaji', 'tanggal' => $date]);
        $order->items()->create(['nama' => 'Barang contoh', 'harga' => 2000, 'qty' => 2, 'subtotal' => 4000]);
        $order->items()->create(['nama' => 'Barang kedua', 'harga' => 3000, 'qty' => 1, 'subtotal' => 3000]);

        return $order;
    }

    public function test_owner_only_status_filters_server_pagination_and_ordering(): void
    {
        $member = $this->member();
        $other = $this->order($this->member());
        for ($day = 1; $day <= 26; $day++) {
            $this->order($member, 'baru', sprintf('2025-01-%02d', $day));
        }
        $this->order($member, 'selesai');
        $response = $this->actingAs($member->user)->get('/anggota/pesanan?status=baru&per_page=10&page=2')->assertOk();
        $paginator = $response->viewData('paginator');
        $this->assertSame(26, $paginator->total());
        $this->assertCount(10, $response->viewData('rows'));
        $this->assertSame(range(11, 20), array_column($response->viewData('rows'), 'number'));
        $this->assertSame('16 Januari 2025', $response->viewData('rows')[0]['date']);
        $this->assertSame(3, $response->viewData('rows')[0]['item_count']);
        $this->assertNotContains($other->id, array_column($response->viewData('rows'), 'id'));
        parse_str(parse_url($paginator->nextPageUrl(), PHP_URL_QUERY), $query);
        $this->assertSame(['status' => 'baru', 'per_page' => '10', 'page' => '3'], $query);
        $response->assertSee('name="status" value="baru"', false);
        $this->get('/anggota/pesanan?status=batal')->assertOk()->assertSee('Belum ada pesanan.');
        $this->getJson('/anggota/pesanan?status=salah')->assertUnprocessable();
    }

    public function test_order_history_sorts_by_order_date_then_id_descending(): void
    {
        $member = $this->member();
        $latest = $this->order($member, 'baru', '2025-09-17');
        $old = $this->order($member);
        $sameDate = $this->order($member, 'selesai', '2025-09-17');

        $rows = $this->actingAs($member->user)->get('/anggota/pesanan')->assertOk()->viewData('rows');
        $this->assertSame([$sameDate->id, $latest->id, $old->id], array_column($rows, 'id'));
    }

    public function test_empty_order_history_invites_members_to_shop(): void
    {
        $member = $this->member();
        $this->actingAs($member->user)->get('/anggota/pesanan')->assertOk()
            ->assertSee('Belum ada pesanan.')
            ->assertSeeHtml('data-orders-shop href="'.route('products.index').'"');

        $this->order($member);
        $this->get('/anggota/pesanan?status=batal')->assertOk()->assertDontSeeHtml('data-orders-shop');
    }

    public function test_detail_snapshot_items_total_and_foreign_order_404_are_read_only(): void
    {
        $member = $this->member();
        $order = $this->order($member, 'diproses');
        $foreign = $this->order($this->member());
        $before = $order->items()->get()->toArray();
        $response = $this->actingAs($member->user)->get('/anggota/pesanan/'.$order->id)->assertOk()->assertSee('Barang contoh')->assertSee('Diproses')->assertSee('Total pesanan')->assertSee('Rp 7.000');
        $detail = $response->viewData('order');
        $this->assertSame(array_sum(array_column($detail['items'], 'total')), $detail['total']);
        $this->assertSame($order->total, $detail['total']);
        $this->get('/anggota/pesanan/'.$foreign->id.'?anggota_id='.$foreign->anggota_id)->assertNotFound();
        $this->get('/anggota/pesanan/999999')->assertNotFound();
        $this->post('/anggota/pesanan/'.$order->id)->assertStatus(405);
        $this->assertSame($before, $order->items()->get()->toArray());
        $empty = $member->pesanans()->create(['kode' => 'EMPTY', 'status' => 'baru', 'total' => 0, 'tanggal' => '2025-01-01', 'metode_bayar' => 'potong_gaji']);
        $this->get('/anggota/pesanan/'.$empty->id)->assertOk()->assertSee('Detail belum tersedia.');
    }

    public function test_order_detail_uses_the_linked_products_database_photo(): void
    {
        Storage::fake('public');
        $member = $this->member();
        $photo = UploadedFile::fake()->image('produk.png')->storeAs('produk', 'produk.png', 'public');
        $product = Produk::create(['nama' => 'Barang bergambar', 'harga' => 2000, 'aktif' => true, 'foto' => $photo]);
        $order = $member->pesanans()->create([
            'kode' => 'ORD-IMAGE', 'status' => 'baru', 'total' => 2000, 'tanggal' => '2025-01-01',
        ]);
        $order->items()->create([
            'produk_id' => $product->id, 'nama' => $product->nama, 'harga' => 2000, 'qty' => 1, 'subtotal' => 2000,
        ]);

        $this->actingAs($member->user)->get('/anggota/pesanan/'.$order->id)
            ->assertOk()
            ->assertSee(Storage::disk('public')->url($photo), false);
    }

    public function test_member_can_cancel_a_new_order_and_notify_the_admin_queue_once(): void
    {
        Event::fake([AdminOrderCancelled::class, MemberDataChanged::class]);
        $member = $this->member();
        $order = $this->order($member);
        $detail = route('anggota.pesanan.detail', ['id' => $order->id]);
        $cancel = route('anggota.pesanan.cancel', ['id' => $order->id]);

        $this->actingAs($member->user)->get($detail)->assertOk()
            ->assertSeeHtml('<dialog')
            ->assertSeeHtml('action="'.$cancel.'"');
        $this->post($cancel)->assertRedirect($detail)->assertSessionHas('status', 'Pesanan berhasil dibatalkan.');
        $this->assertSame('batal', $order->refresh()->status);
        $this->assertSame(2, $order->items()->count());

        $this->get($detail)->assertOk()->assertSeeHtml('data-order-status="batal"')->assertDontSeeHtml('action="'.$cancel.'"');
        $this->get(route('anggota.pesanan.index', ['status' => 'batal']))->assertOk()->assertSeeHtml('data-order-status="batal"');
        $this->postJson($cancel)->assertUnprocessable()->assertJsonValidationErrors('status');

        Event::assertDispatchedOnce(AdminOrderCancelled::class);
        Event::assertDispatchedOnce(MemberDataChanged::class);
        Event::assertDispatched(MemberDataChanged::class, fn (MemberDataChanged $event): bool => $event->broadcastOn()->name === 'private-anggota.'.$member->id
            && $event->broadcastWith() === ['type' => 'order.batal', 'id' => $order->id]);
        Event::assertDispatched(AdminOrderCancelled::class, fn (AdminOrderCancelled $event): bool => $event->broadcastOn()->name === 'private-admin.antrean'
            && $event->broadcastAs() === 'queue.created'
            && $event->broadcastWith() === ['type' => 'orders', 'id' => $order->id, 'label' => 'Pesanan dibatalkan']);
    }

    public function test_cancellation_rejects_other_owners_guests_admins_and_non_new_orders(): void
    {
        Event::fake([AdminOrderCancelled::class]);
        $member = $this->member();
        $foreign = $this->order($this->member());
        $foreignCancel = route('anggota.pesanan.cancel', ['id' => $foreign->id]);

        $this->post($foreignCancel)->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]))
            ->post($foreignCancel)->assertForbidden();
        $this->actingAs($member->user)->post($foreignCancel, ['anggota_id' => $foreign->anggota_id])->assertNotFound();
        $this->assertSame('baru', $foreign->refresh()->status);

        foreach (['diproses', 'siap', 'selesai', 'batal'] as $status) {
            $order = $this->order($member, $status);
            $cancel = route('anggota.pesanan.cancel', ['id' => $order->id]);
            $this->get(route('anggota.pesanan.detail', ['id' => $order->id]))->assertOk()->assertDontSeeHtml('action="'.$cancel.'"');
            $this->postJson($cancel)->assertUnprocessable()->assertJsonValidationErrors('status');
            $this->assertSame($status, $order->refresh()->status);
        }

        Event::assertNotDispatched(AdminOrderCancelled::class);
    }

    public function test_demo_orders_eager_load_without_query_per_item(): void
    {
        $this->seed(CooperativeDemoSeeder::class);
        $user = User::where('nip', CooperativeDemoSeeder::ANGGOTA_NIP)->firstOrFail();
        $user->update(['must_change_password' => false]);
        Model::preventLazyLoading();
        try {
            $response = $this->actingAs($user)->get('/anggota/pesanan')->assertOk();
            $this->assertSame($user->anggota->pesanans()->count(), $response->viewData('paginator')->total());
            foreach ($response->viewData('rows') as $row) {
                $detail = $this->get('/anggota/pesanan/'.$row['id'])->assertOk()->viewData('order');
                $this->assertSame($row['total'], $detail['total']);
            }
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    public function test_guest_and_admin_cannot_access_orders(): void
    {
        foreach (['/anggota/pesanan', '/anggota/pesanan/1'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        foreach (['/anggota/pesanan', '/anggota/pesanan/1'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }
}
