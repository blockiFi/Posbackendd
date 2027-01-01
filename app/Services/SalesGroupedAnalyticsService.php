<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\Supply;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SalesGroupedAnalyticsService
{
    /**
     * @return array{success: true, data: array<int, mixed>}|array{success: false, code: int, errors: list<string>}
     */
    public function buildGroupedSales(Request $request): array
    {
        $useAll = filter_var($request->input('all'), FILTER_VALIDATE_BOOLEAN);

        if ($useAll) {
            $sales = Sale::where('business_id', '=', (string) $request->business_id)->with('Supply')->get();
            $supplies = Supply::where('business_id', '=', (string) $request->business_id)->with('LatestSale')->get();
        } else {
            $sales = Sale::where('location_id', '=', (string) $request->location_id)->with('Supply')->get();
            $supplies = Supply::where('location_id', '=', (string) $request->location_id)->with('LatestSale')->get();
        }

        // Each supply is grouped by the date of its last sale. That sale is loaded
        // with the supplies above (one query) instead of being queried per supply.
        $lastSaleDate = function ($supply) {
            return $supply->LatestSale?->sales_date;
        };

        $groupParameter = $request->input('groupParameter');

        if ($groupParameter === 'monthly') {
            $grouped = $sales->groupBy(function ($sale) {
                return Carbon::parse($sale->sales_date)->format('Y-m');
            });
            $groupedSupplies = $supplies->groupBy(function ($supply) use ($lastSaleDate) {
                $date = $lastSaleDate($supply) ?? $supply->updated_at;

                return Carbon::parse($date)->format('Y-m');
            });
        } elseif ($groupParameter === 'quarterly') {
            $grouped = $sales->groupBy(function ($sale) {
                $date = Carbon::parse($sale->sales_date);

                return 'Q'.$date->quarter.' '.$date->format('Y');
            });
            $groupedSupplies = $supplies->groupBy(function ($supply) use ($lastSaleDate) {
                $date = $lastSaleDate($supply) ?? $supply->updated_at;
                $date = Carbon::parse($date);

                return 'Q'.$date->quarter.' '.$date->format('Y');
            });
        } elseif ($groupParameter === 'yearly') {
            $grouped = $sales->groupBy(function ($sale) {
                return Carbon::parse($sale->sales_date)->format('Y');
            });
            $groupedSupplies = $supplies->groupBy(function ($supply) use ($lastSaleDate) {
                $date = $lastSaleDate($supply) ?? $supply->updated_at;

                return Carbon::parse($date)->format('Y');
            });
        } else {
            $grouped = $sales->groupBy(function ($sale) {
                return Carbon::parse($sale->sales_date)->startOfWeek()->format('Y-m-d');
            });
            $weeksInGrouping = collect($grouped)->keys();
            $groupedSupplies = $supplies->filter(function ($supply) use ($weeksInGrouping, $lastSaleDate) {
                $date = $lastSaleDate($supply);
                if (! $date) {
                    return false;
                }
                $saleWeek = Carbon::parse($date)->startOfWeek()->format('Y-m-d');

                return $weeksInGrouping->contains($saleWeek);
            })->groupBy(function ($supply) use ($lastSaleDate) {
                return Carbon::parse($lastSaleDate($supply))->startOfWeek()->format('Y-m-d');
            });
        }

        $salesData = [];

        foreach ($grouped as $group => $salesIngroup) {
            $data = [];
            $data['group'] = $group;
            $totalSalesAmount = 0;
            $totalSalesKg = 0;
            $totalProfit = 0;
            $totalExcessKg = 0;
            $ExcessKgProfit = 0;
            $supplyRows = [];

            foreach ($salesIngroup as $sale) {
                $supply = $sale->Supply;
                if (! isset($supply)) {
                    return [
                        'success' => false,
                        'code' => 422,
                        'errors' => ['A sale in this period is missing supply linkage.'],
                    ];
                }
                $totalSalesAmount += $sale->amount;
                $totalSalesKg += $sale->kg_quantity;
                $unitCost = $supply->unitCost();
                $profit = ($sale->amount) - ($unitCost * $sale->kg_quantity);
                $totalProfit += $profit;
            }

            if (isset($groupedSupplies[$group])) {
                foreach ($groupedSupplies[$group] as $supply) {
                    $row = $supply->toArray();
                    unset($row['latest_sale']);
                    $row['last_sale'] = $supply->LatestSale?->toArray();
                    $supplyRows[] = $row;
                    $totalExcessKg += $supply->excess_kg;
                    $ExcessKgProfit += $supply->unitCost() * (float) $supply->excess_kg;
                }
            }

            $data['totalSalesAmount'] = $totalSalesAmount;
            $data['totalSalesKg'] = $totalSalesKg;
            $data['profit'] = $totalProfit;
            $data['totalProfit'] = $totalProfit + $ExcessKgProfit;
            $data['totalExcessKg'] = $totalExcessKg;
            $data['ExcessKgProfit'] = $ExcessKgProfit;
            $data['supplies'] = $supplyRows;

            $salesData[] = $data;
        }

        return ['success' => true, 'data' => $salesData];
    }
}
