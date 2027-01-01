<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Auth;
use Validator;
use App\Models\Business;
use App\Models\Location;
use App\Models\Sale;
use App\Models\Price;
use Carbon\Carbon;
use App\Models\Sale_Reciept;
use App\Models\Supply;
use App\Models\Dispenser;
use App\Models\Tank;
use App\Support\TankInventoryResolver;
use App\Exceptions\AddSaleValidationFailure;
use App\Http\Requests\AddSalesRequest;
use App\Http\Requests\GetSalesGroupedByWeeksRequest;
use App\Services\AddSaleService;
use App\Services\SalePhotoService;
use App\Models\SalePhoto;
use App\Services\SalesGroupedAnalyticsService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class SalesController extends Controller
{
    public function getSalesGroupedByWeeks(GetSalesGroupedByWeeksRequest $request)
    {
        $result = app(SalesGroupedAnalyticsService::class)->buildGroupedSales($request);
        if (! $result['success']) {
            return response()->json([
                'code' => $result['code'],
                'errors' => $result['errors'],
            ], $result['code']);
        }

        return response()->json([
            'data' => $result['data'],
            'code' => 200,
        ], 200);
    }

    public function getSalesProfit($supply_id)
    {
        if ($denied = $this->denyUnlessCanAccessSupplyForUser($supply_id)) {
            return $denied;
        }
        $sales = Sale::where('supply_id', '=', $supply_id)->get();
        $data = $this->getProfit($sales);
        $data['sales'] = $sales;

        return $data;
    }
    public function getMonthSales(Request $request)
    {
    $validator = Validator::make($request->all(), [
        "business_id" => "required|exists:businesses,id",
        "location_id" => "required|exists:locations,id",
        "month" => "required",
        "year" => "required"
  ]);

  if ($validator->fails()) {

       
        $response['code'] = 400;
        $response['errors'] = $validator->messages()->all();
        return response()->json($response ,400);
  }
    if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
        return $denied;
    }
        $from = Carbon::create((int) $request->year, (int) $request->month, 1)->startOfDay();
        $to = $from->copy()->endOfMonth();
        $sales = Sale::where([['business_id' , '=' , $request->business_id] , ['location_id' , '=' , $request->location_id] ])->whereBetween('sales_date', [$from->toDateString(), $to->toDateString()])->get();
    $result = $this->getProfit($sales);           
                foreach($sales as $key => $sale){
                    $sales[$key]['average_price'] = $sale->kg_quantity
                        ? $sale->amount / $sale->kg_quantity
                        : null;

                }

        $supply = Supply::where([['business_id' , '=' , $request->business_id] , ['location_id' , '=' , $request->location_id] , ['sold' ,'=' , '1']])->whereBetween('updated_at', [$from, $to])->get();
        $profitfromExcess  = 0 ;
        $excessKg =0;
        foreach($supply as $key => $sup){
            $excessKg += $sup->excess_kg ;
            $supQty = (float) $sup->quantity;
            $profit = $supQty > 0 ? $sup->excess_kg * $sup->amount / $supQty : 0;
            $profitfromExcess = $profitfromExcess + $profit;
        }
        
        $data['amount'] = $result['totalSales'] ;
        $data['kg'] = + $result['totalKg'] ;
        $data['profit'] = $result['profit'] ;
        $data['profitfromExcess'] = $profitfromExcess;
        $data['excessKg'] = $excessKg;
        $data['totalProfit'] = $result['profit'] + $profitfromExcess;
        $data['sales'] = $sales ;
        $data['suppplies'] = $supply;
        return  $data;
    }

    public function getDailySales(Request $request){
    $validator = Validator::make($request->all(), [
        "business_id" => "required|exists:businesses,id",
        "location_id" => "required|exists:locations,id",
        "dispenser_id" => "required|exists:dispensers,id",
        "date" => "required|date"
  ]);

  if ($validator->fails()) {

       
        $response['code'] = 400;
        $response['errors'] = $validator->messages()->all();
        return response()->json($response ,400);
  }
    if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
        return $denied;
    }
    $from = date($request->date);
    $to = date($request->date);
    $sales = Sale::where([['business_id' , '=' , $request->business_id] , ['location_id' , '=' , $request->location_id] , ['dispenser_id' , '=' , $request->dispenser_id]])->whereBetween('sales_date', [$from, $to])->get();
    $result = $this->getProfit($sales);           
                foreach($sales as $key => $sale){
                    $sales[$key]['average_price'] =$sale->amount / $sale->kg_quantity;

                }
        $data['amount'] = $result['totalSales'] ;
        $data['kg'] = $result['totalKg'] ;
        $data['profit'] = $result['profit'] ;
        $data['sales'] = $sales ;
        return  $data;
}

