<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * What the MetalpriceAPI plan allows. The free plan (100 requests per month) starts on the date in
 * METALPRICE_FREE_PLAN_FROM: from then on one request per day is made, whatever METALPRICE_FETCH_INTERVAL says.
 */
final class MetalpriceApiPlan
{
    /**
     * Whether the free plan applies at the given moment (default: now). A date that is set but not valid
     * counts as "already started": too few requests are better than too many.
     */
    public static function freePlanStarted(?CarbonInterface $at = null): bool
    {
        $from = config('services.metalpriceapi.free_plan_from');

        if (! is_string($from) || trim($from) === '') {
            return false;
        }

        if (! Carbon::canBeCreatedFromFormat(trim($from), 'Y-m-d')) {
            return true;
        }

        return ($at ?? now())->gte(Carbon::createFromFormat('Y-m-d', trim($from), config('app.timezone'))->startOfDay());
    }

    /**
     * How often prices are fetched and recorded: "hourly" or "daily".
     */
    public static function interval(?CarbonInterface $at = null): string
    {
        if (self::freePlanStarted($at)) {
            return 'daily';
        }

        return config('services.metalpriceapi.interval') === 'hourly' ? 'hourly' : 'daily';
    }
}
