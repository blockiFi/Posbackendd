<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Dispenser;
use App\Models\Location;
use App\Models\Price;
use App\Models\Sale;
use App\Models\Supply;
use App\Models\User;
use App\Services\SalesGroupedAnalyticsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Legacy\LegacySalesGroupedAnalyticsService;
use Tests\TestCase;

/**
 * The faster queries must return the same figures as the code they replaced.
 */
class LoadSpeedEquivalenceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Business $business;
    /** @var array<int, Location> */
    private array $locations = [];
    /** @var array<int, Dispenser> */
    private array $dispensers = [];

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__.'/Legacy/LegacySalesGroupedAnalyticsService.php';

        $this->owner = User::factory()->create();
        $this->business = new Business;
        $this->business->name = 'Biz';
        $this->business->address = 'Addr';
        $this->business->owner_id = (string) $this->owner->id;
        $this->business->is_active = true;
        $this->business->save();
        $membership = new \App\Models\Business_User;
        $membership->business_id = (string) $this->business->id;
        $membership->user_id = (string) $this->owner->id;
        $membership->save();

        foreach (['A', 'B'] as $i => $name) {
            $loc = new Location;
            $loc->name = $name;
            $loc->address = 'x';
            $loc->business_id = (string) $this->business->id;
            $loc->manager_id = (string) $this->owner->id;
            $loc->save();
            $this->locations[$i] = $loc;

            $d = new Dispenser;
            $d->business_id = (string) $this->business->id;
            $d->location_id = (string) $loc->id;
            $d->name = 'D'.$name;
            $d->capacity = '1000';
            $d->empty_sale = 'false';
            $d->save();
            $this->dispensers[$i] = $d;
        }

        $price = new Price;
        $price->business_id = (string) $this->business->id;
        $price->location_id = (string) $this->locations[0]->id;
        $price->price = '50';
        $price->active = 'true';
        $price->set_by = (string) $this->owner->id;
        $price->save();

        $normal = $this->supply(0, ['quantity' => '100', 'amount' => '3000', 'sold' => 1, 'excess_kg' => 4]);
        $unlimited = $this->supply(0, ['unlimited' => true, 'unit_cost' => '35', 'quantity' => '0', 'amount' => '0']);
        $zeroQty = $this->supply(1, ['quantity' => '0', 'amount' => '500']);
        $other = $this->supply(1, ['quantity' => '200', 'amount' => '7000', 'sold' => 1, 'excess_kg' => 2]);

        $now = Carbon::now();
        $this->sale(0, $normal, '10', '520', $now->copy()->startOfMonth()->addDay(), $price);
        $this->sale(0, $normal, '5.5', '280.5', $now->copy()->subMonths(2), $price);
        $this->sale(0, $unlimited, '7', '350', $now->copy()->subMonths(4), $price);
        $this->sale(0, $unlimited, '3', '150', $now->copy()->startOfMonth()->addDays(2), $price);
        $this->sale(1, $zeroQty, '2', '100', $now->copy()->subWeeks(3), $price);
        $this->sale(1, $other, '12', '600', $now->copy()->subWeeks(3)->addDay(), $price);
        $this->sale(1, null, '1', '45', $now->copy()->subYear(), $price);

        Sanctum::actingAs($this->owner);
    }

    private function supply(int $loc, array $attrs): Supply
    {
        $s = new Supply;
        $s->forceFill(array_merge([
            'business_id' => (string) $this->business->id,
            'location_id' => (string) $this->locations[$loc]->id,
            'dispenser_id' => (string) $this->dispensers[$loc]->id,
            'supplier_id' => '1',
            'recieved_by' => (string) $this->owner->id,
            'purchased_at' => '2024-01-01',
            'delivered_at' => '2024-01-02',
            'available_quantity' => 0,
            'prev_quantity' => 0,
            'supplied' => true,
            'sold' => 0,
            'excess_kg' => 0,
            'profit' => 0,
        ], $attrs))->save();

        return $s;
    }

    private function sale(int $loc, ?Supply $supply, string $kg, string $amount, Carbon $date, Price $price): Sale
    {
        $s = new Sale;
        $s->forceFill([
            'business_id' => (string) $this->business->id,
            'location_id' => (string) $this->locations[$loc]->id,
            'dispenser_id' => (string) $this->dispensers[$loc]->id,
            'supply_id' => $supply?->id,
            'opening_sales' => '0',
            'closing_sales' => $amount,
            'opening_kg' => '0',
            'closing_kg' => $kg,
            'price_id' => (string) $price->id,
            'kg_quantity' => $kg,
            'amount' => $amount,
            'status' => 'pending',
            'sales_date' => $date,
            'uploaded_by' => (string) $this->owner->id,
        ])->save();

        return $s;
    }

    /** The figures the old per-sale loop produced. */
    private function legacyProfit($sales): array
    {
        $totalSales = 0; $totalKg = 0; $profit = 0;
        foreach ($sales as $sale) {
            $supply = Supply::find($sale->supply_id);
            $unit = $supply ? $supply->unitCost() : 1.0;
            $totalSales += $sale->amount;
            $totalKg += $sale->kg_quantity;
            $profit += $sale->amount - $unit * $sale->kg_quantity;
        }

        return ['totalSales' => $totalSales, 'Number of Days' => count($sales), 'totalKg' => $totalKg, 'profit' => $profit];
    }

    public function test_dashboard_breakdown_matches_previous_figures(): void
    {
        $res = $this->postJson('/api/get_business/get_sales_data', ['business_id' => $this->business->id])
            ->assertOk()->json('data');

        $this->assertCount(2, $res);
        foreach ($res as $row) {
            $all = Sale::where('location_id', (string) $row['id'])->get();
            $month = Sale::where('location_id', (string) $row['id'])
                ->whereBetween('sales_date', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()])->get();
            $expectedAll = $this->legacyProfit($all);
            $expectedMonth = $this->legacyProfit($month);

            foreach ($expectedAll as $k => $v) {
                $this->assertEqualsWithDelta($v, $row['totalSalesData'][$k], 0.0001, "all-time $k");
            }
            foreach ($expectedMonth as $k => $v) {
                $this->assertEqualsWithDelta($v, $row['currentMonthSalesData'][$k], 0.0001, "month $k");
            }
            $this->assertEqualsWithDelta($expectedAll['totalSales'], $row['totalSales'], 0.0001);
            $this->assertEqualsWithDelta($expectedAll['profit'], $row['totalProfit'], 0.0001);

            $excessKg = 0; $excessProfit = 0;
            foreach (Supply::where('location_id', (string) $row['id'])->where('sold', '1')->get() as $s) {
                $excessKg += $s->excess_kg;
                $excessProfit += $s->excess_kg * $s->unitCost();
            }
            $this->assertEqualsWithDelta($excessKg, $row['totalExcessKg'], 0.0001);
            $this->assertEqualsWithDelta($excessProfit, $row['totalExcessProfit'], 0.0001);
        }
    }

    public function test_dashboard_breakdown_refreshes_after_a_new_sale(): void
    {
        $first = $this->postJson('/api/get_business/get_sales_data', ['business_id' => $this->business->id])->json('data.0.totalSales');
        $price = Price::first();
        $this->sale(0, Supply::first(), '1', '1000', Carbon::now(), $price);
        $second = $this->postJson('/api/get_business/get_sales_data', ['business_id' => $this->business->id])->json('data.0.totalSales');

        $this->assertEqualsWithDelta($first + 1000, $second, 0.0001);
    }

    public function test_grouped_analytics_matches_previous_output(): void
    {
        $successes = 0;
        foreach ([false, true] as $clean) {
        if ($clean) {
            Sale::whereNull('supply_id')->delete();
        }
        foreach (['weekly', 'monthly', 'quarterly', 'yearly'] as $group) {
            foreach ([[0, false], [1, false], [0, true]] as [$loc, $all]) {
                $params = [
                    'business_id' => $this->business->id,
                    'location_id' => $this->locations[$loc]->id,
                    'groupParameter' => $group,
                    'all' => $all,
                ];
                // The sale with no supply makes both versions answer 422 for location B.
                $legacy = (new LegacySalesGroupedAnalyticsService)->buildGroupedSales(Request::create('/', 'POST', $params));
                $fresh = app(SalesGroupedAnalyticsService::class)->buildGroupedSales(Request::create('/', 'POST', $params));
                $this->assertEquals(
                    json_decode(json_encode($legacy), true),
                    json_decode(json_encode($fresh), true),
                    "$group loc=$loc all=".($all ? 1 : 0)
                );
                $successes += $legacy['success'] ? 1 : 0;
            }
        }
        }
        $this->assertGreaterThanOrEqual(12, $successes);
    }

    public function test_grouped_analytics_avoids_per_supply_queries(): void
    {
        Sale::whereNull('supply_id')->delete();
        DB::enableQueryLog();
        app(SalesGroupedAnalyticsService::class)->buildGroupedSales(Request::create('/', 'POST', [
            'business_id' => $this->business->id,
            'location_id' => $this->locations[0]->id,
            'groupParameter' => 'weekly',
            'all' => true,
        ]));
        $this->assertLessThanOrEqual(4, count(DB::getQueryLog()));
    }

    public function test_dispensers_carry_only_their_latest_sale_after_reset(): void
    {
        $res = $this->getJson('/api/get_business/all_dispenser')->assertOk()->json('data');
        $byId = collect($res)->keyBy('id');

        $d0 = $byId[$this->dispensers[0]->id];
        $this->assertCount(1, $d0['sales']);
        $expected = Sale::where('dispenser_id', (string) $this->dispensers[0]->id)
            ->orderBy('sales_date', 'desc')->orderBy('id', 'desc')->first();
        $this->assertSame($expected->id, $d0['sales'][0]['id']);
        $this->assertArrayHasKey('price', $d0['sales'][0]);

        // After a meter reset with no newer sale, no sale is sent.
        $this->dispensers[1]->meter_reset_at = Carbon::now()->addMinute();
        $this->dispensers[1]->save();
        $res = $this->getJson('/api/get_business/all_dispenser')->assertOk()->json('data');
        $this->assertCount(0, collect($res)->firstWhere('id', $this->dispensers[1]->id)['sales']);
    }

    public function test_price_list_keeps_active_price_per_location(): void
    {
        $res = $this->postJson('/api/get_business/locations/price', ['business_id' => $this->business->id])
            ->assertOk()->json('data.locations');
        $byId = collect($res)->keyBy('id');
        $this->assertEquals('50', $byId[$this->locations[0]->id]['active_price']);
        $this->assertEquals(0, $byId[$this->locations[1]->id]['active_price']);
    }
}
