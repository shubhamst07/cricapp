<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OtpPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_otp_email_dispatches_via_brevo_api_and_resets_password(): void
    {
        config(['services.brevo.key' => 'xkeysib-test-key']);

        $user = User::factory()->create([
            'name' => 'Shubham Thakur',
            'email' => 'shubhamthakurst07@gmail.com',
        ]);

        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<test-id@brevo>'], 201),
        ]);

        $response = $this->post(route('password.email'), [
            'email' => 'shubhamthakurst07@gmail.com',
        ]);

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('step', 2);
        $response->assertSessionHas('status');
        $response->assertSessionMissing('warning');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $request['sender']['email'] === 'shubhamthakurst007@gmail.com'
                && $request['to'][0]['email'] === 'shubhamthakurst07@gmail.com';
        });

        $cached = Cache::get('pwd_reset_otp_' . md5('shubhamthakurst07@gmail.com'));
        $this->assertNotNull($cached);

        $resetResponse = $this->post(route('password.verify-otp'), [
            'email' => 'shubhamthakurst07@gmail.com',
            'otp' => $cached['otp'],
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ]);

        $resetResponse->assertRedirect('/');
        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_admin_email_shows_warning_instead_of_fake_sent_status_when_providers_fail(): void
    {
        config(['services.brevo.key' => null, 'services.resend.key' => null]);

        User::factory()->create([
            'name' => 'Shubham Thakur',
            'email' => 'shubhamthakurst07@gmail.com',
        ]);

        Mail::shouldReceive('send')->once()->andThrow(new \RuntimeException('SMTP blocked'));

        $response = $this->post(route('password.email'), [
            'email' => 'shubhamthakurst07@gmail.com',
        ]);

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('step', 2);
        $response->assertSessionHas('warning');
        $response->assertSessionMissing('status');
    }
}
