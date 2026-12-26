<?php

namespace App\Http\Helper;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use RuntimeException;

class OrderIdGenerator
{
    private const KEY_TTL = 172800; // 2 days

    private const MAX_ATTEMPTS = 5;

    public static function generate(): string
    {
        $date = date('Ymd');
        $key = "order:counter:{$date}";

        // Fast path: 1 Redis INCR with 0 DB queries when the counter is already
        // warm. Only query the DB on cold start ($sequence === 1), using a
        // prefix-bounded range so large tables never suffer a full REGEXP scan.
        $sequence = (int) Redis::incr($key);
        if ($sequence > 1) {
            return self::formatId($date, $sequence);
        }

        Redis::expire($key, self::KEY_TTL);
        $highest = self::highestSequenceForDate($date);
        $candidate = self::formatId($date, $sequence);

        if ($sequence > $highest) {
            return $candidate;
        }

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $current = (int) (Redis::get($key) ?? 0);
            if ($current < $highest) {
                Redis::set($key, (string) $highest);
            }

            $sequence = (int) Redis::incr($key);
            Redis::expire($key, self::KEY_TTL);
            $candidate = self::formatId($date, $sequence);

            if (! DB::table('orders')->where('id', $candidate)->exists()) {
                return $candidate;
            }

            $highest = max($highest, self::highestSequenceForDate($date));
        }

        throw new RuntimeException('Could not generate a unique order id.');
    }

    private static function formatId(string $date, int $sequence): string
    {
        return $date.'-'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
    }

    private static function highestSequenceForDate(string $date): int
    {
        $driver = DB::getDriverName();
        $prefix = "{$date}-%";
        $pattern = "^{$date}-[0-9]+$";

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $row = DB::selectOne(
                'SELECT COALESCE(MAX(CAST(SUBSTRING(id, 10) AS UNSIGNED)), 0) AS highest FROM orders WHERE id LIKE ? AND id REGEXP ?',
                [$prefix, $pattern]
            );

            return (int) ($row->highest ?? 0);
        }

        if ($driver === 'pgsql') {
            $row = DB::selectOne(
                "SELECT COALESCE(MAX(CAST(NULLIF(SUBSTRING(id FROM 10), '') AS BIGINT)), 0) AS highest FROM orders WHERE id LIKE ? AND id ~ ?",
                [$prefix, $pattern]
            );

            return (int) ($row->highest ?? 0);
        }

        // SQLite / fallback: match only numeric IDs in PHP (ignores suffixes like -D2).
        $regex = '/^'.preg_quote($date, '/').'-([0-9]+)$/';
        $highest = 0;
        $ids = DB::table('orders')
            ->where('id', 'like', "{$date}-%")
            ->pluck('id');

        foreach ($ids as $id) {
            if (is_string($id) && preg_match($regex, $id, $matches) === 1) {
                $num = (int) $matches[1];
                if ($num > $highest) {
                    $highest = $num;
                }
            }
        }

        return $highest;
    }
}
