<?php

namespace Tests\Feature;

use App\Model\Entity\User;
use App\Services\System\GoogleAuthService;
use App\Services\System\RedisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(string $email): User
    {
        return User::query()->create([
            'name' => 'Google Admin',
            'email' => $email,
            'password' => Hash::make('secret123'),
            'role' => 'admin',
        ]);
    }

    public function test_pkce_and_claim_validation(): void
    {
        $this->assertSame(
            'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
            GoogleAuthService::pkceCodeChallenge('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk')
        );

        $now = time();
        $email = GoogleAuthService::validateGoogleClaims([
            'aud' => 'client-123',
            'iss' => 'https://accounts.google.com',
            'exp' => (string) ($now + 300),
            'email_verified' => 'true',
            'email' => 'Admin@Example.com',
        ], 'client-123', ['example.com'], $now);

        $this->assertSame('admin@example.com', $email);
    }

    public function test_google_config_redirect_callback_and_single_use_exchange(): void
    {
        config()->set('services.google.client_id', 'client-123.apps.googleusercontent.com');
        config()->set('services.google.client_secret', 'secret-xyz');
        config()->set('services.google.redirect_uri', 'https://payment.example.com/api/auth/google/callback');
        config()->set('services.google.allowed_domains', ['example.test']);

        $email = 'ga-'.Str::lower(Str::random(8)).'@example.test';
        $this->makeAdmin($email);

        $this->getJson('/api/auth/google/config')
            ->assertOk()
            ->assertJson(['enabled' => true]);

        $redirect = $this->get('/api/auth/google/redirect');
        $redirect->assertRedirect();
        $target = (string) $redirect->headers->get('Location');
        parse_str((string) parse_url($target, PHP_URL_QUERY), $query);
        $state = (string) ($query['state'] ?? '');
        $this->assertNotSame('', $state);
        $this->assertSame('S256', $query['code_challenge_method'] ?? '');

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['id_token' => 'fake-id-token'], 200),
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'aud' => 'client-123.apps.googleusercontent.com',
                'iss' => 'https://accounts.google.com',
                'exp' => (string) (time() + 300),
                'email_verified' => 'true',
                'email' => $email,
            ], 200),
        ]);

        // Callback stores a one-time exchange code instead of leaking a token in URL.
        $callback = $this->get('/api/auth/google/callback?code=auth-code&state='.$state);
        $callback->assertRedirect();
        $callbackLoc = (string) $callback->headers->get('Location');
        $this->assertSame('/login', parse_url($callbackLoc, PHP_URL_PATH));
        parse_str((string) parse_url($callbackLoc, PHP_URL_QUERY), $cbQuery);
        $exchangeCode = (string) ($cbQuery['google_code'] ?? '');
        $this->assertNotSame('', $exchangeCode);

        // Exchange returns Sanctum token + unencrypted log_viewer_token cookie.
        $exchange = $this->postJson('/api/auth/google/exchange', ['code' => $exchangeCode]);
        $exchange->assertOk()
            ->assertJsonPath('user.email', $email)
            ->assertCookie('log_viewer_token');
        $this->assertNotEmpty($exchange->json('token'));

        // Replaying the same exchange code is rejected.
        $this->postJson('/api/auth/google/exchange', ['code' => $exchangeCode])
            ->assertStatus(422);
    }

    public function test_google_callback_rejects_unregistered_email(): void
    {
        config()->set('services.google.client_id', 'client-123.apps.googleusercontent.com');
        config()->set('services.google.client_secret', 'secret-xyz');
        config()->set('services.google.redirect_uri', 'https://payment.example.com/api/auth/google/callback');
        config()->set('services.google.allowed_domains', ['example.test']);

        $state = bin2hex(random_bytes(32));
        app(RedisService::class)->set("oauth_google_state:{$state}", ['code_verifier' => 'v', 'created_at' => time()], 300);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['id_token' => 'fake-id-token-2'], 200),
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'aud' => 'client-123.apps.googleusercontent.com',
                'iss' => 'https://accounts.google.com',
                'exp' => (string) (time() + 300),
                'email_verified' => 'true',
                'email' => 'stranger@example.test',
            ], 200),
        ]);

        $denied = $this->get('/api/auth/google/callback?code=auth-code&state='.$state);
        $denied->assertRedirect();
        $deniedLoc = (string) $denied->headers->get('Location');
        $this->assertSame('/login', parse_url($deniedLoc, PHP_URL_PATH));
        parse_str((string) parse_url($deniedLoc, PHP_URL_QUERY), $deniedQuery);
        $this->assertNotEmpty($deniedQuery['google_error'] ?? '');
    }
}
