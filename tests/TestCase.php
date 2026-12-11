<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * The test suite runs on a throwaway SQLite database so it never writes to
     * the local MySQL database used at runtime. Set TEST_DB_CONNECTION=mysql in
     * phpunit.xml (or the environment) to run against a real server instead.
     */
    private static bool $testDatabaseMigrated = false;

    /**
     * Test classes that build their own isolated schema set this to false.
     */
    protected bool $usesSharedTestDatabase = true;

    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->usesSharedTestDatabase || config('database.default') !== 'sqlite') {
            return;
        }

        config(['database.connections.sqlite.database' => database_path('testing.sqlite')]);
        DB::purge('sqlite');

        $this->migrateTestDatabaseOnce();
        $this->truncateTestDatabase();
    }

    private function migrateTestDatabaseOnce(): void
    {
        if (self::$testDatabaseMigrated) {
            return;
        }

        // Rebuild the throwaway database for every test run so it never depends
        // on leftovers from a previous run (or on the local MySQL database).
        $database = config('database.connections.sqlite.database');
        if ($database && $database !== ':memory:' && file_exists($database)) {
            unlink($database);
        }
        if ($database && $database !== ':memory:' && ! file_exists($database)) {
            touch($database);
        }

        Artisan::call('migrate', ['--force' => true]);

        self::$testDatabaseMigrated = true;
    }

    private function truncateTestDatabase(): void
    {
        $schema = Schema::connection('sqlite');
        $tables = array_diff(
            $schema->getTableListing(),
            ['migrations', 'telescope_entries', 'telescope_entries_tags', 'telescope_monitoring'],
        );

        if ($tables === []) {
            return;
        }

        $schema->disableForeignKeyConstraints();
        foreach ($tables as $table) {
            $name = Str::contains($table, '.') ? explode('.', $table, 2)[1] : $table;
            DB::connection('sqlite')->table($name)->truncate();
        }
        $schema->enableForeignKeyConstraints();
    }
}