public function getSalesBetween(Request $request){
    $validator = Validator::make($request->all(), [
        "date1" => "required",
        "date2" => "required",
        "location_id" => "required"
  ]);

  if ($validator->fails()) {

       
        $response['code'] = 400;
        $response['errors'] = $validator->messages()->all();
        return response()->json($response ,400);
  }

    $location = Location::find($request->location_id);
    if (! $location) {
        return response()->json(['code' => 404, 'errors' => ['Location not found.']], 404);
    }
    if (! $this->businessAuth()->userCanAccessLocation(Auth::user(), $location->business_id, $location->id)) {
        return response()->json(['code' => 403, 'errors' => ['You do not have access to this location.']], 403);
    }

   $from = date($request->date1);
  $to = date($request->date2);
    $sales = Sale::where('location_id' ,'=' , $request->location_id)->whereBetween('sales_date', [$from, $to])->get();
     $result = $this->getProfit($sales);           
                foreach($sales as $key => $sale){
                    $sales[$key]['average_price'] =$sale->amount / $sale->kg_quantity;

                }
        $data['amount'] = $result['totalSales'] ;
        $data['kg'] = $result['totalKg'] ;
        $data['profit'] = $result['profit'] ;
        $data['sales'] = $sales ;
        return  $data;
}
public function getProfit($sales = []) {
    $totalSales = 0;
    $totalKg = 0;
    $Profit = 0;

    if(count($sales) != 0 ){
        // Load every supply these sales draw from in one query instead of one per sale.
        $supplyIds = collect($sales)->pluck('supply_id')->filter()->unique()->values();
        $suppliesById = $supplyIds->isEmpty()
            ? collect()
            : Supply::whereIn('id', $supplyIds)->get()->keyBy('id');

        foreach($sales as $key => $sale){
        $supply = $sale->supply_id ? $suppliesById->get($sale->supply_id) : null;

        $unitPrice = $supply ? $supply->unitCost() : 1.0;
        $cost = $unitPrice * $sale->kg_quantity;
        $totalSales = $totalSales + $sale->amount;
        $totalKg = $totalKg + $sale->kg_quantity;
        $dailyProfit = $sale->amount - $cost;
        $Profit = $Profit + $dailyProfit;
        $sales[$key]['dailyProfit'] = $dailyProfit;
    }
    }

    $data['totalSales'] = $totalSales;
    $data['Number of Days'] =count($sales);
    $data['totalKg'] = $totalKg;
    $data['profit'] = $Profit;
        
        return $data;

}

    public function getSalesBreakdown(Request $request) {
    $validator = Validator::make($request->all(), [
        'business_id' => 'required|exists:businesses,id',
        'location_id' => [
            'sometimes',
            'nullable',
            Rule::exists('locations', 'id')->where('business_id', $request->input('business_id')),
        ],
    ]);

  if ($validator->fails()) {

       
        $response['code'] = 400;
        $response['errors'] = $validator->messages()->all();
        return response()->json($response ,400);
  }
    if ($denied = $this->denyUnlessCanAccessBusiness($request)) {
        return $denied;
    }
    if ($request->filled('location_id')) {
        if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
            return $denied;
        }
    }
    $locationsQuery = Location::where('business_id', '=', $request->business_id);
    if ($request->filled('location_id')) {
        $locationsQuery->where('id', '=', $request->location_id);
    }
    $restrictedIds = $this->businessAuth()->userAccessibleLocationIds(Auth::user(), $request->business_id);
    if ($restrictedIds !== null) {
        if ($restrictedIds === []) {
            $locations = collect();
        } else {
            $locations = $locationsQuery->whereIn('id', $restrictedIds)->get();
        }
    } else {
        $locations = $locationsQuery->get();
    }
  $response['data'] = $this->buildSalesBreakdown($request->business_id, $locations);
  return response()->json($response ,200);
}

/**
 * Totals for the dashboard: all-time and this month's sales and profit per
 * location, plus excess kg from closed supplies. Sums run in SQL (one query
 * per period for every location) and the result is cached until a sale or
 * supply in the business changes.
 */
