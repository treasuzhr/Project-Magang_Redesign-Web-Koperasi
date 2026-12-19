<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MemberAvatarTest extends TestCase
{
    use RefreshDatabase;

    public function test_avatar_page_renders_profile_and_upload_interface_and_requires_member_session(): void
    {
        $this->get('/anggota/ubah-avatar')->assertRedirect('/login');

        $this->memberSession(['member.authenticated' => true])
            ->get('/anggota/ubah-avatar')
            ->assertOk()
            ->assertSee('Ganti foto profil akun Anda.')
            ->assertSee('Seret foto ke sini atau pilih file')
            ->assertSee('JPG, PNG, atau WEBP. Maksimal 2 MB.')
            ->assertSee('Belum ada foto profil')
            ->assertSee('href="'.route('anggota.avatar.edit').'"', false)
            ->assertDontSee('href="'.route('anggota.soon').'"', false)
            ->assertDontSee('member-nav__item is-active');
    }

    public function test_avatar_upload_rejects_missing_unsupported_and_oversized_files(): void
    {
        $session = ['member.authenticated' => true];

        $this->memberSession($session)
            ->from('/anggota/ubah-avatar')
            ->post('/anggota/ubah-avatar')
            ->assertSessionHasErrors(['avatar' => 'Pilih foto dulu sebelum mengunggah.']);

        $this->memberSession($session)
            ->from('/anggota/ubah-avatar')
            ->post('/anggota/ubah-avatar', [
                'avatar' => UploadedFile::fake()->create('dokumen.pdf', 5, 'application/pdf'),
            ])
            ->assertSessionHasErrors(['avatar' => 'Format file tidak didukung. Pilih foto JPG, PNG, atau WEBP.']);

        $this->memberSession($session)
            ->from('/anggota/ubah-avatar')
            ->post('/anggota/ubah-avatar', [
                'avatar' => UploadedFile::fake()->image('besar.png')->size(2049),
            ])
            ->assertSessionHasErrors(['avatar' => 'Ukuran foto terlalu besar. Pilih foto di bawah 2 MB.']);
    }

    public function test_valid_avatar_upload_persists_file_and_updates_member_profile(): void
    {
        Storage::fake('public');

        $this->memberSession(['member.authenticated' => true])
            ->post('/anggota/ubah-avatar', [
                'avatar' => UploadedFile::fake()->image('foto.png'),
            ])
            ->assertRedirect('/anggota/ubah-avatar')
            ->assertSessionHas('status', 'Foto profil berhasil diperbarui.');

        $anggota = auth()->user()->anggota;
        $this->assertStringStartsWith('avatars/', $anggota->avatar_path);
        Storage::disk('public')->assertExists($anggota->avatar_path);

        $this->get('/anggota/ubah-avatar')
            ->assertOk()
            ->assertSee(Storage::disk('public')->url($anggota->avatar_path), false)
            ->assertSee('Foto profil saat ini');
    }

    public function test_sidebar_uses_the_persisted_profile_on_every_portal_page(): void
    {
        Storage::fake('public');
        $this->memberSession(['member.authenticated' => true])->get('/anggota/ubah-avatar');
        $user = auth()->user();
        $path = 'avatars/profile.png';
        Storage::disk('public')->put($path, 'avatar');
        $user->anggota->update(['avatar_path' => $path, 'jabatan' => null]);
        $avatarUrl = Storage::disk('public')->url($path);

        foreach ([
            '/anggota',
            '/anggota/simpanan/pokok',
            '/anggota/pinjaman',
            '/anggota/shu',
            '/anggota/pesanan',
            '/anggota/dokumen',
            '/anggota/ubah-password',
            '/anggota/ubah-avatar',
        ] as $page) {
            $this->get($page)
                ->assertOk()
                ->assertSee($avatarUrl, false)
                ->assertSee('v=', false)
                ->assertSee('Belum diisi')
                ->assertSee('onerror=', false);
        }
    }

    public function test_missing_avatar_file_uses_initials_instead_of_a_broken_image(): void
    {
        Storage::fake('public');
        $this->memberSession(['member.authenticated' => true])->get('/anggota/ubah-avatar');
        $user = auth()->user();
        $user->anggota->update(['avatar_path' => 'avatars/missing.png']);

        $this->get('/anggota/ubah-password')
            ->assertOk()
            ->assertDontSee('<img class="member-avatar__image"', false)
            ->assertSee('AF');
    }

    public function test_bundled_demo_avatar_is_available_without_storage_and_can_be_removed(): void
    {
        Storage::fake('public');
        $this->memberSession();
        $member = auth()->user()->anggota;
        $member->update(['nomor_anggota' => 'DEMO-001']);
        $bundled = config('member-avatar.bundled')['DEMO-001'];

        $this->assertFileExists(public_path($bundled));
        $this->get('/anggota/ubah-avatar')->assertOk()->assertSee(asset($bundled), false);

        $member->update(['avatar_path' => 'avatars/'.basename($bundled)]);
        $this->get('/anggota/ubah-avatar')->assertOk()->assertSee(asset($bundled), false);

        $this->delete('/anggota/ubah-avatar')->assertRedirect('/anggota/ubah-avatar')
            ->assertSessionHas('status', 'Foto profil berhasil dihapus.');
        $this->get('/anggota/ubah-avatar')->assertOk()->assertDontSee(asset($bundled), false);
    }

    public function test_replacing_avatar_removes_the_previous_file(): void
    {
        Storage::fake('public');
        $this->memberSession(['member.authenticated' => true])->get('/anggota/ubah-avatar');
        $user = auth()->user();
        $oldPath = 'avatars/old.png';
        Storage::disk('public')->put($oldPath, 'old-avatar');
        $user->anggota->update(['avatar_path' => $oldPath]);

        $this->post('/anggota/ubah-avatar', [
            'avatar' => UploadedFile::fake()->image('new.png'),
        ])->assertRedirect('/anggota/ubah-avatar');

        $newPath = $user->fresh()->anggota->avatar_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_avatar_delete_requires_member_session_and_reports_when_no_photo_exists(): void
    {
        $this->delete('/anggota/ubah-avatar')->assertRedirect('/login');

        $this->memberSession(['member.authenticated' => true])
            ->delete('/anggota/ubah-avatar')
            ->assertRedirect('/anggota/ubah-avatar')
            ->assertSessionHas('status', 'Belum ada foto profil untuk dihapus.');
    }

    public function test_avatar_delete_removes_file_and_clears_member_profile(): void
    {
        Storage::fake('public');
        $this->memberSession(['member.authenticated' => true]);
        $user = auth()->user();
        $path = 'avatars/profile.png';
        Storage::disk('public')->put($path, 'avatar');
        $user->anggota->update(['avatar_path' => $path]);

        $this->delete('/anggota/ubah-avatar')
            ->assertRedirect('/anggota/ubah-avatar')
            ->assertSessionHas('status', 'Foto profil berhasil dihapus.');

        $this->assertNull($user->fresh()->anggota->avatar_path);
        Storage::disk('public')->assertMissing($path);

        $this->get('/anggota/ubah-password')
            ->assertOk()
            ->assertDontSee(Storage::disk('public')->url($path), false)
            ->assertSee('AF');
    }
}
