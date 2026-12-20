<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Rotates the hardcoded credentials of the shared TEST project.
 *
 * The migration is applied by the normal migrate run, so this test executes it
 * directly against a legacy row to prove the data fix.
 */
class TestProjectCredentialRotationTest extends TestCase
{
    private function runMigration(): void
    {
        $migration = require database_path('migrations/2026_12_20_000001_rotate_legacy_test_project_credentials.php');
        $migration->up();
    }

    public function test_legacy_test_project_credentials_are_rotated(): void
    {
        DB::table('projects')->where('type', 'TEST')->delete();

        $id = DB::table('projects')->insertGetId([
            'name' => 'System Test Project',
            'type' => 'TEST',
            'slug' => 'duitku',
            'key' => 'test_key',
            'secure' => 'test_secure',
            'callback' => 'https://example.com/callback',
            'value' => 'test_project_token_system',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->runMigration();

        $project = DB::table('projects')->where('id', $id)->first();

        $this->assertNotSame('test_project_token_system', $project->value);
        $this->assertNotSame('test_key', $project->key);
        $this->assertNotSame('test_secure', $project->secure);
        $this->assertSame(60, strlen((string) $project->value));
        $this->assertSame(10, strlen((string) $project->key));
        $this->assertSame(20, strlen((string) $project->secure));
    }

    public function test_already_random_credentials_are_left_untouched(): void
    {
        DB::table('projects')->where('type', 'TEST')->delete();

        $existing = [
            'key' => Str::random(10),
            'secure' => Str::random(20),
            'value' => Str::random(60),
        ];

        $id = DB::table('projects')->insertGetId([
            'name' => 'System Test Project',
            'type' => 'TEST',
            'slug' => 'duitku',
            'callback' => 'https://example.com/callback',
            ...$existing,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->runMigration();

        $project = DB::table('projects')->where('id', $id)->first();

        $this->assertSame($existing['key'], $project->key);
        $this->assertSame($existing['secure'], $project->secure);
        $this->assertSame($existing['value'], $project->value);
    }

    public function test_non_test_projects_are_never_touched(): void
    {
        DB::table('projects')->where('type', 'TEST')->delete();

        $id = DB::table('projects')->insertGetId([
            'name' => 'Merchant Project',
            'type' => 'MTM',
            'slug' => 'duitku',
            'key' => 'keep-me-key',
            'secure' => 'keep-me-secure',
            'callback' => 'https://example.com/callback',
            'value' => 'keep-me-token',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->runMigration();

        $project = DB::table('projects')->where('id', $id)->first();

        $this->assertSame('keep-me-key', $project->key);
        $this->assertSame('keep-me-secure', $project->secure);
        $this->assertSame('keep-me-token', $project->value);
    }
}
