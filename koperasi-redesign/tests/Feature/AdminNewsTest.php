<?php

namespace Tests\Feature;

use App\AdminNews;
use App\Filament\Resources\Beritas\BeritaResource;
use App\Filament\Resources\Beritas\Pages\CreateBerita;
use App\Filament\Resources\Beritas\Pages\EditBerita;
use App\Filament\Resources\Beritas\Pages\ListBeritas;
use App\Models\Anggota;
use App\Models\Berita;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Schema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class AdminNewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    private function input(array $extra = []): array
    {
        return $extra + ['judul' => 'Berita pengujian', 'slug' => 'berita-pengujian', 'ringkasan' => 'Ringkasan pengujian.', 'isi' => '<h2>Pengumuman</h2><p>Isi pengujian.</p>', 'is_published' => false, 'published_at' => now()->subDay()->format('Y-m-d H:i:s')];
    }

    public function test_news_list_filters_creation_date_and_distinguishes_scheduled_from_published(): void
    {
        $day = '2026-01-10';
        $this->travelTo(CarbonImmutable::parse($day.' 10:00:00', 'UTC'));
        $draft = app(AdminNews::class)->save($this->input());
        $scheduled = app(AdminNews::class)->save($this->input(['slug' => 'terjadwal', 'is_published' => true, 'published_at' => now()->addDay()]));
        $published = app(AdminNews::class)->save($this->input(['slug' => 'terbit', 'is_published' => true]));
        $older = app(AdminNews::class)->save($this->input(['slug' => 'terjadwal-lama', 'is_published' => true, 'published_at' => now()->addDay()]));
        $older->forceFill(['created_at' => now()->subDay()])->save();

        Livewire::test(ListBeritas::class)->set('activeTab', 'semua')
            ->filterTable('created_at', ['dari' => $day, 'sampai' => $day])
            ->assertCanSeeTableRecords([$draft, $scheduled, $published])
            ->assertCanNotSeeTableRecords([$older])
            ->filterTable('status', 'terjadwal')
            ->assertCanSeeTableRecords([$scheduled])
            ->assertCanNotSeeTableRecords([$draft, $published, $older]);
    }

    public function test_news_draft_on_create_and_edit_is_scoped_and_cleared_only_after_a_successful_save(): void
    {
        $prefix = 'primkop.admin.berita.v1.'.auth()->id().'.';
        $create = Livewire::test(CreateBerita::class)
            ->assertSeeHtml('data-news-draft="'.$prefix.'baru"')
            ->assertSeeHtml('data-news-draft-title')
            ->assertSeeHtml('data-news-draft-editor')
            ->assertSee('Pulihkan draf')
            ->call('create')->assertHasFormErrors(['judul'])
            ->assertNotDispatched('berita-draft-saved');
        $create->fillForm($this->input())->call('create')->assertHasNoFormErrors()->assertDispatched('berita-draft-saved');

        $record = Berita::sole();
        $edit = Livewire::test(EditBerita::class, ['record' => $record->id])
            ->assertSeeHtml('data-news-draft="'.$prefix.$record->id.'"')
            ->fillForm(['ringkasan' => ''])
            ->call('save')->assertHasFormErrors(['ringkasan'])
            ->assertNotDispatched('berita-draft-saved');
        $edit->fillForm(['ringkasan' => 'Ringkasan diperbarui.'])
            ->call('save')->assertHasNoFormErrors()->assertDispatched('berita-draft-saved');
    }

    public function test_crud_and_unique_slug_using_existing_columns(): void
    {
        Storage::fake('public');
        Livewire::test(CreateBerita::class)->fillForm($this->input(['foto' => UploadedFile::fake()->image('sampul.jpg')]))->call('create')->assertHasNoFormErrors();
        $record = Berita::firstOrFail();
        $this->assertNull($record->published_at);
        $this->assertTrue(Storage::disk('public')->exists($record->foto));
        $oldPhoto = $record->foto;
        $this->get('/berita/'.$record->slug)->assertNotFound();
        Livewire::test(CreateBerita::class)->fillForm($this->input())->call('create')->assertHasFormErrors(['slug' => 'unique']);
        Livewire::test(EditBerita::class, ['record' => $record->id])
            ->fillForm($this->input(['is_published' => true, 'judul' => 'Berita diubah']))
            ->set('data.foto', [])
            ->set('data.foto', UploadedFile::fake()->image('sampul-baru.webp'))
            ->call('save')->assertHasNoFormErrors();
        $record = $record->fresh();
        $this->assertNotSame($oldPhoto, $record->foto);
        Storage::disk('public')->assertMissing($oldPhoto);
        Storage::disk('public')->assertExists($record->foto);
        $this->get('/berita/'.$record->slug)->assertOk()->assertSee('Berita diubah');
        $this->get('/')->assertOk()->assertViewHas('news', fn (array $news): bool => $news[0]['title'] === 'Berita diubah');
        Livewire::test(ListBeritas::class)->assertCanSeeTableRecords([$record->fresh()])->callTableAction('delete', $record)->assertHasNoTableActionErrors();
        $this->assertModelMissing($record);
        Storage::disk('public')->assertMissing($record->foto);
    }

    public function test_slug_is_generated_from_title_and_unique_and_is_not_changed_when_title_is_edited(): void
    {
        Berita::create([
            'judul' => 'Berita lama',
            'slug' => 'laporan-pagi',
            'ringkasan' => 'Ringkasan lama.',
            'isi' => ['sections' => []],
        ]);
        Berita::create([
            'judul' => 'Berita lama kedua',
            'slug' => 'laporan-pagi-2',
            'ringkasan' => 'Ringkasan lama.',
            'isi' => ['sections' => []],
        ]);

        $record = app(AdminNews::class)->save($this->input([
            'judul' => 'Laporan Pagi',
            'slug' => '',
        ]));

        $this->assertSame('laporan-pagi-3', $record->slug);

        Livewire::test(EditBerita::class, ['record' => $record->id])
            ->fillForm(['judul' => 'Judul berita diganti'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('laporan-pagi-3', $record->fresh()->slug);
    }

    public function test_admin_news_uses_jakarta_wall_time_without_shifting_stored_timestamps(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-31 20:30:00', 'UTC'));

        Livewire::test(CreateBerita::class)
            ->assertSet('data.published_at', '2026-02-01 03:30:00')
            ->fillForm($this->input(['is_published' => true]))
            ->set('data.published_at', '2026-02-01 09:15:00')
            ->call('create')
            ->assertHasNoFormErrors();

        $record = Berita::firstOrFail();
        $this->assertSame('2026-02-01 02:15:00', $record->getRawOriginal('published_at'));
        $this->get('/admin/berita')->assertOk()->assertSee('01 Feb 2026 09:15');
        $this->get('/berita/'.$record->slug)->assertNotFound();

        Livewire::test(EditBerita::class, ['record' => $record->id])
            ->assertSet('data.published_at', '2026-02-01 09:15:00')
            ->fillForm(['judul' => 'Berita dengan jam tayang yang sama'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2026-02-01 02:15:00', $record->refresh()->getRawOriginal('published_at'));
        $this->assertSame('UTC', config('app.timezone'));
        $this->travelBack();
    }

    public function test_draft_and_scheduled_articles_stay_private_on_all_public_pages(): void
    {
        $draft = app(AdminNews::class)->save($this->input());
        $future = app(AdminNews::class)->save($this->input(['judul' => 'Berita masa depan', 'slug' => 'masa-depan', 'is_published' => true, 'published_at' => now()->addDay()->format('Y-m-d H:i:s')]));
        $this->get('/')->assertOk()->assertDontSee($draft->judul)->assertDontSee($future->judul);
        $this->get('/berita')->assertOk()->assertDontSee($draft->judul)->assertDontSee($future->judul);
        $this->get('/berita/'.$future->slug)->assertNotFound();
        auth()->logout();
        session()->flush();
        $this->travel(2)->days();
        $this->get('/berita/'.$future->slug)->assertOk();
    }

    public function test_sanitization_is_applied_on_save_and_again_for_untrusted_stored_content(): void
    {
        $malicious = '<h2 onclick="alert(1)">Judul aman</h2><p style="background:url(javascript:alert(2))">Isi aman</p><script>alert(3)</script><a href="javascript:alert(4)" onmouseover="alert(5)">tautan</a><iframe src="https://example.com"></iframe><img src="javascript:alert(6)" onerror="alert(7)"><a href="https://example.com" target="_blank">tautan aman</a>';
        $record = app(AdminNews::class)->save($this->input(['isi' => $malicious, 'is_published' => true]));
        foreach (['<script', 'onclick', 'javascript:', 'onmouseover', '<iframe', 'style=', 'onerror'] as $bad) {
            $this->assertStringNotContainsString($bad, $record->isi['html']);
        }
        $this->assertStringContainsString('rel="noopener noreferrer"', $record->isi['html']);
        $record->update(['isi' => ['html' => $malicious]]);
        $response = $this->get('/berita/'.$record->slug)->assertOk()->assertSee('<h2>Judul aman</h2>', false)->assertSee('Isi aman');
        foreach (['onclick="alert', 'javascript:alert', 'onmouseover="alert', '<script>alert(3)', '<iframe', 'onerror'] as $bad) {
            $response->assertDontSee($bad, false);
        }
        $response->assertSee('rel="noopener noreferrer"', false);
    }

    public function test_plain_text_legacy_content_is_rendered_as_safe_paragraphs(): void
    {
        $record = Berita::create([
            'judul' => 'Berita teks lama',
            'slug' => 'berita-teks-lama',
            'ringkasan' => 'Ringkasan lama.',
            'isi' => ['html' => 'Isi sementara.'],
            'published_at' => now()->subDay(),
        ]);
        DB::table('beritas')->where('id', $record->id)->update([
            'isi' => "Paragraf pertama.\n\nParagraf kedua lama.",
        ]);

        $response = $this->get('/berita/'.$record->slug)->assertOk();
        $response->assertSee('<p>Paragraf pertama.</p>', false)
            ->assertSee('<p>Paragraf kedua lama.</p>', false)
            ->assertDontSee('Isi sementara.');
    }

    public function test_rich_editor_image_is_rendered_and_upload_rules_reject_svg_and_oversized_files(): void
    {
        Storage::fake('public');
        Storage::fake('tmp-for-tests');

        $livewire = Livewire::test(CreateBerita::class)->instance();
        $editor = collect(BeritaResource::form(Schema::make($livewire))->getComponents(withHidden: true))
            ->first(fn ($component): bool => $component instanceof RichEditor);

        $this->assertInstanceOf(RichEditor::class, $editor);
        $this->assertSame('public', $editor->getFileAttachmentsDiskName());
        $this->assertSame('berita/isi', $editor->getFileAttachmentsDirectory());
        $this->assertSame(['image/jpeg', 'image/png', 'image/webp'], $editor->getFileAttachmentsAcceptedFileTypes());
        $this->assertSame(2048, $editor->getFileAttachmentsMaxSize());
        $this->assertTrue($editor->hasToolbarButton('attachFiles'));

        foreach ([
            UploadedFile::fake()->createWithContent('gambar.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            UploadedFile::fake()->create('gambar-besar.jpg', 2049, 'image/jpeg'),
        ] as $invalidUpload) {
            $invalidUploadPath = $invalidUpload->storeAs('livewire-tmp', $invalidUpload->getClientOriginalName(), 'tmp-for-tests');
            $temporaryUpload = new TemporaryUploadedFile(basename($invalidUploadPath), 'tmp-for-tests');
            $this->assertNull($editor->getUploadedFileAttachment($temporaryUpload));
        }

        $validUploadPath = UploadedFile::fake()->image('gambar-valid.webp')
            ->storeAs('livewire-tmp', 'gambar-valid.webp', 'tmp-for-tests');
        $savedPath = $editor->saveUploadedFileAttachment(new TemporaryUploadedFile(basename($validUploadPath), 'tmp-for-tests'));
        $this->assertMatchesRegularExpression('#^berita/isi/[A-Za-z0-9]+\.webp$#', $savedPath);
        Storage::disk('public')->assertExists($savedPath);

        $path = UploadedFile::fake()->image('isi.jpg')->storeAs('berita/isi', 'gambar-isi.jpg', 'public');
        $record = app(AdminNews::class)->save($this->input([
            'slug' => 'gambar-di-isi',
            'is_published' => true,
            'isi' => '<p>Berita dengan foto isi.</p><img src="'.Storage::disk('public')->url($path).'" alt="Foto di dalam berita">',
        ]));

        $this->get('/berita/'.$record->slug)->assertOk()
            ->assertSee('alt="Foto di dalam berita"', false)
            ->assertSee(Storage::disk('public')->url($path), false);
    }

    public function test_legacy_inline_image_is_loaded_into_editor_at_its_position_and_saved_as_html_once(): void
    {
        $original = config('news.articles.1');
        $record = Berita::create(['judul' => $original['title'], 'slug' => 'artikel-lama', 'ringkasan' => $original['excerpt'], 'isi' => $original['sections'], 'foto' => $original['image'], 'published_at' => now()->subDay()]);
        $image = $original['sections'][0]['image'];
        $imageUrl = asset($image['src']);
        $editorHtml = app(AdminNews::class)->editorContent($record);
        $imagePosition = strpos($editorHtml, 'src="'.$imageUrl.'"');
        $lastParagraphPosition = strpos($editorHtml, e($original['sections'][0]['paragraphs'][2]));

        $this->assertNotFalse($imagePosition);
        $this->assertGreaterThan($lastParagraphPosition, $imagePosition);
        $this->assertSame($original['sections'], $record->fresh()->isi);

        $editorState = Livewire::test(EditBerita::class, ['record' => $record->id])->get('data.isi');
        $this->assertSame(1, substr_count(json_encode($editorState), 'keanggotaan-manfaat-kewajiban-2.jpg'));

        $publicResponse = $this->get('/berita/artikel-lama')->assertOk();
        $this->assertSame(1, substr_count($publicResponse->getContent(), 'src="'.$imageUrl.'"'));

        Livewire::test(EditBerita::class, ['record' => $record->id])
            ->fillForm(['isi' => $editorHtml])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertArrayNotHasKey('inline_images', $record->fresh()->isi);
        $savedResponse = $this->get('/berita/artikel-lama')->assertOk();
        $this->assertSame(1, substr_count($savedResponse->getContent(), 'src="'.$imageUrl.'"'));
    }

    public function test_legacy_image_already_in_html_is_not_appended_again(): void
    {
        $image = config('news.articles.1.sections.0.image');
        $imageUrl = asset($image['src']);
        $record = Berita::create([
            'judul' => 'Berita dengan gambar lama dan HTML',
            'slug' => 'berita-gambar-lama-dan-html',
            'ringkasan' => 'Ringkasan berita.',
            'isi' => [
                'html' => '<p>Isi berita.</p><img src="'.$imageUrl.'" alt="'.$image['alt'].'">',
                'inline_images' => [$image],
            ],
            'published_at' => now()->subDay(),
        ]);

        $editorHtml = app(AdminNews::class)->editorContent($record);
        $this->assertSame(1, substr_count($editorHtml, 'src="'.$imageUrl.'"'));

        $response = $this->get('/berita/'.$record->slug)->assertOk();
        $this->assertSame(1, substr_count($response->getContent(), 'src="'.$imageUrl.'"'));
    }

    public function test_editing_article_content_without_a_cover_keeps_the_existing_cover(): void
    {
        $cover = 'assets/images/news/berita-2.png';
        $record = Berita::create([
            'judul' => 'Keanggotaan, Manfaat, dan Kewajiban',
            'slug' => 'keanggotaan-manfaat-dan-kewajiban',
            'ringkasan' => 'Ringkasan berita.',
            'isi' => ['html' => '<p>Isi sebelumnya.</p>'],
            'foto' => $cover,
            'published_at' => now()->subDay(),
        ]);

        Livewire::test(EditBerita::class, ['record' => $record->id])
            ->fillForm($this->input([
                'judul' => $record->judul,
                'slug' => $record->slug,
                'is_published' => true,
                'foto' => null,
            ]))
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($cover, $record->fresh()->foto);
        $this->get('/berita/'.$record->slug)
            ->assertOk()
            ->assertSee(asset($cover), false);
    }

    public function test_editing_an_article_without_replacing_images_keeps_the_cover_and_inline_image_public(): void
    {
        $disk = Storage::fake('public');
        $cover = UploadedFile::fake()->image('sampul.jpg')->storeAs('news', 'sampul.jpg', 'public');
        $inlineImage = UploadedFile::fake()->image('isi.jpg')->storeAs('berita/isi', 'isi.jpg', 'public');
        $inlineUrl = $disk->url($inlineImage);
        $record = app(AdminNews::class)->save($this->input([
            'is_published' => true,
            'foto' => $cover,
            'isi' => '<p>Dokumentasi kegiatan.</p><img src="'.$inlineUrl.'" alt="Foto kegiatan">',
        ]));

        Livewire::test(EditBerita::class, ['record' => $record->id])
            ->fillForm(['judul' => 'Berita setelah diedit'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($cover, $record->fresh()->foto);
        $disk->assertExists([$cover, $inlineImage]);

        auth()->logout();
        $this->get(route('news.show', ['slug' => $record->slug]))
            ->assertOk()
            ->assertSee('Berita setelah diedit')
            ->assertSee('Dokumentasi kegiatan.')
            ->assertSeeHtml('src="'.$disk->url($cover).'"')
            ->assertSeeHtml('src="'.$inlineUrl.'"')
            ->assertSeeHtml('alt="Foto kegiatan"');
    }

    public function test_cover_validation_and_member_access(): void
    {
        Storage::fake('public');
        Livewire::test(CreateBerita::class)->fillForm($this->input(['foto' => UploadedFile::fake()->create('cover.pdf', 10, 'application/pdf')]))->call('create')->assertHasFormErrors(['foto']);
        Livewire::test(CreateBerita::class)->fillForm($this->input(['foto' => UploadedFile::fake()->createWithContent('cover.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')]))->call('create')->assertHasFormErrors(['foto']);
        Livewire::test(CreateBerita::class)->fillForm($this->input(['foto' => UploadedFile::fake()->image('large.jpg')->size(2049)]))->call('create')->assertHasFormErrors(['foto']);
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
        $this->actingAs($member->user)->get('/admin/berita')->assertForbidden();
        $this->get('/admin/berita/create')->assertForbidden();
    }

    public function test_public_news_uses_database_cover_and_placeholder_for_a_missing_file(): void
    {
        Storage::fake('public');
        $photo = UploadedFile::fake()->image('db-cover.png')->storeAs('news', 'db-cover.png', 'public');
        $record = app(AdminNews::class)->save($this->input([
            'slug' => 'gambar-dari-database',
            'foto' => $photo,
            'is_published' => true,
        ]));
        $imageUrl = Storage::disk('public')->url($photo);

        $this->get('/berita')->assertOk()->assertSee($imageUrl, false);
        $this->get('/berita/'.$record->slug)->assertOk()->assertSee($imageUrl, false);

        $record->update(['foto' => 'news/file-hilang.png']);
        $this->get('/berita/'.$record->slug)
            ->assertOk()
            ->assertSee(asset('images/demo/placeholder.png'), false);
    }
}
