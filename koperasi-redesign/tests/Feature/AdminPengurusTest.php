<?php

namespace Tests\Feature;

use App\Filament\Resources\Penguruses\Pages\CreatePengurus;
use App\Filament\Resources\Penguruses\Pages\EditPengurus;
use App\Filament\Resources\Penguruses\Pages\ListPenguruses;
use App\Models\Pengurus;
use App\Models\User;
use Database\Seeders\PengurusSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPengurusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
        $this->seed(PengurusSeeder::class);
    }

    public function test_create_form_has_group_and_same_period_supervisor_and_saves_them(): void
    {
        $supervisor = Pengurus::query()->where('jabatan', 'Ketua Koperasi')->firstOrFail();

        Livewire::test(CreatePengurus::class)
            ->assertFormFieldExists('kelompok')
            ->assertFormFieldExists('atasan_id')
            ->fillForm([
                'periode' => $supervisor->periode,
                'nama' => 'Pengurus Fiktif Tambahan',
                'jabatan' => 'Pengurus',
                'kelompok' => 'pengurus',
                'atasan_id' => $supervisor->id,
                'urutan' => 100,
                'aktif' => true,
                'foto' => null,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('pengurus', [
            'nama' => 'Pengurus Fiktif Tambahan',
            'kelompok' => 'pengurus',
            'atasan_id' => $supervisor->id,
        ]);
    }

    public function test_supervisor_from_another_period_is_rejected(): void
    {
        $supervisor = Pengurus::query()->where('jabatan', 'Ketua Koperasi')->firstOrFail();

        Livewire::test(CreatePengurus::class)
            ->fillForm([
                'periode' => '2030-2033',
                'nama' => 'Pengurus Beda Periode',
                'jabatan' => 'Pengurus',
                'kelompok' => 'pengurus',
                'atasan_id' => $supervisor->id,
                'urutan' => 100,
                'aktif' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['atasan_id']);
    }

    public function test_self_and_cyclic_supervisors_are_rejected(): void
    {
        $chair = Pengurus::query()->where('jabatan', 'Ketua Koperasi')->firstOrFail();
        $secretary = Pengurus::query()->where('jabatan', 'Sekretaris')->firstOrFail();

        Livewire::test(EditPengurus::class, ['record' => (string) $chair->id])
            ->fillForm(['atasan_id' => $chair->id])
            ->call('save')
            ->assertHasFormErrors(['atasan_id']);

        Livewire::test(EditPengurus::class, ['record' => (string) $chair->id])
            ->fillForm(['atasan_id' => $secretary->id])
            ->call('save')
            ->assertHasFormErrors(['atasan_id']);
    }

    public function test_admin_table_and_edit_form_resolve_public_and_uploaded_photos(): void
    {
        Storage::fake('public');
        $builtIn = Pengurus::query()->where('nama', 'like', 'Isam Adi%')->firstOrFail();
        Storage::disk('public')->put('pengurus/uploaded.jpg', UploadedFile::fake()->image('uploaded.jpg')->getContent());
        $uploaded = Pengurus::query()->create([
            'periode' => '2024-2027',
            'nama' => 'Pengurus Foto Upload',
            'jabatan' => 'Pengurus',
            'kelompok' => 'pengurus',
            'foto' => 'pengurus/uploaded.jpg',
            'urutan' => 100,
            'aktif' => true,
        ]);

        Livewire::test(ListPenguruses::class)
            ->assertSee(app(\App\PublicImageUrl::class)->resolve($builtIn->foto));

        Livewire::test(ListPenguruses::class)
            ->searchTable('Pengurus Foto Upload')
            ->assertSee(app(\App\PublicImageUrl::class)->resolve($uploaded->foto));

        $builtInEdit = Livewire::test(EditPengurus::class, ['record' => (string) $builtIn->id])->instance();
        $builtInFiles = $builtInEdit->getSchema('form')->getComponent('foto')->getUploadedFiles();
        $this->assertSame(app(\App\PublicImageUrl::class)->resolve($builtIn->foto), array_values($builtInFiles)[0]['url']);

        $uploadedEdit = Livewire::test(EditPengurus::class, ['record' => (string) $uploaded->id])->instance();
        $uploadedFiles = $uploadedEdit->getSchema('form')->getComponent('foto')->getUploadedFiles();
        $this->assertSame(app(\App\PublicImageUrl::class)->resolve($uploaded->foto), array_values($uploadedFiles)[0]['url']);

    }
}
