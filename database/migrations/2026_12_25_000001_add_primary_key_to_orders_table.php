<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add PRIMARY KEY (id) on `orders` to prevent duplicate order IDs,
     * eliminate full table scans on `WHERE id = ?`, and avoid broad row/table
     * locks during `SELECT ... FOR UPDATE`.
     *
     * Note: On MySQL/PostgreSQL, `ADD PRIMARY KEY` can rewrite or lock the
     * table. Run during a maintenance window or use an online schema change
     * tool (gh-ost / pt-online-schema-change on MySQL) for very large tables.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();
        $table = DB::getTablePrefix().'orders';

        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            if ($this->primaryKeyConstraint($driver, $table) !== null) {
                return;
            }

            $nullCount = (int) DB::table('orders')->whereNull('id')->count();
            if ($nullCount > 0) {
                throw new RuntimeException(
                    "Cannot add PRIMARY KEY to orders.id: found {$nullCount} row(s) with NULL id."
                );
            }

            $duplicates = DB::table('orders')
                ->select('id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('id')
                ->havingRaw('COUNT(*) > 1')
                ->limit(5)
                ->pluck('id')
                ->all();

            if ($duplicates !== []) {
                $sample = implode(', ', array_map('strval', $duplicates));
                throw new RuntimeException(
                    "Cannot add PRIMARY KEY to orders.id: found duplicate id(s), sample: {$sample}. Deduplicate before migrating."
                );
            }

            $quotedTable = $this->quoteIdentifier($driver, $table);
            $quotedId = $this->quoteIdentifier($driver, 'id');
            DB::statement("ALTER TABLE {$quotedTable} ADD PRIMARY KEY ({$quotedId})");

            return;
        }

        // SQLite cannot add a PRIMARY KEY via ALTER TABLE; enforce uniqueness
        // with a UNIQUE index so test suites catch duplicate order IDs too.
        if (! Schema::hasIndex('orders', 'orders_id_unique')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->unique('id', 'orders_id_unique');
            });
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        $table = DB::getTablePrefix().'orders';

        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            $constraint = $this->primaryKeyConstraint($driver, $table);
            if ($constraint === null) {
                return;
            }

            $quotedTable = $this->quoteIdentifier($driver, $table);
            if ($driver === 'pgsql') {
                $quotedConstraint = $this->quoteIdentifier($driver, $constraint);
                DB::statement("ALTER TABLE {$quotedTable} DROP CONSTRAINT {$quotedConstraint}");
            } else {
                DB::statement("ALTER TABLE {$quotedTable} DROP PRIMARY KEY");
            }

            return;
        }

        if (Schema::hasIndex('orders', 'orders_id_unique')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropUnique('orders_id_unique');
            });
        }
    }

    private function primaryKeyConstraint(string $driver, string $table): ?string
    {
        $schemaExpr = $driver === 'pgsql' ? 'current_schema()' : 'DATABASE()';
        $result = DB::selectOne(
            "SELECT constraint_name AS name
             FROM information_schema.table_constraints
             WHERE table_schema = {$schemaExpr}
               AND table_name = ?
               AND constraint_type = ?",
            [$table, 'PRIMARY KEY']
        );

        if ($result === null) {
            return null;
        }

        return (string) ($result->name ?? $result->NAME ?? 'PRIMARY');
    }

    private function quoteIdentifier(string $driver, string $identifier): string
    {
        if ($driver === 'pgsql') {
            return '"'.str_replace('"', '""', $identifier).'"';
        }

        return '`'.str_replace('`', '``', $identifier).'`';
    }
};
