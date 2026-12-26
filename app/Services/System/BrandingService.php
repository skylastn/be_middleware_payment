<?php

namespace App\Services\System;

use App\Model\Entity\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class BrandingService
{
    public const CACHE_KEY = 'branding:config:v1';

    public const CACHE_TTL_SECONDS = 300;

    public const STORAGE_PREFIX = '/storage/branding/';

    public const MAX_ASSET_BYTES = 524288; // 512 KB

    public const KEY_APP_NAME = 'branding_app_name';

    public const KEY_SHORT_NAME = 'branding_short_name';

    public const KEY_TITLE = 'branding_title';

    public const KEY_TAGLINE = 'branding_tagline';

    public const KEY_FAVICON_URL = 'branding_favicon_url';

    public const KEY_LOGO_URL = 'branding_logo_url';

    public const KEY_APPLE_TOUCH_ICON_URL = 'branding_apple_touch_icon_url';

    public const KEY_ACCENT_COLOR = 'branding_accent_color';

    public const KEYS = [
        self::KEY_APP_NAME,
        self::KEY_SHORT_NAME,
        self::KEY_TITLE,
        self::KEY_TAGLINE,
        self::KEY_FAVICON_URL,
        self::KEY_LOGO_URL,
        self::KEY_APPLE_TOUCH_ICON_URL,
        self::KEY_ACCENT_COLOR,
    ];

    public const DEFAULT_APP_NAME = 'Middleware Payment';

    public const DEFAULT_SHORT_NAME = 'MP';

    public const DEFAULT_TITLE = 'Backoffice - Middleware Payment';

    public const DEFAULT_TAGLINE = 'Payment Gateway Middleware';

    public const DEFAULT_ACCENT_COLOR = '#0284c7';

    /**
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        return [
            'app_name' => self::DEFAULT_APP_NAME,
            'short_name' => self::DEFAULT_SHORT_NAME,
            'title' => self::DEFAULT_TITLE,
            'tagline' => self::DEFAULT_TAGLINE,
            'favicon_url' => '',
            'logo_url' => '',
            'apple_touch_icon_url' => '',
            'accent_color' => self::DEFAULT_ACCENT_COLOR,
        ];
    }

    /**
     * @param  array<string, string>  $pairs
     * @return array<string, string>
     */
    public static function fromPairs(array $pairs): array
    {
        $rawAppName = trim((string) ($pairs[self::KEY_APP_NAME] ?? ''));
        $appName = $rawAppName !== '' ? $rawAppName : self::DEFAULT_APP_NAME;

        $rawShort = trim((string) ($pairs[self::KEY_SHORT_NAME] ?? ''));
        $shortName = $rawShort !== '' ? mb_substr($rawShort, 0, 4) : self::DEFAULT_SHORT_NAME;

        $rawTitle = trim((string) ($pairs[self::KEY_TITLE] ?? ''));
        $title = $rawTitle !== '' ? $rawTitle : "Backoffice - {$appName}";

        $tagline = array_key_exists(self::KEY_TAGLINE, $pairs)
            ? trim((string) $pairs[self::KEY_TAGLINE])
            : self::DEFAULT_TAGLINE;

        $faviconRaw = trim((string) ($pairs[self::KEY_FAVICON_URL] ?? ''));
        $faviconUrl = self::isSafeAssetUrl($faviconRaw) ? $faviconRaw : '';

        $logoRaw = trim((string) ($pairs[self::KEY_LOGO_URL] ?? ''));
        $logoUrl = self::isSafeAssetUrl($logoRaw) ? $logoRaw : '';

        $touchRaw = trim((string) ($pairs[self::KEY_APPLE_TOUCH_ICON_URL] ?? ''));
        $appleTouchIconUrl = self::isSafeAssetUrl($touchRaw) ? $touchRaw : '';

        $accentColor = self::sanitizeHexColor((string) ($pairs[self::KEY_ACCENT_COLOR] ?? ''));

        return [
            'app_name' => $appName,
            'short_name' => $shortName,
            'title' => $title,
            'tagline' => $tagline,
            'favicon_url' => $faviconUrl,
            'logo_url' => $logoUrl,
            'apple_touch_icon_url' => $appleTouchIconUrl,
            'accent_color' => $accentColor,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function get(): array
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_array($cached) && isset($cached['app_name'], $cached['accent_color'])) {
                return $cached;
            }
        } catch (Throwable) {
            // Fail open to DB.
        }

        $config = $this->loadFromDb();

        try {
            Cache::put(self::CACHE_KEY, $config, self::CACHE_TTL_SECONDS);
        } catch (Throwable) {
            // Fail open without caching.
        }

        return $config;
    }

    /**
     * @return array<string, string>
     */
    public function loadFromDb(): array
    {
        try {
            $rows = Setting::query()
                ->whereIn('key', self::KEYS)
                ->orderBy('id')
                ->get(['key', 'value']);
        } catch (Throwable $e) {
            Log::warning('Failed to load branding settings; using defaults.', [
                'error' => $e->getMessage(),
            ]);

            return self::defaults();
        }

        $pairs = [];
        foreach ($rows as $row) {
            if (! array_key_exists($row->key, $pairs)) {
                $pairs[$row->key] = (string) $row->value;
            }
        }

        return self::fromPairs($pairs);
    }

    public function invalidateCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // Ignore cache errors during invalidation.
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public function update(array $input): array
    {
        $current = $this->loadFromDb();
        $next = $current;
        $updates = [];
        $replacedLocalFiles = [];

        if (array_key_exists('app_name', $input) && is_string($input['app_name'])) {
            $trimmed = trim($input['app_name']);
            if ($trimmed === '') {
                $next['app_name'] = self::DEFAULT_APP_NAME;
            } elseif (mb_strlen($trimmed) > 80) {
                throw new InvalidArgumentException('App name must be 80 characters or fewer.');
            } else {
                $next['app_name'] = $trimmed;
            }
            $updates[self::KEY_APP_NAME] = $next['app_name'];
        }

        if (array_key_exists('short_name', $input) && is_string($input['short_name'])) {
            $trimmed = trim($input['short_name']);
            if ($trimmed === '') {
                $next['short_name'] = self::DEFAULT_SHORT_NAME;
            } elseif (mb_strlen($trimmed) > 4) {
                throw new InvalidArgumentException('Short mark must be 4 characters or fewer.');
            } else {
                $next['short_name'] = $trimmed;
            }
            $updates[self::KEY_SHORT_NAME] = $next['short_name'];
        }

        if (array_key_exists('title', $input) && is_string($input['title'])) {
            $trimmed = trim($input['title']);
            if ($trimmed === '') {
                $next['title'] = "Backoffice - {$next['app_name']}";
            } elseif (mb_strlen($trimmed) > 120) {
                throw new InvalidArgumentException('Browser title must be 120 characters or fewer.');
            } else {
                $next['title'] = $trimmed;
            }
            $updates[self::KEY_TITLE] = $next['title'];
        }

        if (array_key_exists('tagline', $input) && is_string($input['tagline'])) {
            $trimmed = trim($input['tagline']);
            if (mb_strlen($trimmed) > 160) {
                throw new InvalidArgumentException('Tagline must be 160 characters or fewer.');
            }
            $next['tagline'] = $trimmed;
            $updates[self::KEY_TAGLINE] = $next['tagline'];
        }

        if (array_key_exists('accent_color', $input) && is_string($input['accent_color'])) {
            $trimmed = trim($input['accent_color']);
            if ($trimmed !== '' && ! self::isValidHexColor($trimmed)) {
                throw new InvalidArgumentException('Accent color must be a valid hex code (e.g. #0284c7).');
            }
            $next['accent_color'] = self::sanitizeHexColor($trimmed);
            $updates[self::KEY_ACCENT_COLOR] = $next['accent_color'];
        }

        $slots = [
            'favicon' => ['input' => 'favicon_url', 'key' => self::KEY_FAVICON_URL],
            'logo' => ['input' => 'logo_url', 'key' => self::KEY_LOGO_URL],
            'apple-touch-icon' => ['input' => 'apple_touch_icon_url', 'key' => self::KEY_APPLE_TOUCH_ICON_URL],
        ];

        foreach ($slots as $slot => $meta) {
            $field = $meta['input'];
            if (! array_key_exists($field, $input) || $input[$field] === null) {
                continue;
            }
            if (! is_string($input[$field])) {
                throw new InvalidArgumentException("Invalid value for {$field}.");
            }
            $processed = $this->processAsset($slot, trim($input[$field]));
            if ($processed !== $current[$field] && $current[$field] !== '') {
                $replacedLocalFiles[] = $current[$field];
            }
            $next[$field] = $processed;
            $updates[$meta['key']] = $processed;
        }

        foreach ($updates as $key => $value) {
            $this->upsertSetting($key, $value);
        }

        $stillUsed = [$next['favicon_url'], $next['logo_url'], $next['apple_touch_icon_url']];
        foreach ($replacedLocalFiles as $oldUrl) {
            if (! in_array($oldUrl, $stillUsed, true)) {
                $this->removeLocalAsset($oldUrl);
            }
        }

        $this->invalidateCache();

        return $next;
    }

    /**
     * @return array<string, string>
     */
    public function reset(): array
    {
        $current = $this->loadFromDb();

        Setting::query()->whereIn('key', self::KEYS)->delete();

        foreach ([$current['favicon_url'], $current['logo_url'], $current['apple_touch_icon_url']] as $url) {
            $this->removeLocalAsset($url);
        }

        $this->invalidateCache();

        return self::defaults();
    }

    /**
     * @return array{path: string, content_type: string}|null
     */
    public function resolveAssetFile(string $filename): ?array
    {
        if (! self::isSafeBrandingFilename($filename)) {
            return null;
        }

        $contentType = self::contentTypeForFilename($filename);
        if ($contentType === null) {
            return null;
        }

        $relative = 'branding/'.$filename;
        $disk = Storage::disk('public');
        if (! $disk->exists($relative)) {
            return null;
        }

        return [
            'path' => $disk->path($relative),
            'content_type' => $contentType,
        ];
    }

    private function upsertSetting(string $key, string $value): void
    {
        $rows = Setting::query()
            ->where('key', $key)
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            Setting::query()->create(['key' => $key, 'value' => $value]);

            return;
        }

        $first = $rows->shift();
        $first->update(['value' => $value]);

        foreach ($rows as $duplicate) {
            $duplicate->delete();
        }
    }

    private function processAsset(string $slot, string $raw): string
    {
        if ($raw === '') {
            return '';
        }

        if (str_starts_with($raw, 'data:')) {
            $parts = explode(';base64,', $raw, 2);
            if (count($parts) !== 2) {
                throw new InvalidArgumentException('Invalid image upload payload.');
            }
            $header = strtolower($parts[0]);
            if (str_contains($header, 'svg')) {
                throw new InvalidArgumentException('SVG uploads are not allowed. Use ICO, PNG, JPG, or WebP.');
            }
            if (! str_starts_with($header, 'data:image/')) {
                throw new InvalidArgumentException('Only image uploads are allowed.');
            }

            $bytes = base64_decode(trim($parts[1]), true);
            if ($bytes === false || $bytes === '') {
                throw new InvalidArgumentException('Invalid base64 image data.');
            }
            if (strlen($bytes) > self::MAX_ASSET_BYTES) {
                throw new InvalidArgumentException('Image size must be 512 KB or smaller.');
            }

            $ext = self::detectAssetExtension($slot, $bytes);
            $filename = $slot.'_'.Str::uuid()->toString().'.'.$ext;
            Storage::disk('public')->put('branding/'.$filename, $bytes);

            return self::STORAGE_PREFIX.$filename;
        }

        if (strlen($raw) > 500) {
            throw new InvalidArgumentException('Asset URL must be 500 characters or fewer.');
        }

        if (! self::isSafeAssetUrl($raw)) {
            throw new InvalidArgumentException(
                'Invalid asset URL. Use an uploaded image, a relative /storage/... path, or an http(s):// URL.'
            );
        }

        return $raw;
    }

    private function removeLocalAsset(string $url): void
    {
        if (! str_starts_with($url, self::STORAGE_PREFIX)) {
            return;
        }
        $filename = substr($url, strlen(self::STORAGE_PREFIX));
        if (! self::isSafeBrandingFilename($filename)) {
            return;
        }
        Storage::disk('public')->delete('branding/'.$filename);
    }

    public static function isValidHexColor(string $value): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $value);
    }

    public static function sanitizeHexColor(string $value): string
    {
        $trimmed = trim($value);

        return self::isValidHexColor($trimmed) ? strtolower($trimmed) : self::DEFAULT_ACCENT_COLOR;
    }

    public static function isSafeAssetUrl(string $value): bool
    {
        if ($value === '') {
            return true;
        }
        if (preg_match('/[\x00-\x1F\x7F\s\\\\]/', $value)) {
            return false;
        }
        if (str_starts_with($value, '/')) {
            return ! str_starts_with($value, '//') && ! str_contains($value, '..');
        }
        $parts = parse_url($value);
        if (! is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        return in_array($scheme, ['http', 'https'], true) && ! empty($parts['host']);
    }

    public static function isSafeBrandingFilename(string $filename): bool
    {
        if ($filename === '' || strlen($filename) > 120 || str_contains($filename, '..')) {
            return false;
        }
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $filename)) {
            return false;
        }

        return self::contentTypeForFilename($filename) !== null;
    }

    public static function contentTypeForFilename(string $filename): ?string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return match ($ext) {
            'ico' => 'image/x-icon',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => null,
        };
    }

    public static function detectAssetExtension(string $slot, string $bytes): string
    {
        $detected = null;
        if (str_starts_with($bytes, "\x00\x00\x01\x00")) {
            $detected = 'ico';
        } elseif (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            $detected = 'png';
        } elseif (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            $detected = 'jpg';
        } elseif (strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
            $detected = 'webp';
        }

        $allowed = match ($slot) {
            'favicon' => ['ico', 'png', 'webp'],
            'logo' => ['png', 'jpg', 'webp'],
            'apple-touch-icon' => ['png', 'webp'],
            default => ['png', 'webp'],
        };

        if ($detected === null || ! in_array($detected, $allowed, true)) {
            throw new InvalidArgumentException(
                "Unsupported image format for {$slot}. Allowed: ".strtoupper(implode(', ', $allowed)).'.'
            );
        }

        return $detected;
    }

    /**
     * @param  array<string, string>  $branding
     */
    public static function fallbackFaviconSvg(array $branding): string
    {
        $accent = self::sanitizeHexColor((string) ($branding['accent_color'] ?? ''));
        $short = mb_strtoupper(mb_substr((string) ($branding['short_name'] ?? self::DEFAULT_SHORT_NAME), 0, 2));
        $label = htmlspecialchars($short, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $fontSize = mb_strlen($short) <= 1 ? 34 : 26;

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="{$accent}"/>
      <stop offset="100%" stop-color="#6366f1"/>
    </linearGradient>
  </defs>
  <rect width="64" height="64" rx="16" fill="url(#bg)"/>
  <text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="#ffffff" font-family="-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif" font-size="{$fontSize}" font-weight="800" letter-spacing="-1">{$label}</text>
</svg>
SVG;
    }
}
