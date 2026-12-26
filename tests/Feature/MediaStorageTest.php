<?php

namespace Tests\Feature;

use App\Services\System\BrandingService;
use App\Support\MediaStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaStorageTest extends TestCase
{
    use RefreshDatabase;

    private const TINY_PNG_DATA_URI = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=';

    public function test_disk_selection_and_minio_url_resolution(): void
    {
        $this->assertSame('public', MediaStorage::activeMediaDisk(null, 'local'));
        $this->assertSame('s3', MediaStorage::activeMediaDisk(null, 's3'));
        $this->assertSame('s3', MediaStorage::activeMediaDisk('S3', 'local'));
        $this->assertSame('public', MediaStorage::activeMediaDisk('public', 's3'));

        $this->assertSame(
            'https://minio.example.com/payments',
            MediaStorage::s3PublicBaseUrl('payments', 'us-east-1', 'https://minio.example.com/', null, true)
        );
        $this->assertSame(
            'https://payments.minio.example.com',
            MediaStorage::s3PublicBaseUrl('payments', 'us-east-1', 'https://minio.example.com', null, false)
        );
        $this->assertSame(
            'https://cdn.example.com/media',
            MediaStorage::s3PublicBaseUrl('payments', 'us-east-1', 'https://minio.example.com', 'https://cdn.example.com/media/', true)
        );
        $this->assertNull(
            MediaStorage::extractManagedS3Key('https://minio.example.com/payments/branding/../secret.png', 'https://minio.example.com/payments', 'branding/')
        );
    }

    public function test_branding_uploads_and_deletes_on_s3_disk_when_enabled(): void
    {
        Storage::fake('s3');

        config()->set('filesystems.media_disk', 's3');
        config()->set('filesystems.disks.s3.bucket', 'payments');
        config()->set('filesystems.disks.s3.endpoint', 'https://minio.example.com');
        config()->set('filesystems.disks.s3.url', null);
        config()->set('filesystems.disks.s3.use_path_style_endpoint', true);

        $service = app(BrandingService::class);
        $updated = $service->update(['favicon_url' => self::TINY_PNG_DATA_URI]);

        $this->assertStringStartsWith('https://minio.example.com/payments/branding/favicon_', $updated['favicon_url']);
        $key = MediaStorage::extractManagedS3Key($updated['favicon_url'], 'https://minio.example.com/payments', 'branding/');
        $this->assertNotNull($key);
        Storage::disk('s3')->assertExists($key);

        $service->reset();
        Storage::disk('s3')->assertMissing($key);
    }
}
