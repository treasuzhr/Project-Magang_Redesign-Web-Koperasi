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
use OpenSpout\Reader\XLSX\Reader;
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
        $this->get('/admin/anggota/impor')->assertOk()
            ->assertSee(['Unduh template', route('admin.anggota.template')])
            ->assertDontSee('Unduh templat CSV');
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

    public function test_downloaded_template_has_one_sheet_and_can_be_imported(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();

        $template = $this->get(route('admin.anggota.template'))->assertOk()->streamedContent();
        $file = tempnam(sys_get_temp_dir(), 'members-template-');
        file_put_contents($file, $template);

        try {
            $reader = new Reader;
            $sheets = [];
            $reader->open($file);
            try {
                foreach ($reader->getSheetIterator() as $sheet) {
                    foreach ($sheet->getRowIterator() as $row) {
                        $sheets[$sheet->getName()][] = $row->toArray();
                    }
                }
            } finally {
                $reader->close();
            }

            $this->assertSame(['m_anggota' => [[
                'NAMA', 'JABAT', 'KD_PKT', 'TGL_MSK', 'STATUS', 'PANGKAT', 'NO_ANGG', 'username',
            ]]], $sheets);

            $writer = new Writer;
            $writer->openToFile($file);
            $writer->getCurrentSheet()->setName('m_anggota');
            $writer->addRow(Row::fromValues($sheets['m_anggota'][0]));
            $writer->addRow(Row::fromValues(['Anggota Uji', '', '', '2026-01-01', 'aktif', '', '000003', '000000000000000023']));
            $writer->addRow(Row::fromValues(['Anggota Tanpa Username', '', '', '2026-01-01', 'aktif', '', '000004', '']));
            $writer->close();

            Livewire::test(ImportAnggotas::class)
                ->set('data.file', UploadedFile::fake()->createWithContent('anggota.xlsx', file_get_contents($file)))
                ->call('preview')->assertHasNoErrors()->assertSee('Akan dibuat: 1')
                ->assertSee('Username wajib diisi sebagai teks di sheet m_anggota.')
                ->call('confirmImport');

            $this->assertSame('000003', User::query()->where('nip', '000000000000000023')->sole()->anggota->nomor_anggota);
            $this->assertDatabaseMissing('anggotas', ['nomor_anggota' => '000004']);
        } finally {
            unlink($file);
        }
    }

    public function test_member_import_accepts_csv_using_the_single_sheet_columns(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();

        $header = $this->get(route('admin.anggota.template', ['format' => 'csv']))
            ->assertDownload('templat-impor-anggota.csv')->streamedContent();
        $this->assertSame("\xEF\xBB\xBFNAMA,JABAT,KD_PKT,TGL_MSK,STATUS,PANGKAT,NO_ANGG,username\n", $header);
        $file = UploadedFile::fake()->createWithContent('anggota.csv', $header."Anggota Uji CSV,,,2026-01-01,aktif,,000005,000000000000000025\n");
        Livewire::test(ImportAnggotas::class)->set('data.file', $file)
            ->call('preview')->assertHasNoErrors()->assertSee('Akan dibuat: 1')->call('confirmImport');
        $this->assertSame('000005', User::query()->where('nip', '000000000000000025')->sole()->anggota->nomor_anggota);
    }
}
