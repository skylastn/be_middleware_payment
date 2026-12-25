<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $tables = $this->tablesWithPrefix('log__');

        foreach ($tables as $oldTable) {
            $newTable = 'z__'.$oldTable;
            if (! Schema::hasTable($newTable)) {
                Schema::rename($oldTable, $newTable);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tables = $this->tablesWithPrefix('z__log__');

        foreach ($tables as $newTable) {
            $oldTable = substr($newTable, 3); // drop 'z__'
            if (! Schema::hasTable($oldTable)) {
                Schema::rename($newTable, $oldTable);
            }
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function tablesWithPrefix(string $prefix)
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $names = collect(DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ?", [$prefix.'%']))
                ->pluck('name');
        } elseif ($driver === 'pgsql') {
            $names = collect(DB::select(
                'SELECT tablename AS name FROM pg_tables WHERE schemaname = current_schema()'
            ))->pluck('name');
        } else {
            $names = collect(DB::select('SHOW TABLES'))
                ->map(fn ($t) => array_values((array) $t)[0]);
        }

        return $names
            ->filter(fn ($name) => is_string($name) && str_starts_with($name, $prefix))
            ->values();
    }
};
