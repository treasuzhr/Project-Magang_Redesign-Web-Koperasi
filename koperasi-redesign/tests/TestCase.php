<?php

namespace Tests;

use App\AdminLoans;
use App\Models\Anggota;
use App\Models\Berita;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function loanOfficer(string $role, ?PinjamanJenis $kind = null): User
    {
        return User::factory()->create([
            'role' => $role,
            'unit_pinjaman_id' => $kind?->id,
            'must_change_password' => false,
        ]);
    }

    protected function loanUnitHead(string $code = 'usipa'): User
    {
        $unit = PinjamanJenis::firstOrCreate(['kode' => $code], [
            'nama' => $code, 'bunga_persen_per_bulan' => 1, 'plafon_maks' => 15000000, 'tenor_maks' => 10,
        ]);

        return $this->loanOfficer('kepala_unit', $unit);
    }

    protected function approveLoan(Pinjaman $loan): Pinjaman
    {
        $original = auth()->user();
        $service = app(AdminLoans::class);
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        $service->checkDocuments($loan);
        $this->actingAs($this->loanOfficer('juru_bayar'));
        $service->verify($loan);
        if ($loan->jenis->kode === PinjamanJenis::USP_KHUSUS) {
            $this->actingAs($this->loanOfficer('ketua_primkop'));
            $service->approve($loan);
        }
        $this->actingAs($original);

        return $loan;
    }

    protected function seedNewsArticles(array $articles): void
    {
        Berita::query()->delete();
        foreach (collect($articles)->map(fn (array $article): array => $article + ['slug' => Str::slug($article['title'])])->unique('slug') as $article) {
            Berita::create(['judul' => $article['title'], 'slug' => $article['slug'], 'ringkasan' => $article['excerpt'], 'isi' => $article['sections'] ?? [], 'foto' => $article['image'] ?? null, 'penulis' => $article['author'] ?? null, 'published_at' => $article['datetime']]);
        }
    }

    protected function memberSession(array $session = []): static
    {
        if (($session['member.authenticated'] ?? true) === false) {
            Auth::logout();

            return $this->withSession($session);
        }
        if (! auth()->check()) {
            $user = User::factory()->create(['name' => 'Anggota Demo', 'must_change_password' => false]);
            Anggota::factory()->create(['user_id' => $user->id]);
            $this->actingAs($user);
        }
        unset($session['member.authenticated']);

        return $this->withSession($session);
    }
}
