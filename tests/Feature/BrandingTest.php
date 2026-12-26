<?php

namespace Tests\Feature;

use App\Model\Entity\User;
use App\Services\System\BrandingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    private const TINY_PNG_DATA_URI = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=';

    private function makeUser(string $role): User
    {
        return User::query()->create([
            'name' => 'Branding Tester',
            'email' => 'br-'.Str::lower(Str::random(8)).'@example.test',
            'password' => Hash::make('secret123'),
            'role' => $role,
        ]);
    }

    public function test_branding_requires_admin_for_management(): void
    {
        $this->getJson('/api/branding')->assertOk()->assertJsonPath('data.short_name', 'MP');
        $this->getJson('/api/admin/branding')->assertStatus(401);
        $this->postJson('/api/admin/branding', ['app_name' => 'Nope'])->assertStatus(401);

        $subUser = $this->makeUser('user');
        Sanctum::actingAs($subUser);
        $this->getJson('/api/admin/branding')->assertStatus(403);
        $this->postJson('/api/admin/branding', ['app_name' => 'Nope'])->assertStatus(403);
    }

    public function test_admin_can_update_upload_serve_and_reset_branding(): void
    {
        Storage::fake('public');

        $admin = $this->makeUser('admin');
        Sanctum::actingAs($admin);

        // Fallback SVG favicon works before customization.
        $defaultFav = $this->get('/favicon.ico');
        $defaultFav->assertOk();
        $this->assertStringStartsWith('image/svg+xml', (string) $defaultFav->headers->get('Content-Type'));

        // Reject SVG uploads and javascript: URLs.
        $this->postJson('/api/admin/branding', [
            'favicon_url' => 'data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=',
        ])->assertStatus(400);
        $this->postJson('/api/admin/branding', [
            'logo_url' => 'javascript:alert(1)',
        ])->assertStatus(400);

        // Valid update + PNG favicon upload.
        $res = $this->postJson('/api/admin/branding', [
            'app_name' => 'Anugerah Pay',
            'short_name' => 'AP',
            'title' => 'Anugerah Pay </script> Console',
            'tagline' => 'Unified Payments',
            'accent_color' => '#10b981',
            'favicon_url' => self::TINY_PNG_DATA_URI,
        ]);
        $res->assertOk();
        $faviconUrl = (string) $res->json('data.favicon_url');
        $this->assertStringStartsWith(BrandingService::STORAGE_PREFIX, $faviconUrl);
        $filename = substr($faviconUrl, strlen(BrandingService::STORAGE_PREFIX));
        Storage::disk('public')->assertExists('branding/'.$filename);

        // Uploaded asset is served directly with nosniff.
        $asset = $this->get($faviconUrl);
        $asset->assertOk();
        $this->assertSame('image/png', $asset->headers->get('Content-Type'));
        $this->assertSame('nosniff', $asset->headers->get('X-Content-Type-Options'));

        // `/favicon.ico` now serves the uploaded PNG.
        $fav = $this->get('/favicon.ico');
        $fav->assertOk();
        $this->assertSame('image/png', $fav->headers->get('Content-Type'));

        // HTML shell injects escaped title, favicon link, and safe JSON.
        $shell = $this->get('/login');
        $shell->assertOk();
        $html = $shell->getContent();
        $this->assertStringContainsString('<link rel="icon" href="'.$faviconUrl.'">', $html);
        $this->assertStringContainsString('Anugerah Pay &lt;/script&gt; Console', $html);
        $this->assertStringContainsString('window.__APP_BRANDING__', $html);
        $this->assertStringNotContainsString('Anugerah Pay </script> Console', $html);

        // Reset restores defaults and removes uploaded file.
        $this->deleteJson('/api/admin/branding/reset')
            ->assertOk()
            ->assertJsonPath('data.app_name', BrandingService::DEFAULT_APP_NAME);
        Storage::disk('public')->assertMissing('branding/'.$filename);

        $afterReset = $this->get('/favicon.ico');
        $afterReset->assertOk();
        $this->assertStringStartsWith('image/svg+xml', (string) $afterReset->headers->get('Content-Type'));
    }
}