private function buildSalesBreakdown($businessId, $locations)
{
    if ($locations->isEmpty()) {
        return $locations;
    }

    $locationIds = $locations->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
    $monthStart = Carbon::now()->startOfMonth();
    $monthEnd = Carbon::now()->endOfMonth();

    $cacheKey = \App\Support\SalesCache::key($businessId, 'breakdown', [$locationIds, $monthStart->format('Y-m')]);
    $totals = \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addMinutes(10), function () use ($businessId, $locationIds, $monthStart, $monthEnd) {
        $allTime = $this->salesTotalsByLocation($businessId, $locationIds);
        $currentMonth = $this->salesTotalsByLocation($businessId, $locationIds, $monthStart, $monthEnd);

        $excess = [];
        $soldSupplies = Supply::where('business_id', '=', (string) $businessId)
            ->whereIn('location_id', $locationIds)
            ->where('sold', '=', '1')
            ->get();
        foreach ($soldSupplies as $sup) {
            $loc = (string) $sup->location_id;
            $excess[$loc] ??= ['kg' => 0, 'profit' => 0];
            $excess[$loc]['kg'] += $sup->excess_kg;
            $excess[$loc]['profit'] += $sup->excess_kg * $sup->unitCost();
        }

        return ['allTime' => $allTime, 'currentMonth' => $currentMonth, 'excess' => $excess];
    });

    $empty = ['totalSales' => 0, 'Number of Days' => 0, 'totalKg' => 0, 'profit' => 0];
    foreach ($locations as $key => $location) {
        $id = (string) $location->id;
        $totalSaleData = $totals['allTime'][$id] ?? $empty;
        $locations[$key]['totalSales'] = $totalSaleData['totalSales'];
        $locations[$key]['totalProfit'] = $totalSaleData['profit'];
        $locations[$key]['totalSalesData'] = $totalSaleData;
        $locations[$key]['currentMonthSalesData'] = $totals['currentMonth'][$id] ?? $empty;
        $locations[$key]['totalExcessKg'] = $totals['excess'][$id]['kg'] ?? 0;
        $locations[$key]['totalExcessProfit'] = $totals['excess'][$id]['profit'] ?? 0;
    }

    return $locations;
}

/**
 * Same figures as getProfit(), summed in the database and grouped by location.
 * Unit cost follows Supply::unitCost(); a sale with no supply costs 1.0 per unit
 * as in getProfit().
 *
 * @return array<string, array{totalSales: float, 'Number of Days': int, totalKg: float, profit: float}>
 */
private function salesTotalsByLocation($businessId, array $locationIds, $from = null, $to = null): array
{
    if ($locationIds === []) {
        return [];
    }

    $unitCost = "CASE"
        ." WHEN su.id IS NULL THEN 1.0"
        ." WHEN su.unlimited = 1 AND su.unit_cost IS NOT NULL AND su.unit_cost <> '' THEN su.unit_cost * 1.0"
        ." WHEN su.quantity * 1.0 > 0 THEN (su.amount * 1.0) / (su.quantity * 1.0)"
        ." ELSE 0 END";

    $query = DB::table('sales as sa')
        ->leftJoin('supplies as su', 'su.id', '=', 'sa.supply_id')
        ->where('sa.business_id', '=', (string) $businessId)
        ->whereIn('sa.location_id', $locationIds)
        ->groupBy('sa.location_id')
        ->selectRaw('sa.location_id as location_id')
        ->selectRaw('COUNT(*) as days')
        ->selectRaw('SUM(sa.amount * 1.0) as total_sales')
        ->selectRaw('SUM(sa.kg_quantity * 1.0) as total_kg')
        ->selectRaw("SUM((sa.amount * 1.0) - (($unitCost) * (sa.kg_quantity * 1.0))) as profit");

    if ($from !== null) {
        $query->whereBetween('sa.sales_date', [$from, $to]);
    }

    $out = [];
    foreach ($query->get() as $row) {
        $out[(string) $row->location_id] = [
            'totalSales' => (float) $row->total_sales,
            'Number of Days' => (int) $row->days,
            'totalKg' => (float) $row->total_kg,
            'profit' => (float) $row->profit,
        ];
    }

    return $out;
}
public function getLocationSales(Request $request , $dispenser = null ){
    $validator = Validator::make($request->all(), [
        "business_id" => "required|exists:businesses,id",
        "location_id" => "required|exists:locations,id",
        
  ]);

  if ($validator->fails()) {

       
        $response['code'] = 400;
        $response['errors'] = $validator->messages()->all();
        return response()->json($response ,400);
  }
    if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
        return $denied;
    }
