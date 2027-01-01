<?php

namespace Tests\Feature;

use App\Models\StockPrice;
use App\Support\MetalpriceApiPlan;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetalpriceFreePlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.metalpriceapi.key', 'test-key');
        config()->set('services.metalpriceapi.base_url', 'https://api.metalpriceapi.com/v1/latest');
        config()->set('services.metalpriceapi.interval', 'hourly');
        config()->set('services.metalpriceapi.free_plan_from', '2027-09-01');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function fakeApi(int $status = 200): void
    {
        Http::fake(fn () => $status === 200
            ? Http::response(['success' => true, 'rates' => ['XAU' => 4400.0, 'XAG' => 30.0, 'XPT' => 900.0, 'XPD' => 1000.0]])
            : Http::response(['success' => false], $status));
    }

    private function scheduledExpression(string $now): string
    {
        Carbon::setTestNow($now);

        $schedule = new Schedule;
        $kernel = app(Kernel::class);

        (fn () => $this->schedule($schedule))->call($kernel);

        foreach ($schedule->events() as $event) {
            if (str_contains((string) $event->command, 'app:fetch-stock-prices')) {
                return $event->expression;
            }
        }

        $this->fail('app:fetch-stock-prices is not scheduled.');
    }

    public function test_the_plan_switches_to_daily_on_the_configured_date(): void
    {
        $this->assertSame('hourly', MetalpriceApiPlan::interval(Carbon::parse('2027-08-31 23:59:59')));
        $this->assertSame('daily', MetalpriceApiPlan::interval(Carbon::parse('2027-09-01 00:00:00')));
        $this->assertSame('daily', MetalpriceApiPlan::interval(Carbon::parse('2028-01-01 12:00:00')));
    }

    public function test_without_a_date_the_configured_interval_applies(): void
    {
        config()->set('services.metalpriceapi.free_plan_from', null);

        $this->assertSame('hourly', MetalpriceApiPlan::interval(Carbon::parse('2030-01-01')));

        config()->set('services.metalpriceapi.interval', 'daily');

        $this->assertSame('daily', MetalpriceApiPlan::interval(Carbon::parse('2030-01-01')));
    }

    public function test_a_date_that_is_not_valid_counts_as_started(): void
    {
        foreach (['soon', '2027-13-45', '01.09.2027'] as $value) {
            config()->set('services.metalpriceapi.free_plan_from', $value);

            $this->assertSame('daily', MetalpriceApiPlan::interval(Carbon::parse('2026-01-01')), $value);
        }
    }

    public function test_the_scheduler_follows_the_date_without_a_change(): void
    {
        $this->assertSame('0 * * * *', $this->scheduledExpression('2027-08-31 12:00:00'));
        $this->assertSame('0 0 * * *', $this->scheduledExpression('2027-09-01 00:00:00'));
    }

    public function test_before_the_start_every_run_fetches(): void
    {
        $this->fakeApi();

        Carbon::setTestNow('2027-08-31 08:00:00');
        $this->artisan('app:fetch-stock-prices')->assertSuccessful();
        Carbon::setTestNow('2027-08-31 15:00:00');
        $this->artisan('app:fetch-stock-prices')->assertSuccessful();

        Http::assertSentCount(2);
    }

    public function test_after_the_start_only_one_request_per_day_is_made(): void
    {
        $this->fakeApi();

        Carbon::setTestNow('2027-09-01 08:00:00');
        $this->artisan('app:fetch-stock-prices')->assertSuccessful();
        Carbon::setTestNow('2027-09-01 15:00:00');
        $this->artisan('app:fetch-stock-prices')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertSame(4, StockPrice::count());

        $this->artisan('app:fetch-stock-prices', ['--force' => true])->assertSuccessful();
        Http::assertSentCount(2);

        Carbon::setTestNow('2027-09-02 08:00:00');
        $this->artisan('app:fetch-stock-prices')->assertSuccessful();
        Http::assertSentCount(3);
    }

    private function runFailingFetch(): void
    {
        // A failing API answer ends in a RequestException once the retries are used up.
        try {
            $this->artisan('app:fetch-stock-prices')->run();
            $this->fail('The failing request should have thrown.');
        } catch (RequestException) {
            // expected
        }
    }

    public function test_a_failed_request_is_retried_before_the_start_but_not_after(): void
    {
        $this->fakeApi(500);

        Carbon::setTestNow('2027-08-31 08:00:00');
        $this->runFailingFetch();
        Http::assertSentCount(2);

        Http::fake(fn () => Http::response(['success' => false], 500));

        // No retries in the free plan: one request, and the command reports the failure itself.
        Carbon::setTestNow('2027-09-01 08:00:00');
        $this->artisan('app:fetch-stock-prices')->assertFailed();
        Http::assertSentCount(1);
    }
}
