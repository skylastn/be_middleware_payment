<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes for the query shapes that actually run in production:
     *  - orders: the backoffice list is scoped by payment_repository_id and then
     *    sorted by created_at (access sub-roles), which had no supporting index.
     *  - payment_repositories: only PRIMARY existed, while every payment flow
     *    looks the row up by payment_gateway_id (+ mode) and the admin list
     *    searches by key.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['payment_repository_id', 'created_at'], 'orders_repo_created_at_idx');
        });

        Schema::table('payment_repositories', function (Blueprint $table) {
            $table->index(['payment_gateway_id', 'mode'], 'pr_gateway_mode_idx');
            $table->index('key', 'pr_key_idx');
        });

        // The admin list filters by time-of-day (hour / start_time / end_time),
        // which the query builder expresses as TIME(created_at) / created_at::time
        // between ? and ?. A functional index keeps that predicate sargable.
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE orders ADD INDEX orders_created_time_idx ((TIME(created_at)))');
        } elseif ($driver === 'pgsql') {
            DB::statement('CREATE INDEX IF NOT EXISTS orders_created_time_idx ON orders ((created_at::time))');
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_repo_created_at_idx');
        });

        Schema::table('payment_repositories', function (Blueprint $table) {
            $table->dropIndex('pr_gateway_mode_idx');
            $table->dropIndex('pr_key_idx');
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE orders DROP INDEX orders_created_time_idx');
        } elseif ($driver === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS orders_created_time_idx');
        }
    }
};
