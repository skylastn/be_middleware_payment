<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Interface\RedisServiceInterface;
use App\Mail\AdminOtpMail;
use App\Model\Entity\AccessRole;
use App\Model\Entity\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminSessionLifetimeTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->admin = User::firstOrCreate(
            ['email' => 'session_ttl_test@example.com'],
            [
                'name' => 'Session TTL Test',
                'password' => Hash::make('password'),
                'role' => UserRole::ADMIN,
            ]
        );
    }

    protected function tearDown(): void
    {
        $this->admin->tokens()->delete();
        app(RedisServiceInterface::class)->del(
            'admin_otp:admin_login:'.$this->admin->email,
            'admin_otp:daily:'.$this->admin->email.':'.now()->format('Ymd'),
        );
        parent::tearDown();
    }

    public function test_login_issues_token_with_expiry(): void
    {
        $response = $this->loginWithOtp()->assertOk();

        $this->assertNotNull($response->json('expires_at'));

        $token = $this->admin->tokens()->where('name', 'backoffice')->latest('id')->first();
        $this->assertNotNull($token);
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->isFuture());
    }

    public function test_expired_token_cannot_access_admin_routes(): void
    {
        $plain = $this->admin->createToken('backoffice', ['*'], now()->subMinute())->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$plain)
            ->getJson('/api/admin/me')
            ->assertUnauthorized();
    }

    public function test_login_revokes_previous_backoffice_tokens(): void
    {
        $old = $this->admin->createToken('backoffice', ['*'], now()->addDay())->plainTextToken;

        $this->loginWithOtp()->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$old)
            ->getJson('/api/admin/me')
            ->assertUnauthorized();

        $this->assertSame(1, $this->admin->tokens()->where('name', 'backoffice')->count());
    }

    public function test_otp_cannot_be_reused_after_login(): void
    {
        $code = $this->requestOtpCode();

        $this->postJson('/api/login/verify-otp', ['email' => $this->admin->email, 'code' => $code])->assertOk();

        $this->postJson('/api/login/verify-otp', ['email' => $this->admin->email, 'code' => $code])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_wrong_otp_is_rejected(): void
    {
        $this->postJson('/api/login/request-otp', ['email' => $this->admin->email])->assertOk();

        $this->postJson('/api/login/verify-otp', ['email' => $this->admin->email, 'code' => '000000'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_expired_otp_is_rejected(): void
    {
        $code = $this->requestOtpCode();

        app(RedisServiceInterface::class)->del(
            'admin_otp:admin_login:'.$this->admin->email,
            'admin_otp:daily:'.$this->admin->email.':'.now()->format('Ymd'),
        );

        $this->postJson('/api/login/verify-otp', ['email' => $this->admin->email, 'code' => $code])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_otp_is_locked_after_max_attempts(): void
    {
        $this->postJson('/api/login/request-otp', ['email' => $this->admin->email])->assertOk();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login/verify-otp', ['email' => $this->admin->email, 'code' => '000000'])
                ->assertStatus(422);
        }

        $this->postJson('/api/login/verify-otp', ['email' => $this->admin->email, 'code' => '000000'])
            ->assertStatus(422)
            ->assertJsonPath('errors.code.0', 'Too many attempts. Request a new code.');

        $this->assertNull(app(RedisServiceInterface::class)->get('admin_otp:admin_login:'.$this->admin->email));
    }

    public function test_otp_is_not_issued_for_unknown_email(): void
    {
        $this->postJson('/api/login/request-otp', ['email' => 'nobody@example.com'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_otp_resend_cooldown_is_enforced(): void
    {
        $this->postJson('/api/login/request-otp', ['email' => $this->admin->email])->assertOk();

        $second = $this->postJson('/api/login/request-otp', ['email' => $this->admin->email])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->assertStringContainsString('Please wait', $second->json('errors.email.0'));
    }

    public function test_otp_daily_limit_is_three_codes(): void
    {
        $redis = app(RedisServiceInterface::class);
        $otpKey = 'admin_otp:admin_login:'.$this->admin->email;

        // Each successful send starts a new cooldown, so clear the OTP key between
        // requests to simulate the cooldown having elapsed.
        for ($i = 1; $i <= 3; $i++) {
            $this->postJson('/api/login/request-otp', ['email' => $this->admin->email])->assertOk();
            $redis->del($otpKey);
        }

        $fourth = $this->postJson('/api/login/request-otp', ['email' => $this->admin->email])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->assertStringContainsString('3 login codes per day', $fourth->json('errors.email.0'));

        // The quota resets at midnight, so the counter must not outlive the day.
        $dailyKey = 'admin_otp:daily:'.$this->admin->email.':'.now()->format('Ymd');
        $ttl = $redis->ttl($dailyKey);
        $this->assertGreaterThan(0, $ttl);
        $secondsLeftToday = (int) round(now()->diffInSeconds(now()->endOfDay(), false));
        $this->assertLessThanOrEqual($secondsLeftToday, $ttl);
    }

    public function test_rejected_requests_do_not_consume_the_daily_quota(): void
    {
        $redis = app(RedisServiceInterface::class);
        $dailyKey = 'admin_otp:daily:'.$this->admin->email.':'.now()->format('Ymd');

        $this->postJson('/api/login/request-otp', ['email' => 'nobody@example.com'])->assertStatus(422);
        $this->assertNull($redis->get($dailyKey));

        $this->postJson('/api/login/request-otp', ['email' => $this->admin->email])->assertOk();
        $this->assertSame(1, (int) $redis->get($dailyKey));

        // Cooldown rejection must not increment either.
        $this->postJson('/api/login/request-otp', ['email' => $this->admin->email])->assertStatus(422);
        $this->assertSame(1, (int) $redis->get($dailyKey));
    }

    public function test_logout_revokes_current_token(): void
    {
        $plain = $this->admin->createToken('backoffice', ['*'], now()->addDay())->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$plain)
            ->postJson('/api/admin/logout')
            ->assertOk();

        // Asserted on storage: the guard caches the resolved user for the rest of the test process.
        $this->assertSame(0, $this->admin->tokens()->where('name', 'backoffice')->count());
    }

    private function requestOtpCode(): string
    {
        $this->postJson('/api/login/request-otp', ['email' => $this->admin->email])->assertOk();

        $mail = Mail::sent(AdminOtpMail::class)->last();
        $this->assertNotNull($mail);

        return $mail->code;
    }

    private function loginWithOtp(): TestResponse
    {
        $code = $this->requestOtpCode();

        return $this->postJson('/api/login/verify-otp', ['email' => $this->admin->email, 'code' => $code]);
    }

    public function test_non_admin_with_sub_role_can_request_and_verify_otp(): void
    {
        $role = AccessRole::create(['name' => 'OTP Dev', 'key' => 'otp-dev-'.uniqid(), 'is_active' => true]);
        $user = User::create([
            'name' => 'OTP Developer',
            'email' => 'otp-dev-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);

        Mail::fake();

        $this->postJson('/api/login/request-otp', ['email' => $user->email])->assertOk();

        $code = Mail::sent(AdminOtpMail::class)->last()->code;

        $this->postJson('/api/login/verify-otp', ['email' => $user->email, 'code' => $code])
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['email', 'role']]);

        $user->tokens()->delete();
        $user->forceDelete();
        $role->forceDelete();
    }

    public function test_user_without_sub_role_cannot_login(): void
    {
        $user = User::create([
            'name' => 'No Access',
            'email' => 'no-access-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
        ]);

        Mail::fake();

        $this->postJson('/api/login/request-otp', ['email' => $user->email])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        Mail::assertNothingSent();

        $user->forceDelete();
    }
}
