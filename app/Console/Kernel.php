<?php

namespace App\Console;

use App\Support\MetalpriceApiPlan;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('app:fetch-exchange-rates')->daily()->withoutOverlapping();

        $stockPrices = $schedule->command('app:fetch-stock-prices')->withoutOverlapping();

        // schedule() runs on every scheduler tick, so METALPRICE_FREE_PLAN_FROM takes effect by itself.
        MetalpriceApiPlan::interval() === 'hourly'
            ? $stockPrices->hourly()
            : $stockPrices->daily();
    }

    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
