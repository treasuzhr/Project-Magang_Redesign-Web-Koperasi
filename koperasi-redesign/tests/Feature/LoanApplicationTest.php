<?php

namespace Tests\Feature;

use App\LoanSimulator;
use App\MemberOverview;
use App\Models\Anggota;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LoanApplicationTest extends TestCase
{
    use RefreshDatabase;

    private Anggota $member;

    private PinjamanJenis $kind;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
        foreach (['toko' => 'Toko', 'usipa' => 'Unit Simpan Pinjam', 'usipa_khusus' => 'USP Khusus'] as $code => $label) {
            PinjamanJenis::create(['kode' => $code, 'nama' => $label, 'bunga_persen_per_bulan' => $code === 'toko' ? 2 : 1,
                'plafon_maks' => 50000000, 'tenor_maks' => 36, 'butuh_dokumen_akad' => $code === 'usipa_khusus']);
        }
        $this->kind = PinjamanJenis::where('kode', 'usipa')->firstOrFail();
        $this->actingAs($this->member->user);
    }

    private function payload(array $extra = []): array
    {
        return array_merge(['loan_type' => 'usipa', 'loan_total' => '12.000.000', 'loan_term' => 12, 'payment_method' => 'potong_gaji'], $extra);
    }

    public function test_confirmed_usp_limits_apply_to_new_requests_and_preserve_existing_loans(): void
    {
        $special = PinjamanJenis::where('kode', 'usipa_khusus')->firstOrFail();
        $special->update(['plafon_maks' => 100_000_000, 'tenor_maks' => 60]);
        $loan = $this->member->pinjamans()->create([
            'pinjaman_jenis_id' => $special->id, 'kode' => 'PIN-UJI-LAMA', 'jumlah' => 100_000_000,
            'tenor_bulan' => 40, 'bunga_persen_per_bulan' => 1, 'metode_bayar' => 'potong_gaji',
            'status' => 'berjalan', 'tanggal_pengajuan' => '2026-01-01',
        ]);

        $migration = require database_path('migrations/2026_12_20_063555_align_usp_loan_limits_with_cooperative_rules.php');
        $migration->up();

        $this->assertSame(40, $loan->fresh()->tenor_bulan);
        $this->assertSame(36, PinjamanJenis::where('kode', 'toko')->firstOrFail()->tenor_maks);

        foreach (['usipa' => [15_000_000, 10], 'usipa_khusus' => [100_000_000, 36]] as $type => [$ceiling, $maxTerm]) {
            $query = ['loan_type' => $type, 'loan_total' => $ceiling, 'loan_term' => $maxTerm];
            $this->getJson(route('anggota.pinjaman.simulasi', $query))->assertOk();
            $this->postJson(route('anggota.pinjaman.submit'), $this->payload(array_replace($query, ['loan_total' => $ceiling + 1, 'loan_term' => $maxTerm + 1])))
                ->assertUnprocessable()->assertJsonValidationErrors(['loan_total', 'loan_term']);
        }
    }

    public function test_form_uses_database_types_and_shows_akad_fields_for_special_loans(): void
    {
        Storage::fake('local');
        $this->kind->update(['plafon_maks' => 21000000, 'tenor_maks' => 17, 'bunga_persen_per_bulan' => '1.2500']);
        $response = $this->get('/anggota/pinjaman/ajukan')->assertOk()->assertSee('name="_token"', false)
            ->assertSee('Unit Simpan Pinjam Khusus')->assertSee('value="usipa"', false)->assertSee('value="potong_gaji"', false)
            ->assertSee('Simulasi bersifat estimasi, hasil final mengikuti persetujuan koperasi.')
            ->assertSee('enctype="multipart/form-data"', false);
        $this->assertMatchesRegularExpression('/<fieldset[^>]*data-loan-akad\s+disabled\s+hidden\b/', $response->getContent());
        $this->assertSame(21000000, $response->viewData('loanKindData')['usipa']['plafon_maks']);
        $this->assertSame(17, $response->viewData('loanKindData')['usipa']['tenor_maks']);
        $this->assertSame('1.2500', $response->viewData('loanKindData')['usipa']['bunga_persen_per_bulan']);

        $templateUrl = route('anggota.pinjaman.akad-template');
        $bundledDownload = $this->get($templateUrl)->assertDownload('template-akad-murabahah.docx');
        $this->assertSame(realpath(resource_path('templates/akad-murabahah.docx')), $bundledDownload->baseResponse->getFile()->getRealPath());
        Storage::disk('local')->put('templates/akad-murabahah.pdf', '%PDF-1.4');
        $response = $this->withSession(['_old_input' => ['loan_type' => 'usipa_khusus']])
            ->get('/anggota/pinjaman/ajukan')->assertOk()
            ->assertSeeInOrder(['Tenor bulan', 'Unduh template akad', 'Unggah akad yang sudah diisi', 'Metode pembayaran']);
        $this->assertMatchesRegularExpression('/<fieldset[^>]*data-loan-akad\s*>/', $response->getContent());
        $this->get($templateUrl)->assertDownload('template-akad-murabahah.pdf');
        auth()->logout();
        $this->get($templateUrl)->assertRedirect('/login');
    }

    public function test_special_loan_cannot_be_submitted_without_an_akad(): void
    {
        PinjamanJenis::where('kode', PinjamanJenis::USP_KHUSUS)->update(['butuh_dokumen_akad' => false]);
        $form = route('anggota.pinjaman.ajukan');
        $this->from($form)->post($form, $this->payload(['loan_type' => PinjamanJenis::USP_KHUSUS]))
            ->assertRedirect($form)
            ->assertSessionHasErrors(['akad_document' => 'Unggah dokumen akad murabahah yang sudah diisi.']);

        $response = $this->get($form)->assertOk()->assertSee('Wajib. PDF, JPG, atau PNG, maksimal 2 MB.');
        $this->assertMatchesRegularExpression('/<input[^>]*name="akad_document"[^>]*\brequired\b/', $response->getContent());
        $this->assertTrue($response->viewData('showAkadField'));
        $this->assertDatabaseCount('pinjamans', 0);
    }

    public function test_special_loan_validates_file_type_and_size_and_keeps_existing_pdf_download(): void
    {
        Storage::fake('local');
        $form = route('anggota.pinjaman.ajukan');
        $validPdf = UploadedFile::fake()->createWithContent('akad.pdf', '%PDF-1.4');

        $this->from($form)->post($form, $this->payload(['akad_document' => $validPdf]))
            ->assertRedirect($form)->assertSessionHasErrors('akad_document');

        $nonPdf = UploadedFile::fake()->createWithContent('akad.pdf', 'Bukan PDF');
        $renamedFile = new UploadedFile($nonPdf->getPathname(), 'akad.pdf', test: true);
        foreach ([$renamedFile, UploadedFile::fake()->create('besar.pdf', 2049, 'application/pdf')] as $file) {
            $this->from($form)->post($form, $this->payload(['loan_type' => 'usipa_khusus', 'akad_document' => $file]))
                ->assertRedirect($form)->assertSessionHasErrors('akad_document');
        }
        $this->assertDatabaseCount('pinjamans', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->post($form, $this->payload(['loan_type' => 'usipa_khusus', 'akad_document' => $validPdf]))
            ->assertRedirect(route('anggota.pinjaman.riwayat'));
        $loan = Pinjaman::sole();
        $this->assertNotNull($loan->dokumen_akad_path);
        Storage::disk('local')->assertExists($loan->dokumen_akad_path);
        $this->assertSame('%PDF-1.4', Storage::disk('local')->get($loan->dokumen_akad_path));
        $this->get(route('anggota.pinjaman.akad', $loan->id))->assertDownload($loan->kode.'.pdf');
    }

    public function test_special_loan_only_requires_the_two_additional_files_above_fifty_million(): void
    {
        Storage::fake('local');
        PinjamanJenis::where('kode', PinjamanJenis::USP_KHUSUS)->update(['plafon_maks' => 100_000_000]);
        $form = route('anggota.pinjaman.ajukan');
        $pdf = UploadedFile::fake()->createWithContent('akad.pdf', '%PDF-1.4');
        $payload = $this->payload(['loan_type' => 'usipa_khusus', 'loan_total' => '50.000.001', 'akad_document' => $pdf]);
        $this->from($form)->post($form, $payload)->assertSessionHasErrors(['insurance_document', 'heir_selfie']);
        $this->get($form)->assertSee('data-loan-extra', false)
            ->assertSee('name="insurance_document"', false)
            ->assertSee('name="heir_selfie"', false)
            ->assertViewHas('showExtraLoanFiles', true);
        $this->from($form)->post($form, array_replace($payload, [
            'loan_total' => '50.000.000', 'insurance_document' => $pdf,
        ]))->assertSessionHasErrors('insurance_document');
        $this->get($form)->assertViewHas('showExtraLoanFiles', false);
        $this->assertDatabaseCount('pinjamans', 0);
        $png = UploadedFile::fake()->createWithContent('selfie.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aFy8AAAAASUVORK5CYII='));
        $this->post($form, $payload + ['insurance_document' => $pdf, 'heir_selfie' => $png])
            ->assertRedirect(route('anggota.pinjaman.riwayat'));
        $loan = Pinjaman::sole();
        Storage::disk('local')->assertExists([$loan->dokumen_akad_path, $loan->dokumen_asuransi_path, $loan->foto_ahli_waris_path]);
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis))
            ->get(route('admin.pinjaman.akad', ['pinjaman' => $loan, 'document' => 'heir_selfie']))
            ->assertDownload(basename($loan->foto_ahli_waris_path));
    }

    public function test_flat_simulation_uses_database_interest_and_returns_rounded_rupiah(): void
    {
        $expected = ['principal' => 1000000, 'interest' => 120000, 'total' => 1120000];
        $this->assertSame($expected, app(LoanSimulator::class)->calculate(12000000, 12, '1.0000'));
        $this->getJson('/anggota/pinjaman/simulasi?'.http_build_query($this->payload(['interest' => 0])))->assertOk()->assertExactJson($expected);
        $this->getJson('/anggota/pinjaman/simulasi?'.http_build_query($this->payload(['loan_type' => 'toko'])))->assertOk()->assertJsonPath('interest', 240000);
        $this->getJson('/anggota/pinjaman/simulasi?loan_type=usipa_khusus&loan_total=12000000&loan_term=12')->assertOk()->assertExactJson($expected);
        $this->assertSame(['principal' => 333333, 'interest' => 10000, 'total' => 343333], app(LoanSimulator::class)->calculate(1000000, 3, '1.0000'));
        $this->assertDatabaseCount('pinjamans', 0);
    }

    public function test_valid_post_stores_snapshot_owner_and_pending_only_with_no_installments(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 11));
        $other = Anggota::factory()->create();
        $summary = app(MemberOverview::class)->loanSummary($this->member);
        $this->post('/anggota/pinjaman/ajukan', $this->payload([
            'anggota_id' => $other->id, 'status' => 'berjalan', 'bunga_persen_per_bulan' => 0,
            'principalEstimate' => 1, 'tanggal_disetujui' => '2025-01-01',
        ]))->assertRedirect('/anggota/pinjaman/riwayat')->assertSessionHas('status', 'Pengajuan pinjaman Anda berhasil dikirim.');
        $loan = Pinjaman::sole();
        $this->assertSame($this->member->id, $loan->anggota_id);
        $this->assertSame($this->kind->id, $loan->pinjaman_jenis_id);
        $this->assertSame(12000000, $loan->jumlah);
        $this->assertSame(12, $loan->tenor_bulan);
        $this->assertSame('potong_gaji', $loan->metode_bayar);
        $this->assertSame('diajukan', $loan->status);
        $this->assertSame('1.0000', $loan->bunga_persen_per_bulan);
        $this->assertSame('2026-11-11', $loan->tanggal_pengajuan->toDateString());
        $this->assertNull($loan->tanggal_disetujui);
        $this->assertNull($loan->dokumen_akad_path);
        $this->assertDatabaseCount('angsurans', 0);
        $this->kind->update(['bunga_persen_per_bulan' => '3.0000']);
        $this->assertSame('1.0000', $loan->fresh()->bunga_persen_per_bulan);
        $after = app(MemberOverview::class)->loanSummary($this->member);
        $this->assertSame($summary['disbursed_total'], $after['disbursed_total']);
        $this->assertSame($summary['active_remaining'], $after['active_remaining']);
        $this->get('/anggota/pinjaman/riwayat')->assertOk()->assertSee($loan->kode)->assertSee('Menunggu pemeriksaan berkas')->assertSee('Pengajuan pinjaman Anda berhasil dikirim.');
        $this->travelBack();
    }

    public function test_limits_invalid_types_and_methods_preserve_formatted_old_input(): void
    {
        $cases = [
            ['loan_type', 'usp'], ['loan_type', 'tidak-ada'], ['loan_total', 50000001],
            ['loan_total', 0], ['loan_total', '-100'], ['loan_total', 'abc100'],
            ['loan_total', '1.50'], ['loan_total', '999999999999999999999999999'],
            ['loan_total', ['bad']], ['loan_term', 37], ['loan_term', 0], ['loan_term', '1.5'],
            ['payment_method', 'potong-gaji'],
        ];
        foreach ($cases as [$field, $value]) {
            RateLimiter::clear(md5('loan-applicationloan-application:'.$this->member->user_id));
            $this->from('/anggota/pinjaman/ajukan')->post('/anggota/pinjaman/ajukan', $this->payload([$field => $value]))
                ->assertRedirect('/anggota/pinjaman/ajukan')->assertSessionHasErrors($field);
        }
        $this->get('/anggota/pinjaman/ajukan')->assertOk();
        RateLimiter::clear(md5('loan-applicationloan-application:'.$this->member->user_id));
        $this->from('/anggota/pinjaman/ajukan')->post('/anggota/pinjaman/ajukan', $this->payload(['payment_method' => '']))
            ->assertSessionHasInput('loan_total', '12.000.000');
        $this->assertDatabaseCount('pinjamans', 0);
        $this->getJson('/anggota/pinjaman/simulasi?loan_type=usipa&loan_total=50000001&loan_term=12')->assertUnprocessable();
    }

    public function test_duplicate_pending_same_kind_is_rejected_but_other_kinds_are_allowed(): void
    {
        $this->post('/anggota/pinjaman/ajukan', $this->payload())->assertRedirect('/anggota/pinjaman/riwayat');
        $this->from('/anggota/pinjaman/ajukan')->post('/anggota/pinjaman/ajukan', $this->payload())->assertSessionHasErrors('loan_type');
        $this->post('/anggota/pinjaman/ajukan', $this->payload(['loan_type' => 'toko']))->assertRedirect('/anggota/pinjaman/riwayat');
        Storage::fake('local');
        $this->post('/anggota/pinjaman/ajukan', $this->payload([
            'loan_type' => 'usipa_khusus', 'payment_method' => 'tunjangan_kinerja',
            'akad_document' => UploadedFile::fake()->createWithContent('akad.pdf', '%PDF-1.4'),
        ]))->assertRedirect('/anggota/pinjaman/riwayat');
        $special = Pinjaman::whereHas('jenis', fn ($q) => $q->where('kode', 'usipa_khusus'))->sole();
        Storage::disk('local')->assertExists($special->dokumen_akad_path);
        $this->assertSame('tunjangan_kinerja', $special->metode_bayar);
        $this->assertDatabaseCount('pinjamans', 3);
        $this->assertDatabaseCount('angsurans', 0);
    }

    public function test_submission_is_throttled_after_ten_attempts_per_member(): void
    {
        RateLimiter::clear(md5('loan-applicationloan-application:'.$this->member->user_id));
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/anggota/pinjaman/ajukan', $this->payload(['loan_total' => 0]))->assertUnprocessable();
        }
        $this->post('/anggota/pinjaman/ajukan', $this->payload())->assertStatus(429)->assertSee('Terlalu banyak percobaan');
        $this->assertDatabaseCount('pinjamans', 0);
    }

    public function test_guest_admin_and_inactive_members_cannot_submit(): void
    {
        auth()->logout();
        $this->post('/anggota/pinjaman/ajukan', $this->payload())->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]))
            ->post('/anggota/pinjaman/ajukan', $this->payload())->assertForbidden();
        $this->member->update(['status' => 'pensiun']);
        $this->actingAs($this->member->user)->post('/anggota/pinjaman/ajukan', $this->payload())->assertRedirect('/login');
        $this->assertDatabaseCount('pinjamans', 0);
    }

    public function test_disbursed_total_only_includes_running_and_paid_loans(): void
    {
        foreach (Pinjaman::STATUSES as $status) {
            $this->member->pinjamans()->create(['kode' => 'TEST-'.$status, 'pinjaman_jenis_id' => $this->kind->id,
                'jumlah' => 1000000, 'tenor_bulan' => 10, 'bunga_persen_per_bulan' => 1,
                'metode_bayar' => 'potong_gaji', 'status' => $status, 'tanggal_pengajuan' => today()]);
        }
        $this->assertSame(2000000, app(MemberOverview::class)->loanSummary($this->member)['disbursed_total']);
    }
}
