<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Cache keys for sales figures that are expensive to compute. Each business has
 * a version number; any sale or supply change in the business bumps it, so
 * every cached figure for that business is ignored from then on.
 */
class SalesCache
{
    public static function key($businessId, string $name, array $parts = []): string
    {
        $version = (int) Cache::get(self::versionKey($businessId), 0);

        return 'sales:'.$businessId.':v'.$version.':'.$name.':'.md5(json_encode($parts));
    }

    public static function flush($businessId): void
    {
        if ($businessId === null || $businessId === '') {
            return;
        }
        $key = self::versionKey($businessId);
        Cache::forever($key, (int) Cache::get($key, 0) + 1);
    }

    private static function versionKey($businessId): string
    {
        return 'sales:'.$businessId.':version';
    }
}