if($dispenser){
    if ($request->has('count')) {
        $count = intval($request->input('count'));
        $sales = Sale::where([
                ['business_id', '=', $request->business_id],
                ['location_id', '=', $request->location_id],
                ['dispenser_id', '=', $dispenser]
            ])
            ->with(['Price', 'Dispenser'])
            ->orderBy('sales_date', 'desc')
            ->take($count)
            ->get();
    } else {
        $sales = Sale::where([
            ['business_id', '=', $request->business_id],
            ['location_id', '=', $request->location_id],
            ['dispenser_id', '=', $dispenser]
        ])
        ->with(['Price', 'Dispenser'])
        ->get();
    }

    
   
}else{
    if ($request->has('count')) {
        $count = intval($request->input('count'));
        $sales = Sale::where([
                ['business_id', '=', $request->business_id],
                ['location_id', '=', $request->location_id]
            ])
            ->with(['Price', 'Dispenser', 'supply'])
            ->orderBy('sales_date', 'desc')
            ->take($count)
            ->get();
    } else {
        $sales = Sale::where([
                ['business_id', '=', $request->business_id],
                ['location_id', '=', $request->location_id]
            ])
            ->with(['Price', 'Dispenser', 'supply'])
            ->get();
    }


}
foreach($sales as $key => $sale){

    $unitPrice =  $sale->kg_quantity == 0 ? 0 : $sale->amount / $sale->kg_quantity;
    $sales[$key]["average_price"] = $unitPrice;
    if(!$sale->supply){
        return response()->json([
            'code' => 422,
            'errors' => ['A sale record is missing supply linkage.'],
        ], 422);
    }
    $sales[$key]["supply"] =  $sale->supply;
    
    $sales[$key]["expected_sales_amount"] = $sale->kg_quantity * $sale->Price->price;
    $priceDif = $unitPrice - $sale->supply->unitCost();
    $sales[$key]["profit"]  = $priceDif * $sale->kg_quantity;

     

}


$location = Location::find($request->location_id);
$response['data'] =$sales;
$response['location'] =$location;
return response()->json($response ,200);
}

    public function addSales(AddSalesRequest $request)
    {
        if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
            return $denied;
        }
        if ($denied = $this->denyUnlessHasCapability($request, 'sales.add')) {
            return $denied;
        }
        if ($request->boolean('override_price')) {
            if ($denied = $this->denyUnlessHasCapability($request, 'sales.override_price')) {
                return $denied;
            }
        }

        $userId = Auth::user()->id;

        try {
            $sale = app(AddSaleService::class)->add(array_merge(
                collect($request->validated())->except(['closing_photo', 'opening_photo'])->all(),
                ['user_id' => $userId]
            ));
        } catch (AddSaleValidationFailure $e) {
            return response()->json([
                'code' => $e->status,
                'errors' => $e->errors,
                'error_type' => $e->type,
            ], $e->status);
        }

        // Keep the meter photos the figures came from, linked to the saved sale.
        $photos = app(SalePhotoService::class);
        $stored = [];
        foreach (['closing_photo' => SalePhoto::KIND_CLOSING, 'opening_photo' => SalePhoto::KIND_OPENING] as $field => $kind) {
            if ($request->hasFile($field)) {
                $photo = $photos->storeUpload($sale, $request->file($field), $kind, (int) $userId);
                if ($photo) {
                    $stored[] = $photo;
                }
            }
        }

        return response()->json([
            'message' => 'Sales Added Successfully!!!',
            'sale_id' => $sale->id,
            'photos' => $stored,
        ], 200);
    }
public function  uploadReciept(Request $request){
    $validator = Validator::make($request->all(), [
        "business_id" => "required|exists:businesses,id",
        "sales_id" => "required|exists:sales,id",
        "location_id" => "required|exists:locations,id",
        'files.*' => 'required|file|mimes:jpeg,png,jpg'
  ]);

  if ($validator->fails()) {

       
        $response['code'] = 400;
        $response['errors'] = $validator->messages()->all();
        return response()->json($response ,400);
  }
    if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
        return $denied;
    }
    if ($denied = $this->denyUnlessHasCapability($request, 'sales.upload_receipt')) {
        return $denied;
    }

        $sales = Sale::find($request->sales_id);
        if (! $sales || (string) $sales->business_id !== (string) $request->business_id
            || (string) $sales->location_id !== (string) $request->location_id) {
            return response()->json(['code' => 403, 'errors' => ['Sale does not match this business or location.']], 403);
        }
        $filePaths = [];
        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                $path = $file->store('receipts', 'public'); // Store file in the "public/uploads" directory
                $filePaths[] = $path;
                $reciept =  new Sale_Reciept;
                $reciept->sales_id = $request->sales_id;
                $reciept->image_path = $path;
                $reciept->save();
            }
            $sales->status = "confirming";
            $sales->save();
            $response['message'] = 'Sales Reciepts Added Successfully!!!';
            $response['file_paths'] = $filePaths;
            return response()->json($response ,200);
        }
        else{
                $response['code'] = 400;
                $response['errors'] = ["Receipt image not available"];
                return response()->json($response ,400);
            }
    
}

