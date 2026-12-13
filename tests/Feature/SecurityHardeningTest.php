<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Helper\UrlHelper;
use App\Model\Entity\Order;
use App\Model\Entity\User;
use App\Model\Request\Payout\CreatePayoutRequest;
use App\Services\Payment\PaymentService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    private const ONE_PIXEL_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8AAAwAB/AGtE0mSAAAAAElFTkSuQmCC';

    private function admin(): User
    {
        return User::create([
            'name' => 'Hardening Admin',
            'email' => 'hardening-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::ADMIN,
        ]);
    }

    public function test_svg_upload_is_rejected(): void
    {
        Storage::fake('public');

        $this->expectExceptionMessage('SVG images are not allowed');

        app(PaymentService::class)->processPaymentMethodImage([
            'image' => 'data:image/svg+xml;base64,'.base64_encode('<svg onload="alert(1)"></svg>'),
        ]);
    }

    public function test_non_image_payload_is_rejected_even_with_an_image_mime_prefix(): void
    {
        Storage::fake('public');

        $this->expectExceptionMessage('Unsupported image format');

        app(PaymentService::class)->processPaymentMethodImage([
            'image' => 'data:image/png;base64,'.base64_encode('<?php echo "pwned";'),
        ]);
    }

    public function test_real_png_is_accepted_and_stored_with_a_png_extension(): void
    {
        Storage::fake('public');

        $data = app(PaymentService::class)->processPaymentMethodImage([
            'image' => 'data:image/png;base64,'.self::ONE_PIXEL_PNG,
        ]);

        $this->assertStringStartsWith('payment-methods/', $data['image']);
        $this->assertStringEndsWith('.png', $data['image']);
        Storage::disk('public')->assertExists($data['image']);
    }

    public function test_private_and_local_callback_urls_are_not_public(): void
    {
        foreach ([
            'https://127.0.0.1/callback',
            'https://10.0.0.5/callback',
            'https://192.168.1.10/callback',
            'https://169.254.169.254/latest/meta-data',
            'https://localhost/callback',
            'https://redis.internal/callback',
            'http://8.8.8.8/callback',
            'not-a-url',
        ] as $url) {
            $this->assertFalse(UrlHelper::isPublicHttpsUrl($url), "expected {$url} to be rejected");
        }

        $this->assertTrue(UrlHelper::isPublicHttpsUrl('https://8.8.8.8/callback'));
    }

    public function test_payout_callback_url_must_be_a_public_https_url(): void
    {
        $rules = (new CreatePayoutRequest)->rules();

        $base = ['amount' => 10, 'bank_details' => ['bank_account' => '123']];

        $private = Validator::make($base + ['callback_url' => 'https://127.0.0.1/hook'], $rules);
        $this->assertTrue($private->fails());

        $insecure = Validator::make($base + ['callback_url' => 'http://example.com/hook'], $rules);
        $this->assertTrue($insecure->fails());

        $public = Validator::make($base + ['callback_url' => 'https://8.8.8.8/hook'], $rules);
        $this->assertFalse($public->fails());

        $omitted = Validator::make($base, $rules);
        $this->assertFalse($omitted->fails());
    }

    public function test_login_otp_does_not_reveal_whether_an_email_is_registered(): void
    {
        $unknown = $this->postJson('/api/login/request-otp', ['email' => 'nobody-'.uniqid().'@example.com']);
        $unknown->assertStatus(422);

        $user = User::create([
            'name' => 'No Sub Role',
            'email' => 'no-subrole-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
        ]);
        $ineligible = $this->postJson('/api/login/request-otp', ['email' => $user->email]);
        $ineligible->assertStatus(422);

        // Same error payload => an attacker cannot tell the two apart.
        $this->assertSame(
            $unknown->json('errors.email'),
            $ineligible->json('errors.email')
        );
    }

    public function test_per_page_is_clamped_to_a_safe_maximum(): void
    {
        Order::create([
            'id' => 'CLAMP-1',
            'type' => 'CLM',
            'reference' => 'CLM-'.uniqid(),
            'status' => 'PENDING',
            'mode' => 'sandbox',
            'amount' => 1000,
        ]);

        $this->actingAs($this->admin(), 'sanctum');

        $this->getJson('/api/admin/orders?per_page=1000000')
            ->assertOk()
            ->assertJsonPath('perPage', 100);

        $this->getJson('/api/admin/orders?per_page=0')
            ->assertOk()
            ->assertJsonPath('perPage', 1);
    }

    public function test_callback_test_endpoint_is_not_reachable_in_production(): void
    {
        $original = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->postJson('/api/callback/test', ['ping' => true])->assertStatus(404);
        } finally {
            $this->app['env'] = $original;
        }
    }
}
