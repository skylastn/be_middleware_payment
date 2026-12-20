<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * The shared TEST project used by UAT / test orders was created with
     * hardcoded credentials. Its `value` is the merchant API token, so it must
     * be random. New rows already get random values; this rotates existing ones.
     */
    private const LEGACY_VALUES = ['test_project_token_system', 'test_key', 'test_secure'];

    public function up(): void
    {
        if (! Schema::hasTable('projects')) {
            return;
        }

        DB::table('projects')
            ->where('type', 'TEST')
            ->where(function ($query): void {
                foreach (self::LEGACY_VALUES as $legacy) {
                    $query->orWhere('value', $legacy)
                        ->orWhere('key', $legacy)
                        ->orWhere('secure', $legacy);
                }
            })
            ->orderBy('id')
            ->get()
            ->each(function (object $project): void {
                DB::table('projects')->where('id', $project->id)->update([
                    'key' => Str::random(10),
                    'secure' => Str::random(20),
                    'value' => Str::random(60),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        // Credentials are intentionally not restored: the old values are public.
    }
};