public function getSalesReceipts(Request $request){
    $validator = Validator::make($request->all(), [
        "business_id" => "required|exists:businesses,id",
        "sales_id" => "required|exists:sales,id",
  ]);

  if ($validator->fails()) {

       
        $response['code'] = 400;
        $response['errors'] = $validator->messages()->all();
        return response()->json($response ,400);
  }
    if ($denied = $this->denyUnlessCanAccessBusiness($request)) {
        return $denied;
    }
    if ($denied = $this->denyUnlessCanAccessSaleForUser($request->sales_id)) {
        return $denied;
    }

  $receipt = Sale_Reciept::where("sales_id" , "=" , $request->sales_id)->get();
            $response['data'] = $receipt;
            return response()->json($response ,200);
}

public function getSalePhotos(Request $request){
    $validator = Validator::make($request->all(), [
        "business_id" => "required|exists:businesses,id",
        "sales_id" => "required|exists:sales,id",
    ]);

    if ($validator->fails()) {
        return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
    }
    if ($denied = $this->denyUnlessCanAccessBusiness($request)) {
        return $denied;
    }
    if ($denied = $this->denyUnlessCanAccessSaleForUser($request->sales_id)) {
        return $denied;
    }

    return response()->json([
        'data' => SalePhoto::where('sale_id', $request->sales_id)->orderBy('id')->get(),
    ], 200);
}

public function confirmSales(Request $request){
        $validator = Validator::make($request->all(), [
                "business_id" => "required|exists:businesses,id",
                "location_id" => "required|exists:locations,id",
                "sales_id" => "required|exists:sales,id",
        ]);

        if ($validator->fails()) {

            
                $response['code'] = 400;
                $response['errors'] = $validator->messages()->all();
                return response()->json($response ,400);
        } 
  
        $business = Business::find($request->business_id);
        if(Auth::user()->id != $business->owner_id){
            $response['code'] = 400;
                $response['errors'] = ["Only Business Owner can Confirm Payment"];
                return response()->json($response ,400);
        }

        $sales = Sale::find($request->sales_id);
        if (! $sales || (string) $sales->business_id !== (string) $request->business_id
            || (string) $sales->location_id !== (string) $request->location_id) {
            return response()->json(['code' => 403, 'errors' => ['Sale does not match this business or location.']], 403);
        }
        $sales->status = "confirmed";
        $sales->save();
        $response['code'] = 200;
        $response['message'] = "Sale Payment Confirmed Successfully!!!";
        return response()->json($response ,200);
}

