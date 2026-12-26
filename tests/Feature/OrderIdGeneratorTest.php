<?php

namespace Tests\Feature;

use App\Http\Helper\OrderIdGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class OrderIdGeneratorTest extends TestCase
{
    /** @var array<string, int|string> */
    private array $redis = [];

    private function fakeRedis(): void
    {
        $this->redis = [];

        Redis::shouldReceive('get')->andReturnUsing(
            fn (string $key) => array_key_exists($key, $this->redis) ? (string) $this->redis[$key] : null
        );
        Redis::shouldReceive('set')->andReturnUsing(function (string $key, mixed $value) {
            $this->redis[$key] = (int) $value;

            return true;
        });
        Redis::shouldReceive('incr')->andReturnUsing(function (string $key) {
            $next = ((int) ($this->redis[$key] ?? 0)) + 1;
            $this->redis[$key] = $next;

            return $next;
        });
        Redis::shouldReceive('expire')->andReturn(true);
    }

    private function seedOrder(string $id, string $reference): void
    {
        DB::table('orders')->insert([
            'id' => $id,
            'type' => 'TST',
            'reference' => $reference,
            'mode' => 'sandbox',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_cold_redis_on_empty_table_starts_at_00001(): void
    {
        $this->fakeRedis();
        $date = date('Ymd');

        $id = OrderIdGenerator::generate();

        $this->assertSame("{$date}-00001", $id);
    }

    public function test_cold_redis_catches_up_to_highest_numeric_order_id(): void
    {
        $this->fakeRedis();
        $date = date('Ymd');

        $this->seedOrder("{$date}-00001", 'TST-REF-1');
        $this->seedOrder("{$date}-00002", 'TST-REF-2');
        $this->seedOrder("{$date}-00001-D2", 'TST-REF-D2');

        $id = OrderIdGenerator::generate();

        $this->assertSame("{$date}-00003", $id);
    }

    public function test_warm_redis_takes_fast_path_with_zero_db_queries(): void
    {
        $date = date('Ymd');

        Redis::shouldReceive('incr')->once()->with("order:counter:{$date}")->andReturn(10);
        Redis::shouldReceive('expire')->never();
        Redis::shouldReceive('get')->never();
        Redis::shouldReceive('set')->never();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $id = OrderIdGenerator::generate();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame("{$date}-00010", $id);
        $this->assertCount(0, $queries);
    }
}
