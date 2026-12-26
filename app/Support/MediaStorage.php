<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Unified media storage for branding assets and payment method icons.
 *
 * Uses the `s3` disk (compatible with MinIO over HTTPS) when `MEDIA_DISK=s3`
 * or `FILESYSTEM_DISK=s3`; otherwise falls back to the local `public` disk.
 */
class MediaStorage
{
    public static function activeMediaDisk(?string $mediaDisk, string $filesystemDisk): string
    {
        $explicit = trim((string) $mediaDisk);
        if ($explicit !== '') {
            return strtolower($explicit) === 's3' ? 's3' : 'public';
        }

        return strtolower(trim($filesystemDisk)) === 's3' ? 's3' : 'public';
    }

    public static function currentDisk(): string
    {
        return self::activeMediaDisk(
            config('filesystems.media_disk'),
            (string) config('filesystems.default', 'local')
        );
    }

    public static function isS3Active(): bool
    {
        return self::currentDisk() === 's3';
    }

    public static function s3PublicBaseUrl(
        string $bucket,
        string $region,
        ?string $endpoint,
        ?string $publicUrl,
        bool $pathStyle,
    ): ?string {
        $explicit = trim((string) $publicUrl);
        if ($explicit !== '') {
            return rtrim($explicit, '/');
        }

        $bucket = trim($bucket);
        if ($bucket === '') {
            return null;
        }

        $ep = trim((string) $endpoint);
        if ($ep !== '') {
            $epClean = rtrim($ep, '/');
            if ($pathStyle) {
                return "{$epClean}/{$bucket}";
            }

            $parts = parse_url($epClean);
            if (is_array($parts) && ! empty($parts['scheme']) && ! empty($parts['host'])) {
                $port = isset($parts['port']) ? ':'.$parts['port'] : '';
                $path = isset($parts['path']) ? rtrim($parts['path'], '/') : '';

                return "{$parts['scheme']}://{$bucket}.{$parts['host']}{$port}{$path}";
            }

            return "{$epClean}/{$bucket}";
        }

        $region = trim($region) !== '' ? trim($region) : 'us-east-1';

        return $pathStyle
            ? "https://s3.{$region}.amazonaws.com/{$bucket}"
            : "https://{$bucket}.s3.{$region}.amazonaws.com";
    }

    public static function extractManagedS3Key(string $url, string $baseUrl, string $requiredPrefix): ?string
    {
        $base = rtrim($baseUrl, '/');
        if ($base === '' || ! str_starts_with($url, $base.'/')) {
            return null;
        }

        $key = substr($url, strlen($base) + 1);
        if (! str_starts_with($key, $requiredPrefix) || str_contains($key, '..') || str_contains($key, '\\')) {
            return null;
        }

        return $key;
    }

    public static function configuredS3BaseUrl(): ?string
    {
        return self::s3PublicBaseUrl(
            (string) config('filesystems.disks.s3.bucket', ''),
            (string) config('filesystems.disks.s3.region', 'us-east-1'),
            config('filesystems.disks.s3.endpoint'),
            config('filesystems.disks.s3.url'),
            (bool) config('filesystems.disks.s3.use_path_style_endpoint', false),
        );
    }

    /**
     * Store bytes under `$relative` (e.g. `branding/favicon_1.png` or `payment-methods/pm_1.png`).
     *
     * @return array{url: string, key: string, disk: string}
     */
    public static function putPublicBytes(string $relative, string $bytes): array
    {
        $relative = ltrim($relative, '/');
        $diskName = self::currentDisk();

        if ($diskName === 's3') {
            $baseUrl = self::configuredS3BaseUrl();
            if ($baseUrl === null) {
                throw new InvalidArgumentException('S3/MinIO storage is selected but AWS_BUCKET is not configured.');
            }

            Storage::disk('s3')->put($relative, $bytes);

            return [
                'url' => rtrim($baseUrl, '/').'/'.$relative,
                'key' => $relative,
                'disk' => 's3',
            ];
        }

        Storage::disk('public')->put($relative, $bytes);

        return [
            'url' => '/storage/'.$relative,
            'key' => $relative,
            'disk' => 'public',
        ];
    }

    public static function deleteBrandingAsset(string $url, string $storagePrefix, string $keyPrefix): void
    {
        if (str_starts_with($url, $storagePrefix)) {
            $filename = substr($url, strlen($storagePrefix));
            if ($filename !== '' && ! str_contains($filename, '..') && ! str_contains($filename, '/') && ! str_contains($filename, '\\')) {
                Storage::disk('public')->delete($keyPrefix.$filename);
            }

            return;
        }

        $baseUrl = self::configuredS3BaseUrl();
        if ($baseUrl !== null) {
            $key = self::extractManagedS3Key($url, $baseUrl, $keyPrefix);
            if ($key !== null) {
                Storage::disk('s3')->delete($key);
            }
        }
    }
}
