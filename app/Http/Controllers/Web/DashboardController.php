<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\System\BrandingService;
use App\Support\MediaStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DashboardController extends Controller
{
    public const COOKIE_NAME = 'log_viewer_token';

    public function __construct(private readonly BrandingService $brandingService) {}

    /**
     * Serves the backoffice shell. Authentication happens through the OTP API,
     * there is deliberately no password login any more.
     */
    public function index(): View
    {
        return view('backoffice', [
            'branding' => $this->brandingService->get(),
        ]);
    }

    public function favicon(): Response|BinaryFileResponse|RedirectResponse
    {
        $branding = $this->brandingService->get();
        $faviconUrl = $branding['favicon_url'] ?? '';

        if (str_starts_with($faviconUrl, BrandingService::STORAGE_PREFIX)) {
            $filename = substr($faviconUrl, strlen(BrandingService::STORAGE_PREFIX));
            $signed = MediaStorage::isS3Active()
                ? MediaStorage::signedUrl('branding/'.$filename)
                : null;
            if ($signed !== null) {
                return redirect()->away($signed, 302, ['Cache-Control' => 'no-cache']);
            }
            $resolved = $this->brandingService->resolveAssetFile($filename);
            if ($resolved !== null) {
                return response()->file($resolved['path'], [
                    'Content-Type' => $resolved['content_type'],
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'public, max-age=300',
                ]);
            }
        } elseif ($faviconUrl !== '' && (str_starts_with($faviconUrl, 'http://') || str_starts_with($faviconUrl, 'https://'))) {
            return redirect()->away($faviconUrl, 302, [
                'Cache-Control' => 'no-cache',
            ]);
        }

        return response(BrandingService::fallbackFaviconSvg($branding), 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    public function brandingAsset(string $filename): BinaryFileResponse|Response|RedirectResponse
    {
        if (MediaStorage::isS3Active()) {
            $signed = MediaStorage::signedUrl('branding/'.$filename);
            if ($signed !== null) {
                return redirect()->away($signed, 302, ['Cache-Control' => 'no-cache']);
            }
        }

        $resolved = $this->brandingService->resolveAssetFile($filename);
        if ($resolved === null) {
            return response('Not Found', 404);
        }

        return response()->file($resolved['path'], [
            'Content-Type' => $resolved['content_type'],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        $token = $request->cookie(self::COOKIE_NAME);

        if ($token) {
            $accessToken = PersonalAccessToken::findToken($token);
            if ($accessToken) {
                $accessToken->delete();
            }
        }

        return redirect()->route('login')
            ->withoutCookie(self::COOKIE_NAME);
    }
}
