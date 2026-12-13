<?php

namespace App\Http\Helper;

use Illuminate\Http\Request;

class PaginationHelper
{
    public const DEFAULT_PER_PAGE = 10;

    /** Upper bound so a crafted ?per_page=1000000 cannot exhaust worker memory. */
    public const MAX_PER_PAGE = 100;

    public static function perPage(Request $request, int $default = self::DEFAULT_PER_PAGE, ?int $max = null): int
    {
        $requested = $request->query('per_page', $request->query('perPage', $default));

        return max(1, min((int) $requested, $max ?? self::MAX_PER_PAGE));
    }
}
