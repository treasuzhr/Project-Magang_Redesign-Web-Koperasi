<?php

namespace Tests\Feature;

use App\Models\Pengurus;
use Database\Seeders\PengurusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AboutPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PengurusSeeder::class);
    }

    public function test_about_page_renders_seeded_people_in_their_groups_and_period(): void
    {
        $response = $this->get('/tentang-kami');

        $response->assertOk()
            ->assertSee('Tentang Kami')
            ->assertSee('Struktur Pengurus Koperasi')
            ->assertSee('Periode 2024-2027')
            ->assertSee('07:30 - 15:00')
            ->assertSee('Aktif di jam kerja')
            ->assertSee('href="tel:3215"', false)
            ->assertSee('Melapor kepada');

        $this->assertSame(13, substr_count($response->getContent(), 'class="org-person"'));
        foreach (['pembina', 'pengurus', 'unit'] as $group) {
            $this->assertSame(1, substr_count($response->getContent(), 'data-people-group="'.$group.'"'));
        }
    }

    public function test_short_about_url_redirects_to_the_existing_page(): void
    {
        $this->get('/tentang')->assertRedirect('/tentang-kami');
    }

    public function test_about_navigation_links_open_the_about_page(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('href="'.route('about').'"', false);

        $this->get('/tentang-kami')
            ->assertOk()
            ->assertSee('href="'.route('about').'"', false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_every_card_preserves_its_seeded_parent_photo_and_reporting_label(): void
    {
        $people = Pengurus::query()->where('periode', '2024-2027')->with('atasan')->orderBy('urutan')->get();
        $html = $this->get('/tentang-kami')->assertOk()->getContent();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($document);

        foreach ($people as $person) {
            $card = $xpath->query('//*[@data-person-id="'.$person->id.'"]')->item(0);
            $this->assertNotNull($card, $person->jabatan);
            $this->assertSame($person->atasan_id === null ? '' : (string) $person->atasan_id, $card->getAttribute('data-parent-id'));

            $photo = $xpath->query('.//img', $card)->item(0);
            $this->assertNotNull($photo, $person->jabatan);
            $this->assertSame(app(\App\PublicImageUrl::class)->resolve($person->foto), $photo->getAttribute('src'));

            $report = $xpath->query('.//p[contains(@class,"org-person__report")]', $card)->item(0);
            if ($person->atasan === null) {
                $this->assertNull($report);
                continue;
            }

            $this->assertNotNull($report, $person->jabatan);
            $this->assertStringContainsString('Melapor kepada', $report->textContent);
            $this->assertStringContainsString($person->atasan->nama, $report->textContent);
        }
    }

    public function test_cards_are_grouped_and_ordered_as_in_the_seeded_roster(): void
    {
        $people = Pengurus::query()->where('periode', '2024-2027')->orderBy('urutan')->get();
        $html = $this->get('/tentang-kami')->assertOk()->getContent();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($document);
        $groups = [
            'pembina' => fn (Pengurus $person): bool => str_starts_with($person->jabatan, 'Pembina'),
            'pengurus' => fn (Pengurus $person): bool => ! str_starts_with($person->jabatan, 'Pembina')
                && ! str_starts_with($person->jabatan, 'Ka Unit'),
            'unit' => fn (Pengurus $person): bool => str_starts_with($person->jabatan, 'Ka Unit'),
        ];

        foreach (['pembina' => 2, 'pengurus' => 7, 'unit' => 4] as $group => $expectedCount) {
            $groupNode = $xpath->query('//*[@data-people-group="'.$group.'"]')->item(0);
            $this->assertNotNull($groupNode);
            $cards = $xpath->query('.//*[@data-person-id]', $groupNode);
            $expected = $people->filter($groups[$group])->values();
            $this->assertSame($expectedCount, $cards->length);
            $this->assertCount($expectedCount, $expected);

            foreach ($expected as $index => $person) {
                $this->assertSame((string) $person->id, $cards->item($index)->getAttribute('data-person-id'));
            }
        }
    }

    public function test_missing_portrait_uses_initials_without_removing_the_person(): void
    {
        $person = Pengurus::query()->where('periode', '2024-2027')->orderBy('urutan')->firstOrFail();
        $person->update(['foto' => 'pengurus/foto-yang-tidak-ada.png']);

        $response = $this->get('/tentang-kami')->assertOk()
            ->assertSee('data-person-id="'.$person->id.'"', false)
            ->assertSee('class="org-person__initials"', false)
            ->assertDontSee('src="'.asset('storage/'.$person->foto).'"', false);

        $this->assertSame(13, substr_count($response->getContent(), 'class="org-person"'));
    }

    public function test_all_seeded_positions_are_visible(): void
    {
        $positions = Pengurus::query()->where('periode', '2024-2027')->pluck('jabatan');
        $this->assertEqualsCanonicalizing([
            'Pembina Utama',
            'Pembina Harian',
            'Ketua Koperasi',
            'Pengawas',
            'Sekretaris',
            'Bendahara Urusan Keuangan',
            'Bendahara Urusan Perbendaharaan',
            'Ka Unit Toko',
            'Ka Unit Usaha Anggota',
            'Ka Unit Usaha Khusus',
            'Ka Unit Jasa Umum',
            'Wakil Ketua',
            'Anggota',
        ], $positions->all());

        $response = $this->get('/tentang-kami')->assertOk();
        foreach ($positions as $position) {
            $response->assertSee($position);
        }
    }

    public function test_seeded_reporting_structure_has_expected_branch_sizes(): void
    {
        $people = Pengurus::query()->where('periode', '2024-2027')->with(['atasan', 'bawahan'])->get()->keyBy('jabatan');

        $this->assertSame('Pembina Utama', $people['Pembina Harian']->atasan->jabatan);
        $this->assertSame('Pembina Harian', $people['Ketua Koperasi']->atasan->jabatan);
        $this->assertSame('Pembina Harian', $people['Pengawas']->atasan->jabatan);
        $this->assertSame(7, $people['Ketua Koperasi']->bawahan->count());
        $this->assertSame(2, $people['Pengawas']->bawahan->count());
    }

    public function test_incomplete_new_pengurus_does_not_hide_existing_people_or_disappear(): void
    {
        $newPerson = Pengurus::query()->create([
            'periode' => '2028-2031',
            'nama' => 'Pengurus Tambahan Fiktif',
            'jabatan' => 'Pengurus',
            'kelompok' => null,
            'atasan_id' => null,
            'urutan' => 100,
            'aktif' => true,
        ]);

        $response = $this->get('/tentang-kami')->assertOk()
            ->assertSee($newPerson->nama)
            ->assertSee('data-person-id="'.$newPerson->id.'" data-person-filter="pengurus" data-parent-id=""', false);

        $this->assertSame(14, substr_count($response->getContent(), 'class="org-person"'));
        foreach (Pengurus::query()->where('periode', '2024-2027')->get() as $person) {
            $response->assertSee($person->nama);
        }
    }

    public function test_archived_roster_is_hidden_and_empty_state_is_shown(): void
    {
        Pengurus::query()->where('periode', '2024-2027')->update(['aktif' => false]);

        $this->get('/tentang-kami')->assertOk()
            ->assertSee('Informasi pengurus belum tersedia.')
            ->assertDontSee('Periode 2024-2027')
            ->assertDontSee('class="org-person"', false);
    }

    public function test_roster_seeder_can_be_repeated_without_duplicate_people(): void
    {
        $this->seed(PengurusSeeder::class);

        $this->assertSame(13, Pengurus::query()->where('periode', '2024-2027')->count());
    }

    public function test_about_page_uses_default_content_without_a_site_setting(): void
    {
        $this->get('/tentang-kami')->assertOk()
            ->assertSee('Koperasi Biro Pengumpulan dan Pengolahan Data Setjen Dephankam didirikan')
            ->assertSee('src="'.app(\App\PublicImageUrl::class)->resolve('assets/images/news/berita-2.png').'"', false)
            ->assertDontSee('Visi')
            ->assertDontSee('Misi');
    }
}
