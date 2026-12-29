<?php

namespace App\Services;

use App\Models\Shop;
use Carbon\Carbon;

/** The shops shown in the mobile app. */
class AppShops
{
    /** Shops the app is allowed to open. */
    public static function visible()
    {
        $today = Carbon::today()->format('Y-m-d');

        if (request()->header('env-type') == 'test') {
            $query = Shop::where('is_live', 0);
        } else {
            $query = Shop::where('active', 1)
                ->where('is_live', 1)
                ->where(function ($q) use ($today) {
                    // Non-subscription shops OR subscription shops whose end_date is today or in future
                    $q->where(function ($subQ) {
                        $subQ->where('subscription', 0)->orWhereNull('subscription');
                    })->orWhere(function ($subQ) use ($today) {
                        $subQ->where('subscription', 1)
                             ->where(function ($dateQ) use ($today) {
                                 $dateQ->whereNull('end_date')
                                       ->orWhereDate('end_date', '>=', $today);
                             });
                    });
                });
        }

        // Only show shops that have an application API link
        return $query->whereNotNull('link_api')->where('link_api', '!=', '');
    }

    public static function versionedLink($link)
    {
        $v = request('v') >= 5 ? request('v') : 5;

        return str_replace('/api/v4', '/api/v' . $v, $link);
    }
}
