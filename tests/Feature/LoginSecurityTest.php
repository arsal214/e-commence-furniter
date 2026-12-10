<?php

namespace Tests\Feature;

use App\Models\LoginSession;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function twoFactorUser(): array
    {
        $user = User::factory()->create(['password' => 'secret-pass']);
        $secret = Totp::newSecret();
        $backup = $user->enableTwoFactor($secret);

        return [$user, $secret, $backup];
    }

    public function test_password_alone_does_not_sign_in_when_2fa_is_on(): void
    {
        [$user, $secret] = $this->twoFactorUser();

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass'])->assertRedirect(route('login.2fa'));
        $this->assertGuest();

        $this->post('/login/2fa', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/login/2fa', ['code' => Totp::at($secret, intdiv(time(), 30))]);
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->two_factor_secret);
    }

    public function test_backup_code_works_once(): void
    {
        [$user, , $backup] = $this->twoFactorUser();

        $this->assertTrue($user->passesTwoFactor(strtoupper($backup[0])));
        $this->assertFalse($user->fresh()->passesTwoFactor($backup[0]));
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);
    }

    public function test_new_device_sign_in_sends_an_alert_but_a_known_device_does_not(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $user = User::factory()->create(['password' => 'secret-pass']);
        LoginSession::create(['user_id' => $user->id, 'session_hash' => str_repeat('b', 64), 'user_agent' => 'Known/1', 'last_seen_at' => now()]);

        $this->withHeader('User-Agent', 'Known/1')->post('/login', ['email' => $user->email, 'password' => 'secret-pass']);
        \Illuminate\Support\Facades\Mail::assertNothingSent();

        $this->post('/logout');
        $this->withHeader('User-Agent', 'Firefox/120 Windows')->post('/login', ['email' => $user->email, 'password' => 'secret-pass']);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\NewSignInMail::class, fn ($m) => $m->hasTo($user->email) && $m->device === 'Firefox on Windows');
    }

    public function test_password_change_sends_an_alert(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $user = User::factory()->create(['password' => 'old-password']);

        $this->actingAs($user)->post('/my-account/password', ['current_password' => 'old-password', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1']);

        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\PasswordChangedMail::class, fn ($m) => $m->hasTo($user->email));
    }

    public function test_password_reset_signs_out_every_device_and_alerts(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $user = User::factory()->create();
        $device = LoginSession::create(['user_id' => $user->id, 'session_hash' => str_repeat('c', 64), 'last_seen_at' => now()]);
        $token = \Illuminate\Support\Facades\Password::createToken($user);

        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])->assertRedirect('/login');

        $this->assertSame('remote', $device->fresh()->end_reason);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\PasswordChangedMail::class, fn ($m) => $m->hasTo($user->email));
    }

    public function test_email_changes_only_after_the_code_sent_to_the_old_email(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)->post('/my-account/settings', ['name' => 'Sam', 'email' => 'new@example.com']);
        $this->assertSame('old@example.com', $user->fresh()->email);
        $codeFor = fn ($to) => \Illuminate\Support\Facades\Mail::sent(\App\Mail\SellerVerifyCodeMail::class, fn ($m) => $m->hasTo($to))->first()->code;
        $code = $codeFor('old@example.com');
        $newCode = $codeFor('new@example.com');

        $this->post('/my-account/email/confirm', ['code' => $code, 'new_code' => '000000'])->assertSessionHasErrors('new_code');
        $this->post('/my-account/email/confirm', ['code' => '000000', 'new_code' => $newCode])->assertSessionHasErrors('code');
        $this->assertSame('old@example.com', $user->fresh()->email);

        $this->post('/my-account/email/confirm', ['code' => $code, 'new_code' => $newCode]);
        $this->assertSame('new@example.com', $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\EmailChangedMail::class, fn ($m) => $m->hasTo('old@example.com') && ! $m->hasTo('new@example.com'));
    }

    public function test_sign_in_is_recorded_and_a_remote_sign_out_ends_that_device(): void
    {
        $user = User::factory()->create();
        $other = LoginSession::create(['user_id' => $user->id, 'session_hash' => str_repeat('a', 64), 'ip_address' => '10.0.0.5', 'user_agent' => 'Chrome/1 Windows', 'last_seen_at' => now()]);

        $this->actingAs($user)->get('/my-account/settings')->assertOk()->assertSee('Sign-in history');
        $this->assertSame(2, LoginSession::where('user_id', $user->id)->count());

        $this->post(route('sessions.end', $other))->assertRedirect();
        $this->assertSame('remote', $other->fresh()->end_reason);
    }
}
