<?php

namespace Tests\Feature;

use App\Filament\Resources\Anggotas\Pages\ImportAnggotas;
use App\Models\Anggota;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class AdminMemberImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_access_member_import_and_template(): void
    {
        $this->withoutVite();
        $user = Anggota::factory()->create()->user;
        $user->update(['must_change_password' => false]);
        $this->actingAs($user)->get('/admin/anggota/impor')->assertForbidden();
        $this->get(route('admin.anggota.template'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $this->get('/admin/anggota/impor')->assertOk();
        $this->get(route('admin.anggota.template'))->assertDownload('templat-impor-anggota.xlsx');
    }

    public function test_member_workbook_joins_profiles_and_accounts_and_requires_missing_fields(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();

        $file = tempnam(sys_get_temp_dir(), 'members-');
        $writer = new Writer;
        $writer->openToFile($file);
        $writer->getCurrentSheet()->setName('m_anggota');
        $writer->addRow(Row::fromValues(['NO_ANGG', 'NAMA', 'TGL_MSK', 'STATUS']));
        $writer->addRow(Row::fromValues(['000001', 'Anggota Fiktif', '2026-01-01', 'AKTIF']));
        $writer->addRow(Row::fromValues(['000002', 'Anggota Tanpa Tanggal', '', '']));
        $writer->addNewSheetAndMakeItCurrent()->setName('user');
        $writer->addRow(Row::fromValues(['username', 'NO_ANGG', 'password_hash']));
        $writer->addRow(Row::fromValues(['FIKTIF-LOGIN-1', '000001', 'kolom-yang-harus-diabaikan']));
        $writer->addRow(Row::fromValues(['FIKTIF-LOGIN-2', '000002', 'kolom-yang-harus-diabaikan']));
        $writer->close();

        try {
            $page = Livewire::test(ImportAnggotas::class)
                ->set('data.file', UploadedFile::fake()->createWithContent('anggota.xlsx', file_get_contents($file)))
                ->call('preview')->assertHasNoErrors()
                ->assertSee('Akan dibuat: 1')->assertSee('TGL_MSK wajib diisi.')
                ->assertDontSee('kolom-yang-harus-diabaikan');
            $this->assertDatabaseMissing('users', ['nip' => 'FIKTIF-LOGIN-1']);
            $page->call('confirmImport')->call('confirmImport');
            $user = User::query()->where('nip', 'FIKTIF-LOGIN-1')->sole();
            $this->assertSame('000001', $user->anggota->nomor_anggota);
            $this->assertSame('2026-01-01', $user->anggota->tanggal_masuk->toDateString());
            $this->assertTrue($user->must_change_password);
            $this->assertSame('anggota', $user->role);
            $this->assertDatabaseMissing('users', ['nip' => 'FIKTIF-LOGIN-2']);

            Livewire::test(ImportAnggotas::class)
                ->set('data.file', UploadedFile::fake()->createWithContent('anggota.xlsx', file_get_contents($file)))
                ->call('preview')->assertHasNoErrors()->assertSee('Akan dibuat: 0')->assertSee('sudah dipakai');
        } finally {
            unlink($file);
        }
    }
}
