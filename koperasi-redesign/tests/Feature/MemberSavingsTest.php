<?php

namespace Tests\Feature;

use App\MemberOverview;
use App\Models\Anggota;
use App\Models\SimpananTransaksi;
use App\Models\User;
use Database\Seeders\CooperativeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MemberSavingsTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $name = 'Anggota Fiktif Pemilik'): Anggota
    {
        return Anggota::factory()->create([
            'user_id' => User::factory()->create(['name' => $name, 'must_change_password' => false])->id,
            'nama' => $name,
        ]);
    }

    private function transaction(Anggota $member, string $jenis, string $tipe, int $nominal, string $date = '2025-01-01'): SimpananTransaksi
    {
        return $member->simpananTransaksis()->create([
            'jenis' => $jenis, 'tipe' => $tipe, 'nominal' => $nominal, 'tanggal' => $date, 'sumber' => 'manual',
        ]);
    }

    public function test_demo_login_and_all_tabs_use_the_seeded_member_data(): void
    {
        $this->seed(CooperativeDemoSeeder::class);
        $user = User::where('nip', CooperativeDemoSeeder::ANGGOTA_NIP)->firstOrFail();
        $user->update(['must_change_password' => false]);
        $this->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp])->post('/login', [
            'member_id' => $user->nip, 'password' => CooperativeDemoSeeder::PASSWORD, 'captcha' => 'AB2CDE',
        ])->assertRedirect('/anggota');
        $this->get('/anggota/simpanan')->assertRedirect('/anggota/simpanan/pokok');
        foreach (['pokok', 'wajib', 'sukarela', 'sukarela-nabung', 'khusus', 'setor', 'tarik'] as $type) {
            $response = $this->get('/anggota/simpanan/'.$type)->assertOk();
            $response->assertViewHas('summary', ['pokok' => 100000, 'wajib' => 1200000, 'sukarela' => 50000, 'khusus' => 0])
                ->assertViewHas('totalSimpanan', 1350000)->assertDontSee('data-member-table=', false);
            $this->assertSame($user->nip, $response->viewData('member')['nip']);
            $this->assertSame(['Pokok', 'Wajib', 'Sukarela', 'Nabung', 'Khusus', 'Setor', 'Tarik'], array_column($response->viewData('tabs'), 'label'));
            if ($type === 'pokok') {
                $this->assertSame(2025, $response->viewData('rows')[0]['year']);
                $response->assertSee('Desember')->assertSee('Rp 100.000');
            } elseif ($type === 'khusus') {
                $response->assertSee('Belum ada data.');
            } elseif ($type === 'tarik') {
                $response->assertSee('Belum ada pengajuan tarik.');
            } elseif ($type === 'sukarela') {
                $this->assertSame('-', $response->viewData('rows')[0]['deposits']);
                $this->assertSame(25000, $response->viewData('rows')[0]['withdrawals']);
                $this->assertSame(2026, $response->viewData('rows')[0]['year']);
                $response->assertSee('Rp 25.000')->assertDontSee('Rp -25.000');
            } elseif ($type === 'sukarela-nabung') {
                $this->assertSame(600000, $response->viewData('savingsSummary')['value']);
                $this->assertSame([450000, 150000], array_column($response->viewData('rows'), 'amount'));
            } else {
                $expected = match ($type) {
                    'wajib' => 1100000, 'setor' => 75000
                };
                $this->assertSame($expected, $response->viewData('rows')[0]['amount']);
                $this->assertSame($type === 'setor' ? 2025 : 2026, $response->viewData('rows')[0]['year']);
            }
        }
    }

    public function test_savings_balance_subtracts_withdrawals_for_every_type(): void
    {
        $member = $this->member();
        foreach (['pokok', 'wajib', 'sukarela', 'khusus'] as $type) {
            $this->transaction($member, $type, 'setor', 100000);
            $this->transaction($member, $type, 'tarik', 25000);
        }
        $this->actingAs($member->user)->get('/anggota/simpanan/sukarela')->assertOk()
            ->assertViewHas('summary', ['pokok' => 75000, 'wajib' => 75000, 'sukarela' => 75000, 'khusus' => 75000])
            ->assertViewHas('totalSimpanan', 300000)->assertSeeText('Rp 75.000');
        $this->assertSame(75000, $this->get('/anggota/simpanan/pokok')->viewData('savingsSummary')['value']);
    }

    public function test_nabung_recap_and_detail_show_only_the_members_effective_deposits(): void
    {
        $member = $this->member();
        $this->transaction($member, 'sukarela', 'setor', 125000);
        $originalDashboard = app(MemberOverview::class)->dashboard($member);
        $kind = SimpananTransaksi::SUKARELA_NABUNG;
        foreach (range(2015, 2025) as $year) {
            $this->transaction($member, $kind, 'setor', 50000, $year.'-01-05');
        }
        $recent = $this->transaction($member, $kind, 'setor', 100000, '2025-03-17');
        $corrected = $this->transaction($member, $kind, 'setor', 250000, '2025-05-01');
        $this->transaction($member, $kind, 'tarik', 250000, '2025-05-01')->update(['koreksi_dari_id' => $corrected->id]);
        $other = $this->member('Anggota Fiktif Lain');
        $this->transaction($other, $kind, 'setor', 999000, '2025-06-01');

        $list = $this->actingAs($member->user)->get('/anggota/simpanan/sukarela-nabung?anggota_id='.$other->id)
            ->assertOk()->assertSeeText('Riwayat nabung per tahun.')
            ->assertSeeText('Saldo Nabung')->assertSeeText('Rp 650.000')->assertDontSeeText('Rp 999.000');
        $this->assertSame(10, $list->viewData('paginator')->perPage());
        $this->assertSame(11, $list->viewData('paginator')->total());
        $this->assertSame(150000, $list->viewData('rows')[0]['amount']);
        $this->assertStringContainsString('/anggota/simpanan/sukarela-nabung/2025', $list->viewData('rows')[0]['action_url']);

        $detail = $this->get('/anggota/simpanan/sukarela-nabung/2025?anggota_id='.$other->id)->assertOk()
            ->assertSeeText('Detail tahun')->assertSeeText('Kembali')->assertSeeText('Rp 100.000')->assertDontSeeText('Rp 250.000');
        $this->assertCount(2, $detail->viewData('rows'));
        $this->assertSame($recent->id, $detail->viewData('rows')[0]['id']);
        $this->assertSame(['No.', 'Bulan', 'Tanggal', 'Transaksi', 'Jumlah'], array_column($detail->viewData('columns'), 'label'));
        $this->get('/anggota/simpanan/sukarela-nabung/2026')->assertOk()->assertSeeText('Belum ada transaksi Nabung.');
        $this->get('/anggota/simpanan/tarik')->assertOk()->assertViewHas('withdrawalBalances', ['sukarela' => 125000, $kind => 650000]);
        $this->assertSame($originalDashboard, app(MemberOverview::class)->dashboard($member));
    }

    public function test_query_filters_redirect_and_keep_year_type_and_page_size(): void
    {
        $member = $this->member();
        $this->transaction($member, 'sukarela', 'setor', 100000, '2024-01-01');
        $this->transaction($member, 'sukarela', 'tarik', 25000, '2025-01-01');
        $this->actingAs($member->user)->get('/anggota/simpanan?jenis=sukarela&tipe=tarik&tahun=2025&per_page=25')
            ->assertRedirect(route('anggota.simpanan.tab', ['tipe' => 'tarik', 'tahun' => 2025, 'per_page' => 25, 'jenis' => 'sukarela']));
        $response = $this->get('/anggota/simpanan/pokok?jenis=sukarela&tipe=tarik&tahun=2025&per_page=25')->assertOk();
        $this->assertSame('sukarela', $response->viewData('jenis'));
        $this->assertSame([2025], array_column($response->viewData('rows'), 'year'));
        $this->assertSame('-', $response->viewData('rows')[0]['deposits']);
        $this->assertSame(25000, $response->viewData('rows')[0]['withdrawals']);
        $response->assertSee('Rp 25.000')->assertDontSee('Rp -25.000')->assertSee('tipe=tarik', false);
        $detail = $this->get('/anggota/simpanan/sukarela/2025?tipe=tarik&per_page=25')->assertOk();
        $this->assertSame(1, $detail->viewData('paginator')->total());
        $this->assertSame(75000, $detail->viewData('rows')[0]['running_balance']);
    }

    public function test_detail_pagination_runs_on_server_and_preserves_filters_and_row_numbers(): void
    {
        $member = $this->member();
        $this->transaction($member, 'sukarela', 'setor', 100000, '2024-12-31');
        for ($day = 1; $day <= 26; $day++) {
            $this->transaction($member, 'sukarela', 'setor', $day * 1000, sprintf('2025-01-%02d', $day));
        }
        $this->transaction($member, 'sukarela', 'tarik', 500, '2025-01-15');
        $response = $this->actingAs($member->user)->get('/anggota/simpanan/sukarela/2025?tipe=setor&per_page=10&page=2')->assertOk();
        $paginator = $response->viewData('paginator');
        $this->assertSame(26, $paginator->total());
        $this->assertSame(2, $paginator->currentPage());
        $this->assertCount(10, $response->viewData('rows'));
        $this->assertSame(range(11, 20), array_column($response->viewData('rows'), 'number'));
        $this->assertSame(16000, $response->viewData('rows')[0]['amount']);
        $this->assertSame(235500, $response->viewData('rows')[0]['running_balance']);
        parse_str(parse_url($paginator->nextPageUrl(), PHP_URL_QUERY), $next);
        $this->assertSame(['tipe' => 'setor', 'per_page' => '10', 'page' => '3'], $next);
        $response->assertSee('Menampilkan 11-20 dari 26 data')->assertSee('rel="next"', false)->assertDontSee('data-member-table=', false);
        $this->assertSame(10, substr_count($response->getContent(), '<tr data-table-row>'));
        $last = $this->get('/anggota/simpanan/sukarela/2025?tipe=setor&per_page=10&page=3')->assertOk();
        $this->assertCount(6, $last->viewData('rows'));
        $this->assertSame(26, $last->viewData('rows')[5]['number']);
    }

    public function test_running_balance_is_partitioned_and_keeps_opening_balances_before_filters(): void
    {
        $member = $this->member();
        $other = $this->member('Anggota Fiktif Lain');
        $first = $this->transaction($member, 'sukarela', 'setor', 100, '2024-01-01');
        $withdrawal = $this->transaction($member, 'sukarela', 'tarik', 30, '2024-01-01');
        $third = $this->transaction($member, 'sukarela', 'setor', 50, '2024-01-01');
        $last = $this->transaction($member, 'sukarela', 'setor', 20, '2025-01-01');
        $this->transaction($member, 'wajib', 'setor', 999000, '2023-01-01');
        $this->transaction($other, 'sukarela', 'setor', 888000, '2023-01-01');
        $overview = app(MemberOverview::class);
        DB::enableQueryLog();
        $rows = $overview->savingsHistory($member, 'sukarela')->items();
        $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
        DB::disableQueryLog();
        $this->assertSame([$last->id, $third->id, $withdrawal->id, $first->id], array_column($rows, 'id'));
        $this->assertSame([140, 120, 70, 100], array_column($rows, 'running_balance'));
        $this->assertStringContainsString('OVER (PARTITION BY jenis ORDER BY tanggal, id ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW)', $queries);
        $filtered = $overview->savingsHistory($member, 'sukarela', 'tarik', 2024)->items();
        $this->assertSame(70, $filtered[0]['running_balance']);
        $this->assertSame(-30, $filtered[0]['amount']);
        $this->assertSame(140, $overview->savingsHistory($member, 'sukarela', 'setor', 2025)->items()[0]['running_balance']);
    }

    public function test_annual_recap_uses_sql_net_amounts_and_server_pagination(): void
    {
        $member = $this->member();
        for ($year = 2010; $year <= 2024; $year++) {
            $this->transaction($member, 'wajib', 'setor', $year * 100, $year.'-01-01');
        }
        $this->transaction($member, 'wajib', 'tarik', 20000, '2024-02-01');
        $first = $this->actingAs($member->user)->get('/anggota/simpanan/wajib')->assertOk();
        $this->assertSame(15, $first->viewData('paginator')->total());
        $this->assertSame(182400, $first->viewData('rows')[0]['amount']);
        $this->assertCount(10, $first->viewData('rows'));
        $last = $this->get('/anggota/simpanan/wajib?page=2&per_page=10')->assertOk();
        $this->assertSame([2014, 2013, 2012, 2011, 2010], array_column($last->viewData('rows'), 'year'));
        $this->assertSame(range(11, 15), array_column($last->viewData('rows'), 'number'));
        $filtered = $this->get('/anggota/simpanan/wajib?tahun=2024')->assertOk();
        $this->assertSame(1, $filtered->viewData('paginator')->total());
        $this->assertSame(182400, $filtered->viewData('rows')[0]['amount']);
    }

    public function test_savings_history_shows_newest_years_and_transactions_first(): void
    {
        $member = $this->member();
        $latest = $this->transaction($member, 'sukarela', 'setor', 100, '2025-09-17');
        $this->transaction($member, 'sukarela', 'setor', 100, '2024-12-31');
        $old = $this->transaction($member, 'sukarela', 'setor', 100, '2025-01-01');
        $sameDate = $this->transaction($member, 'sukarela', 'setor', 100, '2025-09-17');

        $years = $this->actingAs($member->user)->get('/anggota/simpanan/sukarela')->assertOk()->viewData('rows');
        $this->assertSame([2025, 2024], array_column($years, 'year'));
        $transactions = $this->get('/anggota/simpanan/sukarela/2025')->assertOk()->viewData('rows');
        $this->assertSame([$sameDate->id, $latest->id, $old->id], array_column($transactions, 'id'));
    }

    public function test_only_logged_in_member_transactions_and_profile_are_used(): void
    {
        $member = $this->member('Anggota Fiktif Pemilik');
        $other = $this->member('Anggota Fiktif Rahasia');
        $own = $this->transaction($member, 'sukarela', 'setor', 123000);
        $this->transaction($other, 'sukarela', 'setor', 987654321);
        $this->transaction($other, 'sukarela', 'setor', 999999, '2030-01-01');
        $response = $this->actingAs($member->user)->get('/anggota/simpanan/sukarela/2025?anggota_id='.$other->id.'&user_id='.$other->user_id)->assertOk();
        $this->assertSame([$own->id], array_column($response->viewData('rows'), 'id'));
        $response->assertSee($member->nama)->assertDontSee($other->nama)->assertDontSee('987.654.321');
        $this->assertSame($member->user->nip, $response->viewData('member')['nip']);
        $this->get('/anggota/simpanan/sukarela?tahun=2030')->assertOk()->assertSee('Belum ada transaksi simpanan sukarela.');
    }

    public function test_empty_tabs_and_detail_years_render_without_errors(): void
    {
        $member = $this->member();
        $this->actingAs($member->user);
        foreach (['pokok', 'wajib', 'sukarela', 'sukarela-nabung', 'khusus', 'setor', 'tarik'] as $type) {
            $response = $this->get('/anggota/simpanan/'.$type)->assertOk()->assertSee('Menampilkan 0-0 dari 0 data');
            $emptyText = match ($type) {
                'tarik' => 'Belum ada pengajuan tarik.',
                'sukarela' => 'Belum ada transaksi simpanan sukarela.',
                'sukarela-nabung' => 'Belum ada transaksi Nabung.',
                default => 'Belum ada data.',
            };
            $response->assertSee($emptyText);
            $this->assertSame(0, $response->viewData('totalSimpanan'));
            if (in_array($type, ['pokok', 'wajib', 'sukarela', 'sukarela-nabung', 'khusus'], true)) {
                $this->assertSame(0, $response->viewData('savingsSummary')['value']);
                $response->assertSeeText('Rp 0');
            } else {
                $this->assertNull($response->viewData('savingsSummary'));
            }
        }
        $this->get('/anggota/simpanan/sukarela/2019')->assertOk()->assertSee('Belum ada transaksi simpanan sukarela.');
    }

    public function test_voluntary_years_and_detail_separate_deposits_withdrawals_and_balance(): void
    {
        $member = $this->member();
        $this->transaction($member, 'sukarela', 'setor', 100000, '2024-01-10');
        $this->transaction($member, 'sukarela', 'setor', 50000, '2024-02-10');
        $this->transaction($member, 'sukarela', 'tarik', 25000, '2025-04-15');
        $deposit = $this->transaction($member, 'sukarela', 'setor', 40000, '2026-03-01');
        $sameMonthDeposit = $this->transaction($member, 'sukarela', 'setor', 5000, '2026-03-02');
        $withdrawal = $this->transaction($member, 'sukarela', 'tarik', 10000, '2026-12-03');

        $index = $this->actingAs($member->user)->get('/anggota/simpanan/sukarela')->assertOk();
        $rows = $index->viewData('rows');
        $this->assertSame([2026, 2025, 2024], array_column($rows, 'year'));
        $this->assertSame([45000, '-', 150000], array_column($rows, 'deposits'));
        $this->assertSame([10000, 25000, '-'], array_column($rows, 'withdrawals'));
        $index->assertSee('Saldo sukarela')->assertSeeText('Rp 160.000')
            ->assertDontSee('Total setoran')->assertDontSee('Total penarikan')->assertDontSee('Rp -');
        $this->assertSame(160000, $index->viewData('savingsSummary')['value']);
        $this->assertNull($index->viewData('savingsSummary')['note']);

        $detail = $this->get('/anggota/simpanan/sukarela/2026')->assertOk();
        $detailRows = $detail->viewData('rows');
        $this->assertSame([$withdrawal->id, $sameMonthDeposit->id, $deposit->id], array_column($detailRows, 'id'));
        $this->assertSame(['tarik', 'setor', 'setor'], array_column($detailRows, 'type'));
        $this->assertSame(['2026-12-03', '2026-03-02', '2026-03-01'], array_column($detailRows, 'date'));
        $this->assertSame(['-Rp 10.000', 'Rp 5.000', 'Rp 40.000'], array_column($detailRows, 'formatted_amount'));
        $this->assertSame(['Setor' => 'Rp 45.000', 'Penarikan' => 'Rp 10.000', 'Selisih tahun ini' => 'Rp 35.000'], [
            'Setor' => $detail->viewData('detailSummary')['deposits'],
            'Penarikan' => $detail->viewData('detailSummary')['withdrawals'],
            'Selisih tahun ini' => $detail->viewData('detailSummary')['net'],
        ]);
        $detail->assertSee('Jenis')->assertSee('Tanggal')->assertSee('-Rp 10.000')
            ->assertSee('3 Des 2026')->assertDontSee('Rp -10.000')
            ->assertDontSee('<th scope="col">Tahun</th>', false);

        $member->pengajuanTarikSimpanans()->create([
            'nominal' => 30000,
            'status' => 'menunggu',
            'tanggal_pengajuan' => '2026-12-03',
            'request_token' => str_repeat('a', 64),
        ]);
        $indexWithPending = $this->get('/anggota/simpanan/sukarela')->assertOk()
            ->assertSee('Belum termasuk pengajuan tarik yang menunggu.');
        $this->assertSame(160000, $indexWithPending->viewData('savingsSummary')['value']);
        $this->assertSame(
            'Belum termasuk pengajuan tarik yang menunggu.',
            $indexWithPending->viewData('savingsSummary')['note'],
        );
        $this->assertSame(130000, $this->get('/anggota/simpanan/tarik')->viewData('withdrawalBalances')['sukarela']);
    }

    public function test_invalid_filters_and_unsupported_detail_types_are_rejected(): void
    {
        $member = $this->member();
        $this->actingAs($member->user);
        foreach (['jenis=invalid', 'tipe=invalid', 'tahun=abc', 'tahun=1800', 'per_page=7', 'page=0'] as $query) {
            $this->getJson('/anggota/simpanan/pokok?'.$query)->assertUnprocessable();
        }
        $this->getJson('/anggota/simpanan/setor?tipe=tarik')->assertUnprocessable();
        $this->get('/anggota/simpanan/invalid')->assertNotFound();
        $this->get('/anggota/simpanan/pokok/2025')->assertNotFound();
    }

    public function test_setor_is_read_only_and_tarik_request_does_not_create_ledger_transactions(): void
    {
        $member = $this->member();
        $this->transaction($member, 'sukarela', 'setor', 100000);
        $this->transaction($member, 'sukarela', 'tarik', 25000);
        $this->actingAs($member->user)->get('/anggota/simpanan/setor')->assertOk()->assertSee('Lihat detail');
        $count = SimpananTransaksi::count();
        $this->post('/anggota/simpanan/setor', ['nominal' => 999999])->assertStatus(405);
        $this->post('/anggota/simpanan/tarik', ['nominal' => 999999])->assertRedirect();
        $this->assertSame($count, SimpananTransaksi::count());
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'anggota/simpanan')) {
                $allowedMethods = $route->uri() === 'anggota/simpanan/tarik' ? ['GET', 'HEAD', 'POST'] : ['GET', 'HEAD'];
                $this->assertSame([], array_values(array_diff($route->methods(), $allowedMethods)));
            }
        }
    }

    public function test_valid_withdrawal_is_member_scoped_and_holds_pending_balance(): void
    {
        $member = $this->member('Anggota Fiktif Pemilik');
        $other = $this->member('Anggota Fiktif Lain');
        $this->transaction($member, 'sukarela', 'setor', 100000);
        $this->transaction($other, 'sukarela', 'setor', 900000);
        $this->actingAs($member->user);

        $page = $this->get('/anggota/simpanan/tarik')->assertOk()
            ->assertSee('Ajukan tarik simpanan')->assertViewHas('withdrawalBalances', ['sukarela' => 100000, SimpananTransaksi::SUKARELA_NABUNG => 0]);
        $formToken = $page->viewData('withdrawalToken');
        $this->post('/anggota/simpanan/tarik', ['jumlah' => '70.000', 'form_token' => $formToken])
            ->assertRedirect(route('anggota.simpanan.tab', ['jenis' => 'tarik']))
            ->assertSessionHas('status', 'Pengajuan tarik berhasil dikirim.');

        $history = $this->get('/anggota/simpanan/tarik')->assertOk();
        $this->assertSame(70000, $history->viewData('rows')[0]['nominal']);
        $this->assertSame('menunggu', $history->viewData('rows')[0]['status']);
        $this->assertSame(30000, $history->viewData('withdrawalBalances')['sukarela']);
        $this->assertSame(2, SimpananTransaksi::count());
        $history->assertSee('Menunggu')->assertSee('Rp 70.000');

        $this->post('/anggota/simpanan/tarik', ['jumlah' => '35.000', 'form_token' => $history->viewData('withdrawalToken')])
            ->assertRedirect(route('anggota.simpanan.tab', ['jenis' => 'tarik']))
            ->assertSessionHasErrors('jumlah');
        $this->assertSame(1, $this->get('/anggota/simpanan/tarik')->viewData('paginator')->total());

        $otherPage = $this->actingAs($other->user)->get('/anggota/simpanan/tarik')->assertOk();
        $this->assertSame([], $otherPage->viewData('rows'));
        $this->assertSame(900000, $otherPage->viewData('withdrawalBalances')['sukarela']);
        $otherPage->assertDontSee('Rp 70.000');
    }

    public function test_withdrawal_amount_validation_rejects_invalid_and_over_balance_values(): void
    {
        $member = $this->member();
        $this->transaction($member, 'sukarela', 'setor', 50000);
        $this->actingAs($member->user);
        $form = $this->get('/anggota/simpanan/tarik')->assertOk()->assertSeeHtml('data-available-balance="50000"');
        $this->assertMatchesRegularExpression('/id="withdrawal-amount-error"\s+aria-live="polite"\s+hidden/', $form->getContent());
        $formToken = $form->viewData('withdrawalToken');

        foreach (['', '0', '-1', '1.5', 'huruf', '50.001'] as $amount) {
            $this->post('/anggota/simpanan/tarik', ['jumlah' => $amount, 'form_token' => $formToken])
                ->assertRedirect(route('anggota.simpanan.tab', ['jenis' => 'tarik']))
                ->assertSessionHasErrors('jumlah');
        }

        $this->assertSame(1, SimpananTransaksi::count());
        $message = 'Jumlah melebihi saldo tersedia Rp 50.000. Masukkan jumlah yang lebih kecil.';
        $this->assertSame($message, session('errors')->first('jumlah'));
        $page = $this->withCookie(config('session.cookie'), session()->getId())->get('/anggota/simpanan/tarik')->assertOk()
            ->assertSeeHtml('aria-describedby="withdrawal-amount-help withdrawal-amount-error"')
            ->assertSee($message);
        $this->assertSame([], $page->viewData('rows'));
    }

    public function test_reused_withdrawal_form_token_is_idempotent(): void
    {
        $member = $this->member();
        $this->transaction($member, 'sukarela', 'setor', 100000);
        $this->actingAs($member->user);
        $formToken = $this->get('/anggota/simpanan/tarik')->viewData('withdrawalToken');
        $payload = ['jumlah' => '25.000', 'form_token' => $formToken];

        $this->post('/anggota/simpanan/tarik', $payload)->assertRedirect();
        $this->post('/anggota/simpanan/tarik', $payload)->assertRedirect()
            ->assertSessionHas('status', 'Pengajuan tarik berhasil dikirim.');
        $this->assertSame(1, $this->get('/anggota/simpanan/tarik')->viewData('paginator')->total());
    }

    public function test_savings_pages_require_authentication_and_member_role(): void
    {
        foreach (['/anggota/simpanan', '/anggota/simpanan/pokok', '/anggota/simpanan/sukarela/2025', '/anggota/simpanan/tarik'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        foreach (['/anggota/simpanan', '/anggota/simpanan/pokok', '/anggota/simpanan/sukarela/2025', '/anggota/simpanan/tarik'] as $url) {
            $this->actingAs($admin)->get($url)->assertForbidden();
        }
        $this->actingAs($admin)->post('/anggota/simpanan/tarik', ['jumlah' => '1'])->assertForbidden();
    }
}
