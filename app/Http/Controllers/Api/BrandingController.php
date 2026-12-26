<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Helper\ResponseHelper;
use App\Services\System\BrandingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Throwable;

class BrandingController extends Controller
{
    public function __construct(private readonly BrandingService $brandingService) {}

    public function publicShow(): JsonResponse
    {
        return ResponseHelper::successResponse($this->brandingService->get(), 'Success');
    }

    public function show(): JsonResponse
    {
        return ResponseHelper::successResponse($this->brandingService->get(), 'Success');
    }

    public function update(Request $request): JsonResponse
    {
        $payload = $request->only([
            'app_name',
            'short_name',
            'title',
            'tagline',
            'favicon_url',
            'logo_url',
            'apple_touch_icon_url',
            'accent_color',
        ]);

        try {
            $branding = $this->brandingService->update($payload);

            return ResponseHelper::successResponse($branding, 'Branding settings updated');
        } catch (InvalidArgumentException $e) {
            return ResponseHelper::failedResponse($e->getMessage(), $e->getMessage(), 400);
        } catch (Throwable $e) {
            return ResponseHelper::failedResponse($e->getMessage(), $e->getMessage(), 400);
        }
    }

    public function reset(): JsonResponse
    {
        try {
            $branding = $this->brandingService->reset();

            return ResponseHelper::successResponse($branding, 'Branding settings reset to default');
        } catch (Throwable $e) {
            return ResponseHelper::failedResponse($e->getMessage(), $e->getMessage(), 400);
        }
    }
}