public function editSaleDate(Request $request)
{
    $validator = Validator::make($request->all(), [
        'business_id' => 'required|exists:businesses,id',
        'location_id' => 'required|exists:locations,id',
        'sales_id' => 'required|exists:sales,id',
        'sales_date' => 'required|date',
    ]);

    if ($validator->fails()) {
        $response['code'] = 400;
        $response['errors'] = $validator->messages()->all();

        return response()->json($response, 400);
    }

    if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
        return $denied;
    }
    if ($denied = $this->denyUnlessHasCapability($request, 'sales.edit_date')) {
        return $denied;
    }

    $sale = Sale::find($request->sales_id);
    if (! $sale || (string) $sale->business_id !== (string) $request->business_id
        || (string) $sale->location_id !== (string) $request->location_id) {
        return response()->json(['code' => 403, 'errors' => ['Sale does not match this business or location.']], 403);
    }

    $oldDate = $sale->sales_date;
    $sale->sales_date = Carbon::parse($request->sales_date);
    $sale->save();

    Log::info('Sale date updated', [
        'sale_id' => $sale->id,
        'business_id' => $sale->business_id,
        'location_id' => $sale->location_id,
        'user_id' => Auth::user()?->id,
        'old_sales_date' => $oldDate,
        'new_sales_date' => (string) $sale->sales_date,
    ]);

    return response()->json([
        'code' => 200,
        'message' => 'Sale date updated successfully.',
        'data' => $sale,
    ], 200);
}

    public function reverseLatestSale(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'location_id' => 'required|exists:locations,id',
            'dispenser_id' => 'required|exists:dispensers,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'errors' => $validator->messages()->all(),
            ], 400);
        }

        if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
            return $denied;
        }
        if ($denied = $this->denyUnlessHasCapability($request, 'sales.reverse')) {
            return $denied;
        }

        try {
            return DB::transaction(function () use ($request) {
                $sale = Sale::query()
                    ->where('business_id', '=', $request->business_id)
                    ->where('location_id', '=', $request->location_id)
                    ->where('dispenser_id', '=', $request->dispenser_id)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if (! $sale) {
                    return response()->json([
                        'code' => 404,
                        'errors' => ['No sale found for this dispenser.'],
                    ], 404);
                }

                $dispenser = Dispenser::query()->whereKey($sale->dispenser_id)->lockForUpdate()->first();
                if (! $dispenser) {
                    return response()->json([
                        'code' => 404,
                        'errors' => ['Dispenser not found.'],
                    ], 404);
                }

                $supply = Supply::query()->whereKey($sale->supply_id)->lockForUpdate()->first();
                if (! $supply) {
                    return response()->json([
                        'code' => 404,
                        'errors' => ['Supply not found for this sale.'],
                    ], 404);
                }

                $saleId = $sale->id;
                $kg = (float) $sale->kg_quantity;
                $qty = max((float) $supply->quantity, 1.0);

                if ((int) $supply->sold === 0) {
                    if ($supply->isUnlimited()) {
                        $unitCost = $supply->unitCost();
                        $supply->profit = (float) ($supply->profit ?? 0) - ((float) $sale->amount - ($kg * $unitCost));
                        $supply->save();
                    } else {
                        $supply->available_quantity = (int) round((float) $supply->available_quantity + $kg);
                        $supply->prev_quantity = $supply->available_quantity;
                        $supply->save();
                    }
                } else {
                    $otherKgSum = (float) Sale::query()
                        ->where('supply_id', '=', $supply->id)
                        ->where('id', '!=', $sale->id)
                        ->sum('kg_quantity');

                    if ($otherKgSum >= $qty) {
                        $unitCost = (float) $supply->amount / $qty;
                        $saleProfit = (float) $sale->amount - ($kg * $unitCost);
                        $supply->excess_kg = max(0, (float) $supply->excess_kg - $kg);
                        $supply->profit = (float) $supply->profit - $saleProfit;
                        $supply->save();
                    } else {
                        if ($kg > (float) $supply->prev_quantity) {
                            throw new HttpResponseException(response()->json([
                                'code' => 409,
                                'errors' => ['Latest sale spilled into a later supply and cannot be reversed safely. Please adjust supplies manually.'],
                            ], 409));
                        }
                        $supply->sold = 0;
                        $supply->available_quantity = (int) $supply->prev_quantity;
                        $supply->excess_kg = 0;
                        $supply->profit = 0;
                        $supply->save();
                    }
                }

                $tank = TankInventoryResolver::tankForDispenser($dispenser);
                if ($tank) {
                    $restored = (float) $tank->prev_level;
                    $tank->current_level = (string) $restored;
                    $tank->prev_level = (string) $restored;
                    $tank->save();
                    TankInventoryResolver::syncDispenserTankMetadata($tank);
                }

                $receipts = Sale_Reciept::where('sales_id', '=', (string) $sale->id)->get();
                foreach ($receipts as $reciept) {
                    if ($reciept->image_path) {
                        Storage::disk('public')->delete($reciept->image_path);
                    }
                    $reciept->delete();
                }

                app(SalePhotoService::class)->deleteForSale($sale);

                $sale->delete();

                Log::info('Sale reversed', [
                    'sale_id' => $saleId,
                    'business_id' => $request->business_id,
                    'location_id' => $request->location_id,
                    'dispenser_id' => $request->dispenser_id,
                    'user_id' => Auth::user()?->id,
                ]);

                return response()->json([
                    'code' => 200,
                    'message' => 'Latest sale reversed; tank level and supply remaining restored.',
                ], 200);
            });
        } catch (HttpResponseException $e) {
            return $e->getResponse();
        }
    }
}
