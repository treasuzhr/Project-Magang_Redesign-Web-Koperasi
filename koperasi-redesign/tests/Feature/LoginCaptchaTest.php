<?php

namespace Tests\Feature;

use App\Models\Anggota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginCaptchaTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_displays_a_six_character_alphanumeric_captcha(): void
    {
        $response = $this->get('/login');
        $captchaCode = session('captcha_answer');

        $response->assertOk()->assertSeeHtml('<label for="memberId">Username</label>')->assertSee('id="captchaCode"', false)->assertSee(route('login.captcha'), false)
            ->assertSeeHtml('type="button" class="captcha-refresh" id="refreshCaptcha" aria-label="Segarkan kode"');
        $this->assertMatchesRegularExpression('/\A[A-HJ-NP-Z2-9]{6}\z/', $captchaCode);
        $this->assertIsInt(session('captcha_answer_created_at'));
    }

    public function test_refresh_returns_and_stores_a_new_alphanumeric_captcha(): void
    {
        $this->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp]);
        $response = $this->get('/login/captcha?refresh=1');
        $captchaCode = session('captcha_answer');

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertDontSee($captchaCode);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertMatchesRegularExpression('/\A[A-HJ-NP-Z2-9]{6}\z/', $captchaCode);
        $this->assertNotSame('AB2CDE', $captchaCode);
        $this->assertStringNotContainsString($captchaCode, $response->getContent());
        $this->assertSame($captchaCode, session('captcha_answer'));
        $this->assertIsInt(session('captcha_answer_created_at'));
    }

    public function test_expired_captcha_is_rejected_and_consumed(): void
    {
        $this->withSession([
            'captcha_answer' => 'AB2CDE',
            'captcha_answer_created_at' => now()->subSeconds(181)->timestamp,
        ])->from('/login')->post('/login', [
            'member_id' => 'TEST-NRP',
            'password' => 'secret',
            'captcha' => 'AB2CDE',
        ])->assertRedirect('/login')
            ->assertSessionHasErrors(['captcha' => 'Kode sudah kedaluwarsa, muat ulang gambar.'])
            ->assertSessionMissing('captcha_answer')
            ->assertSessionMissing('captcha_answer_created_at');
    }

    public function test_login_rejects_an_incorrect_captcha(): void
    {
        $this->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp])
            ->from('/login')
            ->post('/login', [
                'member_id' => 'TEST-NRP',
                'password' => 'secret',
                'captcha' => 'ZZ9XYZ',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('captcha')
            ->assertSessionMissing('member.authenticated');
    }

    public function test_login_rejects_captcha_with_different_case_or_extra_spaces_and_issues_a_fresh_code(): void
    {
        $member = Anggota::factory()->create();
        $member->user->update(['must_change_password' => false]);
        foreach (['ab2cde', ' AB2CDE '] as $answer) {
            $this->withSession(['captcha_answer' => 'AB2CDE', 'captcha_answer_created_at' => now()->timestamp])
                ->from('/login')->post('/login', [
                    'member_id' => $member->user->nip,
                    'password' => 'password',
                    'captcha' => $answer,
                ])->assertRedirect('/login')->assertSessionHasErrors('captcha')
                ->assertSessionMissing('captcha_answer')->assertSessionMissing('captcha_answer_created_at')
                ->assertSessionHasInput('member_id', $member->user->nip)
                ->assertSessionMissing('_old_input.captcha')->assertSessionMissing('_old_input.password');
            $this->assertGuest();
            $this->get('/login')->assertOk();
            $this->assertMatchesRegularExpression('/\A[A-HJ-NP-Z2-9]{6}\z/', session('captcha_answer'));
        }
    }
}
