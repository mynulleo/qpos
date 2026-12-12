<?php

namespace App\Http\Controllers\Admin;

use Exception;
use App\Models\Item;
use App\Models\Color;
use App\Models\Size;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceDetails;
use App\Models\Payment;
use App\Models\PaymentDetail;
use App\Models\StockTransaction;
use App\Models\ItemPrice;
use App\Models\ItemStockSummary;
use App\Models\Account;
use App\Models\System\SiteSetting;
use App\Models\ClientPointTransaction;
use App\Models\Wastage;
use App\Models\WastageDetail;
use App\Models\SalesReturn;
use App\Models\SalesReturnAdjustment;
use App\Models\SalesReturnDetail;
use App\Models\PurchaseDetail;
use App\Models\GrnDetail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Http\Controllers\Base\BaseController;
use App\Traits\PaymentTrait;
use App\Traits\VoucherTrait;

class PosController extends BaseController
{
    use PaymentTrait, VoucherTrait;

    public function index(Request $request)
    {
        return view('admin.layouts.admin_app');
    }

    public function searchCustomer(Request $request)
    {
        $term = trim($request->input('mobile') ?? $request->input('term') ?? $request->input('query') ?? '');
        if (empty($term)) {
            return response()->json(null);
        }

        $client = Client::where('mobile', $term)
            ->orWhere('name', $term)
            ->orWhere('clientid', $term)
            ->first();

        if (!$client && strlen($term) >= 2) {
            $client = Client::where('mobile', 'like', "%{$term}%")
                ->orWhere('name', 'like', "%{$term}%")
                ->orWhere('clientid', 'like', "%{$term}%")
                ->first();
        }

        if ($client) {
            $this->attachClientExtras($client);
        }

        return response()->json($client);
    }

    public function searchCustomers(Request $request)
    {
        $term = trim($request->input('term') ?? $request->input('query') ?? '');
        if (empty($term)) {
            return response()->json([]);
        }

        $clients = Client::where('status', 'active')
            ->where(function ($q) use ($term) {
                $q->where('mobile', 'like', "%{$term}%")
                  ->orWhere('name', 'like', "%{$term}%")
                  ->orWhere('clientid', 'like', "%{$term}%");
            })
            ->limit(10)
            ->get();

        foreach ($clients as $client) {
            $this->attachClientExtras($client);
        }

        return response()->json($clients);
    }

    private function attachClientExtras($client)
    {
        // Calculate current balance/due accurately (open invoice dues net of paid + return adjustments + previous_due)
        $invoiceDue = Invoice::where('client_id', $client->id)
            ->where('status', 'active')
            ->get(['amount', 'paid_amount', 'return_adjusted_amount'])
            ->sum(function ($inv) {
                return max(0, (float) $inv->amount - (float) $inv->paid_amount - (float) ($inv->return_adjusted_amount ?? 0));
            });
        $currentDue = floatval($client->previous_due ?? 0) + $invoiceDue;
        $client->current_due = max(0, round($currentDue, 2));

        // Unsettled Sales Return Credits
        $unsettledReturns = $this->clientUnsettledReturnCredits($client->id);
        $client->unsettled_returns = $unsettledReturns;
        $client->available_return_credit = round(array_sum(array_column($unsettledReturns, 'remaining_credit')), 2);

        // Coupon / Loyalty Points
        $siteSetting = SiteSetting::first();
        $couponEnabled = boolval($siteSetting->coupon_enabled ?? 0);
        $client->coupon_enabled = $couponEnabled;
        $client->points_balance = floatval($client->points_balance ?? 0);
        $pointRedeemRate = floatval($siteSetting->point_redeem_rate ?? 10);
        $pointEarnRate = floatval($siteSetting->point_earn_rate ?? 1);
        $minPointsToRedeem = intval($siteSetting->min_points_to_redeem ?? 10);

        $client->point_redeem_rate = $pointRedeemRate;
        $client->point_earn_rate = $pointEarnRate;
        $client->min_points_to_redeem = $minPointsToRedeem;
        $client->points_value_in_tk = ($couponEnabled && $pointRedeemRate > 0)
            ? round($client->points_balance / $pointRedeemRate, 2)
            : 0.00;
    }

    public function quickCustomer(Request $request)
    {
        $request->validate([
            'mobile' => 'required|string|size:11',
            'name' => 'required|string',
        ]);

        $mobile = trim($request->mobile);
        $client = Client::where('mobile', $mobile)->first();

        if (!$client) {
            $lastClient = Client::latest('id')->first();
            $clientid = $lastClient ? intval($lastClient->clientid) + 1 : 1001;

            $client = Client::create([
                'clientid'      => $clientid,
                'reg_date'      => date('Y-m-d'),
                'name'          => $request->name,
                'mobile'        => $mobile,
                'customer_type' => $request->customer_type ?: 'retail',
                'address'       => $request->address ?? 'N/A',
                'status'        => 'active',
            ]);
        }

        return response()->json($client);
    }

    public function searchItems(Request $request)
    {
        $term = trim($request->input('term'));
        if (empty($term)) {
            return response()->json([]);
        }

        // Check if term matches serial number in Purchase / GRN
        $matchedItemIds = [];

        if (Schema::hasTable('item_prices') && Schema::hasColumn('item_prices', 'barcode')) {
            $priceItemIds = ItemPrice::where('barcode', 'like', "%{$term}%")->pluck('item_id')->toArray();
            if (!empty($priceItemIds)) {
                $matchedItemIds = array_merge($matchedItemIds, $priceItemIds);
            }
        }

        $purchaseItemIds = PurchaseDetail::where('serial_no', 'like', "%{$term}%")->pluck('item_id')->toArray();
        if (!empty($purchaseItemIds)) {
            $matchedItemIds = array_merge($matchedItemIds, $purchaseItemIds);
        }

        if (Schema::hasTable('grn_details')) {
            $grnItemIds = GrnDetail::where('serial_no', 'like', "%{$term}%")->pluck('item_id')->toArray();
            if (!empty($grnItemIds)) {
                $matchedItemIds = array_merge($matchedItemIds, $grnItemIds);
            }
        }

        $matchedItemIds = array_unique($matchedItemIds);

        $itemsQuery = Item::where('status', 'active')
            ->where(function ($q) use ($term, $matchedItemIds) {
                $q->where('barcode', 'like', "%{$term}%")
                  ->orWhere('title', 'like', "%{$term}%")
                  ->orWhere('sku', 'like', "%{$term}%")
                  ->orWhere('model_no', 'like', "%{$term}%");
                if (!empty($matchedItemIds)) {
                    $q->orWhereIn('id', $matchedItemIds);
                }
            });

        if ($request->filled('category_id')) {
            $itemsQuery->where('category_id', $request->category_id);
        }

        $items = $itemsQuery->with([
                'category:id,title',
                'unit:id,title',
                'itemPrices' => function($q) {
                    $q->with('color:id,title', 'size:id,title');
                },
                'stockSummaries' => function($q) {
                    $q->with('color:id,title', 'size:id,title');
                }
            ])
            ->limit(25)
            ->get();

        $itemIds = $items->pluck('id')->toArray();
        $availableSerialsMap = $this->getAvailableSerialsForItems($itemIds);

        $itemsWithPurchaseSerials = PurchaseDetail::whereIn('item_id', $itemIds)
            ->whereNotNull('serial_no')
            ->where('serial_no', '!=', '')
            ->distinct()
            ->pluck('item_id')
            ->toArray();

        $grnSerialItemIds = Schema::hasTable('grn_details')
            ? GrnDetail::whereIn('item_id', $itemIds)
                ->whereNotNull('serial_no')
                ->where('serial_no', '!=', '')
                ->distinct()
                ->pluck('item_id')
                ->toArray()
            : [];

        $allSerialItemIds = array_unique(array_merge($itemsWithPurchaseSerials, $grnSerialItemIds));
        $serialMap = array_flip($allSerialItemIds);

        // Fetch Warranty information from GRN
        $grnWarranties = [];
        $serialWarrantyMap = [];
        if (Schema::hasTable('grn_details')) {
            $grnWarrantyRows = GrnDetail::whereIn('item_id', $itemIds)
                ->where(function ($q) {
                    $q->where(function ($sq) {
                        $sq->whereNotNull('warranty_type')
                           ->where('warranty_type', '!=', 'none');
                    })->orWhere(function ($sq) {
                        $sq->whereNotNull('warranty_period')
                           ->where('warranty_period', '!=', '');
                    });
                })
                ->latest('id')
                ->get(['item_id', 'serial_no', 'warranty_type', 'warranty_period', 'warranty_duration']);

            foreach ($grnWarrantyRows as $grow) {
                if (!isset($grnWarranties[$grow->item_id])) {
                    $grnWarranties[$grow->item_id] = [
                        'warranty_type' => $grow->warranty_type ?: 'warranty',
                        'warranty_period' => $grow->warranty_period ?: '',
                        'warranty_duration' => $grow->warranty_duration,
                    ];
                }

                if (!empty($grow->serial_no)) {
                    $sns = preg_split('/[\r\n,;]+/', $grow->serial_no, -1, PREG_SPLIT_NO_EMPTY);
                    foreach ($sns as $s) {
                        $clean = strtolower(trim($s));
                        if (!empty($clean) && !isset($serialWarrantyMap[$clean])) {
                            $serialWarrantyMap[$clean] = [
                                'warranty_type' => $grow->warranty_type ?: 'warranty',
                                'warranty_period' => $grow->warranty_period ?: '',
                                'warranty_duration' => $grow->warranty_duration,
                            ];
                        }
                    }
                }
            }
        }

        foreach ($items as $item) {
            $itemAvailableSerials = $availableSerialsMap[$item->id] ?? [];
            $item->available_serials = $itemAvailableSerials;
            $item->has_purchase_serials = !empty($itemAvailableSerials) || isset($serialMap[$item->id]);

            // Warranty determination: GRN has first priority, item master is fallback
            $grnWarranty = $grnWarranties[$item->id] ?? null;
            if ($grnWarranty) {
                $item->has_warranty = true;
                $item->warranty_source = 'grn';
                $item->warranty_type = $grnWarranty['warranty_type'];
                $item->warranty_period = $grnWarranty['warranty_period'];
                $item->warranty_duration = $grnWarranty['warranty_duration'];
            } elseif ((!empty($item->warranty_type) && $item->warranty_type !== 'none') || !empty($item->warranty_period)) {
                $item->has_warranty = true;
                $item->warranty_source = 'item';
                $item->warranty_type = $item->warranty_type ?: 'warranty';
                $item->warranty_period = $item->warranty_period ?: '';
                $item->warranty_duration = $item->warranty_months ?? null;
            } else {
                $item->has_warranty = false;
                $item->warranty_source = 'none';
                $item->warranty_type = 'none';
                $item->warranty_period = '';
                $item->warranty_duration = null;
            }
            $item->serial_warranty_map = $serialWarrantyMap;
        }

        // Also fetch list of all colors & sizes for fallback selection
        $allColors = Color::where('status', 'active')->oldest('sort')->get(['id', 'title']);
        $allSizes = Size::where('status', 'active')->oldest('sort')->get(['id', 'title']);

        return response()->json([
            'items' => $items,
            'colors' => $allColors,
            'sizes' => $allSizes,
        ]);
    }

    /**
     * Helper to compute available (unsold & non-wasted) serials for a list of items
     */
    public function getAvailableSerialsForItems(array $itemIds): array
    {
        if (empty($itemIds)) {
            return [];
        }

        // 1. Fetch Purchase Serials
        $purchaseDetails = PurchaseDetail::whereIn('item_id', $itemIds)
            ->whereNotNull('serial_no')
            ->where('serial_no', '!=', '')
            ->get(['item_id', 'serial_no']);

        // 2. Fetch GRN Serials
        $grnDetails = collect();
        if (Schema::hasTable('grn_details')) {
            $grnDetails = GrnDetail::whereIn('item_id', $itemIds)
                ->whereNotNull('serial_no')
                ->where('serial_no', '!=', '')
                ->get(['item_id', 'serial_no']);
        }

        // 3. Fetch Sold Serials
        $soldDetails = InvoiceDetails::whereIn('item_id', $itemIds)
            ->whereNotNull('serial_no')
            ->where('serial_no', '!=', '')
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->get(['item_id', 'serial_no']);

        // 4. Fetch Returned Serials (Sales Return)
        $returnDetails = collect();
        if (Schema::hasTable('sales_return_details')) {
            $returnDetails = SalesReturnDetail::whereIn('item_id', $itemIds)
                ->whereNotNull('serial_no')
                ->where('serial_no', '!=', '')
                ->where('status', 'active')
                ->where('return_reason', '!=', 'Wastage')
                ->whereNull('deleted_at')
                ->get(['item_id', 'serial_no']);
        }

        // 5. Fetch Wasted Serials
        $wastedDetails = collect();
        if (Schema::hasTable('wastage_details')) {
            $wastedDetails = WastageDetail::whereIn('item_id', $itemIds)
                ->whereNotNull('serial_no')
                ->where('serial_no', '!=', '')
                ->whereNull('deleted_at')
                ->get(['item_id', 'serial_no']);
        }

        // Aggregate Sold Map
        $soldMap = [];
        foreach ($soldDetails as $sd) {
            $serials = preg_split('/[\r\n,]+/', $sd->serial_no, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($serials as $s) {
                $clean = trim($s);
                if (!empty($clean)) {
                    $key = "{$sd->item_id}:" . strtolower($clean);
                    $soldMap[$key] = ($soldMap[$key] ?? 0) + 1;
                }
            }
        }

        // Reduce Sold count for customer returns
        foreach ($returnDetails as $rd) {
            $serials = preg_split('/[\r\n,]+/', $rd->serial_no, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($serials as $s) {
                $clean = trim($s);
                if (!empty($clean)) {
                    $key = "{$rd->item_id}:" . strtolower($clean);
                    $soldMap[$key] = max(0, ($soldMap[$key] ?? 0) - 1);
                }
            }
        }

        // Wasted Map
        $wastedMap = [];
        foreach ($wastedDetails as $wd) {
            $serials = preg_split('/[\r\n,]+/', $wd->serial_no, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($serials as $s) {
                $clean = trim($s);
                if (!empty($clean)) {
                    $wastedMap["{$wd->item_id}:" . strtolower($clean)] = true;
                }
            }
        }

        // Aggregate Available Serials
        $availableMap = [];
        $incomingCollection = $purchaseDetails->concat($grnDetails);

        foreach ($incomingCollection as $row) {
            $serials = preg_split('/[\r\n,]+/', $row->serial_no, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($serials as $s) {
                $clean = trim($s);
                if (empty($clean)) continue;
                $key = "{$row->item_id}:" . strtolower($clean);

                if (!empty($wastedMap[$key])) continue;
                if (!empty($soldMap[$key]) && $soldMap[$key] > 0) continue;

                if (!isset($availableMap[$row->item_id])) {
                    $availableMap[$row->item_id] = [];
                }
                if (!in_array($clean, $availableMap[$row->item_id])) {
                    $availableMap[$row->item_id][] = $clean;
                }
            }
        }

        return $availableMap;
    }

    /**
     * Endpoint to get available serials for a specific item/variant
     */
    public function getItemSerials(Request $request, $item_id)
    {
        $serialsMap = $this->getAvailableSerialsForItems([(int)$item_id]);

        $grnWarranty = null;
        if (Schema::hasTable('grn_details')) {
            $grnRow = GrnDetail::where('item_id', (int)$item_id)
                ->where(function ($q) {
                    $q->where(function ($sq) {
                        $sq->whereNotNull('warranty_type')
                           ->where('warranty_type', '!=', 'none');
                    })->orWhere(function ($sq) {
                        $sq->whereNotNull('warranty_period')
                           ->where('warranty_period', '!=', '');
                    });
                })
                ->latest('id')
                ->first(['warranty_type', 'warranty_period', 'warranty_duration']);
            if ($grnRow) {
                $grnWarranty = [
                    'warranty_type' => $grnRow->warranty_type ?: 'warranty',
                    'warranty_period' => $grnRow->warranty_period ?: '',
                    'warranty_duration' => $grnRow->warranty_duration,
                ];
            }
        }

        return response()->json([
            'available_serials' => $serialsMap[(int)$item_id] ?? [],
            'grn_warranty' => $grnWarranty,
        ]);
    }

    public function validateSerial(Request $request)
    {
        $itemId = $request->input('item_id');
        $rawSerial = trim($request->input('serial_no'));

        if (empty($itemId) || empty($rawSerial)) {
            return response()->json(['valid' => true]);
        }

        $serialsToCheck = preg_split('/[\r\n,;]+/', $rawSerial, -1, PREG_SPLIT_NO_EMPTY);
        if (empty($serialsToCheck)) {
            return response()->json(['valid' => true]);
        }

        // Check for internal duplicates in input
        $normalizedSerials = [];
        foreach ($serialsToCheck as $st) {
            $cleaned = trim($st);
            if (empty($cleaned)) continue;
            $lower = strtolower($cleaned);
            if (in_array($lower, $normalizedSerials)) {
                return response()->json([
                    'valid' => false,
                    'message' => "সিরিয়াল নম্বর '{$cleaned}' একাধিকবার সিলেক্ট করা হয়েছে!"
                ]);
            }
            $normalizedSerials[] = $lower;
        }

        // Fetch all incoming serials for this item
        $incomingSerials = [];
        $purchaseDetails = PurchaseDetail::where('item_id', $itemId)
            ->whereNotNull('serial_no')
            ->where('serial_no', '!=', '')
            ->get(['serial_no']);

        foreach ($purchaseDetails as $pd) {
            $pSerials = preg_split('/[\r\n,;]+/', $pd->serial_no, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($pSerials as $s) {
                $incomingSerials[] = strtolower(trim($s));
            }
        }

        if (Schema::hasTable('grn_details')) {
            $grnDetails = GrnDetail::where('item_id', $itemId)
                ->whereNotNull('serial_no')
                ->where('serial_no', '!=', '')
                ->get(['serial_no']);

            foreach ($grnDetails as $gd) {
                $gSerials = preg_split('/[\r\n,;]+/', $gd->serial_no, -1, PREG_SPLIT_NO_EMPTY);
                foreach ($gSerials as $s) {
                    $incomingSerials[] = strtolower(trim($s));
                }
            }
        }

        if (Schema::hasTable('sales_return_details')) {
            $returnDetails = SalesReturnDetail::where('item_id', $itemId)
                ->whereNotNull('serial_no')
                ->where('serial_no', '!=', '')
                ->where('status', 'active')
                ->get(['serial_no']);

            foreach ($returnDetails as $rd) {
                $rSerials = preg_split('/[\r\n,;]+/', $rd->serial_no, -1, PREG_SPLIT_NO_EMPTY);
                foreach ($rSerials as $s) {
                    $incomingSerials[] = strtolower(trim($s));
                }
            }
        }

        // Fetch all wasted serials
        $wastedSerials = [];
        if (Schema::hasTable('wastage_details')) {
            $wastedDetails = WastageDetail::where('item_id', $itemId)
                ->whereNotNull('serial_no')
                ->where('serial_no', '!=', '')
                ->whereNull('deleted_at')
                ->get(['serial_no']);

            foreach ($wastedDetails as $wd) {
                $wSerials = preg_split('/[\r\n,;]+/', $wd->serial_no, -1, PREG_SPLIT_NO_EMPTY);
                foreach ($wSerials as $s) {
                    $wastedSerials[] = strtolower(trim($s));
                }
            }
        }

        // Fetch all sold serials
        $soldCounts = [];
        $soldDetails = InvoiceDetails::where('item_id', $itemId)
            ->whereNotNull('serial_no')
            ->where('serial_no', '!=', '')
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->get(['serial_no']);

        foreach ($soldDetails as $id) {
            $sSerials = preg_split('/[\r\n,;]+/', $id->serial_no, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($sSerials as $s) {
                $k = strtolower(trim($s));
                $soldCounts[$k] = ($soldCounts[$k] ?? 0) + 1;
            }
        }

        // Subtract returns from sold counts
        if (Schema::hasTable('sales_return_details')) {
            $returnDetails = SalesReturnDetail::where('item_id', $itemId)
                ->whereNotNull('serial_no')
                ->where('serial_no', '!=', '')
                ->where('status', 'active')
                ->where('return_reason', '!=', 'Wastage')
                ->whereNull('deleted_at')
                ->get(['serial_no']);

            foreach ($returnDetails as $rd) {
                $retSerials = preg_split('/[\r\n,;]+/', $rd->serial_no, -1, PREG_SPLIT_NO_EMPTY);
                foreach ($retSerials as $s) {
                    $k = strtolower(trim($s));
                    if (isset($soldCounts[$k])) {
                        $soldCounts[$k] = max(0, $soldCounts[$k] - 1);
                    }
                }
            }
        }

        // Validate each serial
        foreach ($serialsToCheck as $serial) {
            $cleanSerial = trim($serial);
            if (empty($cleanSerial)) continue;
            $lowerSerial = strtolower($cleanSerial);

            // 1. Purchase/GRN existence check (if item has any purchase serials in history)
            if (!empty($incomingSerials) && !in_array($lowerSerial, $incomingSerials)) {
                return response()->json([
                    'valid' => false,
                    'message' => "সিরিয়াল নম্বর '{$cleanSerial}' ক্রয় (Purchase) বা GRN রেকর্ডে পাওয়া যায়নি!"
                ]);
            }

            // 2. Wastage check
            if (in_array($lowerSerial, $wastedSerials)) {
                return response()->json([
                    'valid' => false,
                    'message' => "সিরিয়াল নম্বর '{$cleanSerial}' নষ্ট/ওয়েস্টেজ (Wastage) হিসেবে এন্ট্রি করা হয়েছে!"
                ]);
            }

            // 3. Already sold check
            if (!empty($soldCounts[$lowerSerial]) && $soldCounts[$lowerSerial] > 0) {
                return response()->json([
                    'valid' => false,
                    'message' => "সিরিয়াল নম্বর '{$cleanSerial}' ইতিপূর্বে বিক্রয় (Sold) হয়ে গেছে!"
                ]);
            }
        }

        return response()->json(['valid' => true]);
    }

    public function checkout(Request $request)
    {
        $request->validate([
            'cart' => 'required|array|min:1',
            'paid_amount' => 'required|numeric|min:0',
        ]);

        try {
            DB::beginTransaction();

            // Client handle
            $clientId = $request->input('client_id');
            if (empty($clientId) && !empty($request->input('client_mobile'))) {
                $mobile = trim($request->input('client_mobile'));
                $clientName = trim($request->input('client_name')) ?: 'Walk-in Customer';
                $customerType = $request->input('customer_type', $request->input('client_customer_type', 'retail'));
                $client = Client::firstOrCreate(
                    ['mobile' => $mobile],
                    [
                        'clientid'      => rand(10000, 99999),
                        'reg_date'      => date('Y-m-d'),
                        'name'          => $clientName,
                        'customer_type' => $customerType,
                        'address'       => $request->input('client_address') ?? 'N/A',
                        'status'        => 'active'
                    ]
                );
                $clientId = $client->id;
            }

            $isWalkIn = false;
            if (empty($clientId)) {
                $walkin = Client::firstOrCreate(
                    ['mobile' => '00000000000'],
                    [
                        'clientid'      => 1000,
                        'reg_date'      => date('Y-m-d'),
                        'name'          => 'Walk-in Customer',
                        'customer_type' => 'retail',
                        'address'       => 'N/A',
                        'status'        => 'active'
                    ]
                );
                $clientId = $walkin->id;
                $isWalkIn = true;
            } else {
                $checkClient = Client::find($clientId);
                if ($checkClient && ($checkClient->mobile === '00000000000' || $checkClient->name === 'Walk-in Customer')) {
                    $isWalkIn = true;
                }
            }

            $paidAmount = max(0, floatval($request->input('paid_amount', 0)));

            // Generate Invoice No using dynamic site prefix
            $siteSetting = SiteSetting::first();
            $prefix = !empty($siteSetting->invoice_prefix) ? trim($siteSetting->invoice_prefix) : 'POS';
            $prefix = rtrim($prefix, '-');

            $lastInvoice = Invoice::latest('id')->first();
            $nextId = $lastInvoice ? $lastInvoice->id + 1 : 1;
            $invoiceNo = $prefix . '-' . date('Ymd') . '-' . str_pad($nextId, 4, '0', STR_PAD_LEFT);

            $cart = $request->input('cart');
            $originalAmount = 0;

            foreach ($cart as $item) {
                $rate = floatval($item['rate'] ?? 0);
                if ($rate <= 0) {
                    $itemTitle = !empty($item['title']) ? $item['title'] : 'আইটেম';
                    return response()->json([
                        'exception' => "\"{$itemTitle}\" এর মূল্য ০ হতে পারবে না! বিক্রয় সম্পন্ন করতে অনুগ্রহ করে পণ্যের মূল্য নির্ধারণ করুন।"
                    ], 422);
                }
                $discAmt = floatval($item['discount_amount'] ?? 0);
                $itemBaseRate = ($discAmt > 0 && !empty($item['base_rate']) && floatval($item['base_rate']) > 0)
                    ? floatval($item['base_rate'])
                    : $rate;
                $originalAmount += $itemBaseRate * floatval($item['qty'] ?? 1);
            }

            $discount = floatval($request->input('discount', 0));
            $vat = floatval($request->input('vat', 0));
            $vatPercent = floatval($request->input('vat_percent', 0));
            $totalAmount = max(0, ($originalAmount - $discount) + $vat);

            // Validate & lock requested return credit adjustments
            $requestedAdjustments = $request->input('return_adjustments', []);
            $preparedAdjustments = [];
            $appliedReturnAmount = 0;
            if (is_array($requestedAdjustments) && !empty($requestedAdjustments)) {
                $remainingBillToCover = $totalAmount;
                foreach ($requestedAdjustments as $adj) {
                    $srId = intval($adj['sales_return_id'] ?? 0);
                    $reqAmt = round(floatval($adj['amount'] ?? 0), 2);
                    if ($srId <= 0 || $reqAmt <= 0 || $remainingBillToCover <= 0.01) {
                        continue;
                    }

                    $sr = SalesReturn::with('client:id,mobile')->lockForUpdate()->find($srId);
                    if (!$sr || $sr->status !== 'active') {
                        throw new Exception("রিটার্ন ক্রেডিট (#{$srId}) পাওয়া যায়নি বা নিষ্ক্রিয়।");
                    }

                    $isWalkInReturn = $sr->client && $sr->client->mobile === '00000000000';
                    if ($sr->client_id && $clientId && (int) $sr->client_id !== (int) $clientId && !$isWalkInReturn) {
                        throw new Exception("রিটার্ন স্লিপ {$sr->return_no} অন্য কাস্টমারের জন্য সংরক্ষিত!");
                    }

                    $availCredit = round((float) $sr->remaining_credit, 2);
                    if ($availCredit <= 0.01) {
                        continue;
                    }

                    $applyAmt = round(min($reqAmt, $availCredit, $remainingBillToCover), 2);
                    if ($applyAmt <= 0) {
                        continue;
                    }

                    $preparedAdjustments[] = [
                        'sales_return' => $sr,
                        'amount'       => $applyAmt,
                    ];
                    $appliedReturnAmount = round($appliedReturnAmount + $applyAmt, 2);
                    $remainingBillToCover = round(max(0, $remainingBillToCover - $applyAmt), 2);
                }
            }

            // Cap cash paid amount so cash + return credit never exceeds total invoice amount
            $netPayableAfterReturn = round(max(0, $totalAmount - $appliedReturnAmount), 2);
            if ($paidAmount > $netPayableAfterReturn) {
                $paidAmount = $netPayableAfterReturn;
            }

            if ($isWalkIn && ($paidAmount + $appliedReturnAmount) <= 0 && $totalAmount > 0) {
                return response()->json(['exception' => 'Walk-in গ্রাহকের জন্য Paid Amount ০ রাখা যাবে না! অনুগ্রহ করে পেমেন্ট দিন অথবা কাস্টমার রেজিস্টার/সিলেক্ট করুন।'], 422);
            }

            $authAdmin = auth()->guard('admin')->user() ?? auth()->user();
            $createdBy = $authAdmin ? $authAdmin->id : 1;

            $termsConditions = $request->input('terms_conditions');
            if (is_string($termsConditions)) {
                $termsConditions = json_decode($termsConditions, true) ?? [$termsConditions];
            }
            if (!is_array($termsConditions)) {
                $termsConditions = [];
            }
            $termsConditions = array_values(array_filter($termsConditions, function ($t) {
                return !empty(trim((string)$t));
            }));

            // Create Invoice
            $invoiceData = [
                'client_id'              => $clientId,
                'invoice_no'             => $invoiceNo,
                'invoice_date'           => date('Y-m-d'),
                'original_amount'        => $originalAmount,
                'discount'               => $discount,
                'vat'                    => $vat,
                'amount'                 => $totalAmount,
                'paid_amount'            => $paidAmount,
                'return_adjusted_amount' => $appliedReturnAmount,
                'is_previous_due'        => 0,
                'is_closed'              => (($paidAmount + $appliedReturnAmount) >= ($totalAmount - 0.01)) ? 1 : 0,
                'status'                 => 'active',
            ];
            if (Schema::hasColumn('invoices', 'created_by')) {
                $invoiceData['created_by'] = $createdBy;
            }
            if (Schema::hasColumn('invoices', 'vat_percent')) {
                $invoiceData['vat_percent'] = $vatPercent;
            }
            if (Schema::hasColumn('invoices', 'terms_conditions') && !empty($termsConditions)) {
                $invoiceData['terms_conditions'] = $termsConditions;
            }
            $invoice = Invoice::create($invoiceData);

            // Create Invoice Details & Stock Transactions
            foreach ($cart as $cartItem) {
                $qty = floatval($cartItem['qty']);
                $rate = floatval($cartItem['rate'] ?? 0);
                $discAmt = floatval($cartItem['discount_amount'] ?? 0);
                $itemBaseRate = ($discAmt > 0 && !empty($cartItem['base_rate']) && floatval($cartItem['base_rate']) > 0)
                    ? floatval($cartItem['base_rate'])
                    : $rate;
                $itemTotal = $qty * $itemBaseRate;
                $colorId = !empty($cartItem['color_id']) ? $cartItem['color_id'] : null;
                $sizeId = !empty($cartItem['size_id']) ? $cartItem['size_id'] : null;
                $serialNo = !empty($cartItem['serial_no']) ? $cartItem['serial_no'] : null;

                $warrantyType = !empty($cartItem['warranty_type']) ? $cartItem['warranty_type'] : 'none';
                $warrantyPeriod = !empty($cartItem['warranty_period']) ? trim($cartItem['warranty_period']) : null;
                $warrantyDuration = !empty($cartItem['warranty_duration']) ? intval($cartItem['warranty_duration']) : null;
                $warrantyExpiresAt = null;

                if ($warrantyType !== 'none' && !empty($warrantyPeriod)) {
                    $warrantyExpiresAt = $this->calculateExpiryDate(date('Y-m-d'), $warrantyPeriod);
                }

                $detailDescription = 'POS Item Sale' . ($serialNo ? " (Serial: {$serialNo})" : '');
                if ($warrantyPeriod && $warrantyType !== 'none') {
                    $coverageLabel = ($warrantyType === 'guarantee') ? 'Guarantee' : 'Warranty';
                    $detailDescription .= " [{$coverageLabel}: {$warrantyPeriod}]";
                }

                $detailData = [
                    'invoice_id' => (string)$invoice->id,
                    'reference' => 'POS Sale',
                    'workorder_id' => 0,
                    'item_id' => $cartItem['item_id'],
                    'color_id' => $colorId,
                    'size_id' => $sizeId,
                    'serial_no' => $serialNo,
                    'account_id' => 0,
                    'description' => $detailDescription,
                    'qty' => $qty,
                    'amount' => $itemBaseRate,
                    'total_amount' => $itemTotal,
                    'status' => 'active',
                ];

                if (Schema::hasColumn('invoice_details', 'warranty_type')) {
                    $detailData['warranty_type'] = $warrantyType;
                }
                if (Schema::hasColumn('invoice_details', 'warranty_duration')) {
                    $detailData['warranty_duration'] = $warrantyDuration;
                }
                if (Schema::hasColumn('invoice_details', 'warranty_period')) {
                    $detailData['warranty_period'] = $warrantyPeriod;
                }
                if (Schema::hasColumn('invoice_details', 'warranty_expires_at')) {
                    $detailData['warranty_expires_at'] = $warrantyExpiresAt ? ($warrantyExpiresAt instanceof \Carbon\Carbon ? $warrantyExpiresAt->format('Y-m-d') : (string)$warrantyExpiresAt) : null;
                }

                InvoiceDetails::create($detailData);

                // Record stock out
                StockTransaction::create([
                    'item_id' => $cartItem['item_id'],
                    'color_id' => $colorId,
                    'size_id' => $sizeId,
                    'transaction_date' => date('Y-m-d'),
                    'transaction_type' => 'Issue',
                    'reference_type' => 'Issue',
                    'reference_id' => (string)$invoice->id,
                    'qty_in' => 0,
                    'qty_out' => $qty,
                    'status' => 'active',
                ]);
            }

            // Record Payment if paid > 0
            if ($paidAmount > 0) {
                $paymentMethod = $request->input('payment_method', 'Cash');
                $mBankingType = $request->input('mbanking_type', null);
                $trxId = $request->input('trxid', null);

                // Resolve Fund Account matching the payment method
                if ($paymentMethod === 'Cash') {
                    $fundAccount = Account::where('system_key_name', 'Cash')
                        ->where('account_type', 'Asset')
                        ->first()
                        ?? Account::where('system_key_name', 'Cash')->first();
                } elseif ($paymentMethod === 'MobileBanking' || in_array($paymentMethod, ['bKash', 'Nagad', 'Rocket'])) {
                    $fundAccount = Account::where('system_key_name', 'MobileBanking')->first()
                        ?? Account::where('account_name', 'bKash/Nagad/Rocket')->first()
                        ?? Account::where('account_name', $paymentMethod)->first()
                        ?? Account::where('system_key_name', 'Cash')->first();
                } else {
                    $fundAccount = Account::where('account_name', $paymentMethod)->first()
                        ?? Account::where('system_key_name', $paymentMethod)->first()
                        ?? Account::where('system_key_name', 'Cash')->first();
                }
                $fundAccountId = $fundAccount ? $fundAccount->id : 0;

                $receivableAccountId = Account::where('system_key_name', 'accounts-receivable')->value('id') ?? 0;

                $payment = Payment::create([
                    'payslipno' => $invoiceNo,
                    'payment_type' => 'Receive',
                    'client_id' => $clientId,
                    'payment_date' => date('Y-m-d'),
                    'discount' => 0,
                    'amount' => $paidAmount,
                    'fund_account_id' => $fundAccountId,
                    'payment_method' => $paymentMethod,
                    'mbanking_type' => $mBankingType,
                    'trxid' => $trxId,
                    'status' => 'active',
                ]);

                PaymentDetail::create([
                    'payment_id' => $payment->id,
                    'reference_type' => 'Invoice',
                    'reference_id' => $invoice->id,
                    'account_id' => $receivableAccountId,
                    'amount' => $paidAmount,
                    'is_closed' => (($paidAmount + $appliedReturnAmount) >= ($totalAmount - 0.01)) ? 1 : 0,
                    'status' => 'active',
                ]);

                $payment->load('payment_details');
                $this->createVoucherFromPayment($payment, $payment->id);
            }

            // Record Sales Return Credit Adjustments
            foreach ($preparedAdjustments as $adjItem) {
                $sr = $adjItem['sales_return'];
                SalesReturnAdjustment::create([
                    'sales_return_id' => $sr->id,
                    'invoice_id'      => $invoice->id,
                    'payment_id'      => isset($payment) ? $payment->id : null,
                    'client_id'       => $clientId,
                    'adjusted_amount' => $adjItem['amount'],
                    'adjustment_date' => date('Y-m-d'),
                    'note'            => "Adjusted against POS Invoice #{$invoiceNo}",
                    'created_by'      => $createdBy,
                    'status'          => 'active',
                ]);
                $sr->recalculateSettlement();
            }

            // Coupon & Loyalty Points Calculation
            $siteSetting = SiteSetting::first();
            $couponEnabled = boolval($siteSetting->coupon_enabled ?? 0);
            $pointsRedeemed = floatval($request->input('points_redeemed', 0));
            $pointsEarned = 0;
            $clientObj = Client::find($clientId);

            // 1. Redeem points if requested
            if ($couponEnabled && $pointsRedeemed > 0 && $clientObj) {
                $pointRedeemRate = floatval($siteSetting->point_redeem_rate ?: 10);
                $redeemAmount = round($pointsRedeemed / $pointRedeemRate, 2);

                $currentBal = floatval($clientObj->points_balance ?? 0);
                $newBalAfterRedeem = max(0, $currentBal - $pointsRedeemed);

                ClientPointTransaction::create([
                    'client_id' => $clientId,
                    'invoice_id' => $invoice->id,
                    'type' => 'Redeem',
                    'points_in' => 0,
                    'points_out' => $pointsRedeemed,
                    'balance' => $newBalAfterRedeem,
                    'rate' => $pointRedeemRate,
                    'amount_equivalent' => $redeemAmount,
                    'description' => "Redeemed {$pointsRedeemed} points for Tk. {$redeemAmount} discount on Invoice #{$invoiceNo}",
                    'transaction_date' => date('Y-m-d'),
                    'status' => 'active',
                    'created_by' => auth()->id() ?? 1,
                    'created_ip' => $request->ip(),
                ]);

                $clientObj->points_balance = $newBalAfterRedeem;
                $clientObj->save();
            }

            // 2. Earn loyalty points on net cash/bill amount (excluding returned credit reused)
            $pointEarnableAmount = max(0, $totalAmount - $appliedReturnAmount);
            if ($couponEnabled && $clientObj && $pointEarnableAmount > 0 && $clientObj->mobile !== '00000000000') {
                $pointEarnRate = floatval($siteSetting->point_earn_rate ?: 1);
                $pointsEarned = round($pointEarnableAmount * $pointEarnRate);

                if ($pointsEarned > 0) {
                    $clientObj->refresh();
                    $currentBal = floatval($clientObj->points_balance ?? 0);
                    $newBalAfterEarn = $currentBal + $pointsEarned;
                    $equivEarnTk = round($pointsEarned / floatval($siteSetting->point_redeem_rate ?: 10), 2);

                    ClientPointTransaction::create([
                        'client_id' => $clientId,
                        'invoice_id' => $invoice->id,
                        'type' => 'Earn',
                        'points_in' => $pointsEarned,
                        'points_out' => 0,
                        'balance' => $newBalAfterEarn,
                        'rate' => $pointEarnRate,
                        'amount_equivalent' => $equivEarnTk,
                        'description' => "Earned {$pointsEarned} loyalty points from Invoice #{$invoiceNo}",
                        'transaction_date' => date('Y-m-d'),
                        'status' => 'active',
                        'created_by' => auth()->id() ?? 1,
                        'created_ip' => $request->ip(),
                    ]);

                    $clientObj->points_balance = $newBalAfterEarn;
                    $clientObj->save();
                }
            }

            DB::commit();

            // Load full payload for printing
            $fullInvoice = Invoice::with([
                'client',
                'return_adjustments.salesReturn:id,return_no,return_date,total_refund_amount',
                'details' => function($q) {
                    $q->with([
                        'item' => function($iq) {
                            $iq->with(['brand', 'series']);
                        },
                        'color:id,title',
                        'size:id,title'
                    ]);
                }
            ])->find($invoice->id);

            // Attach points info
            $fullInvoice->coupon_enabled = $couponEnabled;
            $fullInvoice->points_earned = $pointsEarned;
            $fullInvoice->points_redeemed = $pointsRedeemed;
            $fullInvoice->points_balance = $clientObj ? floatval($clientObj->points_balance) : 0;

            return response()->json([
                'success' => true,
                'message' => 'Sale completed successfully!',
                'invoice' => $fullInvoice,
            ]);

        } catch (Exception $ex) {
            DB::rollBack();
            return response()->json(['exception' => $ex->getMessage()], 422);
        }
    }

    public function return(Request $request)
    {
        return view('layouts.backend_app');
    }

    public function searchInvoicesForReturn(Request $request)
    {
        $term = trim($request->input('term'));
        if (empty($term)) {
            return response()->json([]);
        }

        $invoices = Invoice::where('status', 'active')
            ->where(function ($q) use ($term) {
                $q->where('invoice_no', 'like', "%{$term}%")
                  ->orWhereHas('client', function($cq) use ($term) {
                      $cq->where('mobile', 'like', "%{$term}%")
                         ->orWhere('name', 'like', "%{$term}%");
                  });
            })
            ->with([
                'client',
                'details' => function($q) {
                    $q->with('item:id,title,barcode', 'color:id,title', 'size:id,title');
                }
            ])
            ->latest()
            ->limit(10)
            ->get();

        // Calculate already returned quantities and remaining returnable for each item (from both StockTransaction and Wastage)
        foreach ($invoices as $invoice) {
            $invoice->invoice_due = max(0, round((float) $invoice->amount - (float) $invoice->paid_amount - (float) ($invoice->return_adjusted_amount ?? 0), 2));
            foreach ($invoice->details as $detail) {
                $clientReturnedQty = StockTransaction::where('reference_type', 'SalesReturn')
                    ->where('reference_id', (string)$invoice->id)
                    ->where('item_id', $detail->item_id)
                    ->where(function($q) use ($detail) {
                        if ($detail->color_id) {
                            $q->where('color_id', $detail->color_id);
                        } else {
                            $q->whereNull('color_id');
                        }
                    })
                    ->where(function($q) use ($detail) {
                        if ($detail->size_id) {
                            $q->where('size_id', $detail->size_id);
                        } else {
                            $q->whereNull('size_id');
                        }
                    })
                    ->where('status', 'active')
                    ->sum('qty_in');

                $wastageReturnedQty = WastageDetail::where('remarks', 'like', "POS Return Invoice ID: {$invoice->id}%")
                    ->where('item_id', $detail->item_id)
                    ->where(function($q) use ($detail) {
                        if ($detail->color_id) {
                            $q->where('color_id', $detail->color_id);
                        } else {
                            $q->whereNull('color_id');
                        }
                    })
                    ->where(function($q) use ($detail) {
                        if ($detail->size_id) {
                            $q->where('size_id', $detail->size_id);
                        } else {
                            $q->whereNull('size_id');
                        }
                    })
                    ->where('status', 'active')
                    ->sum('quantity');

                $returnedQty = floatval($clientReturnedQty) + floatval($wastageReturnedQty);

                $detail->already_returned_qty = floatval($returnedQty);
                $detail->remaining_returnable_qty = max(0, floatval($detail->qty) - floatval($returnedQty));
            }
        }

        return response()->json($invoices);
    }

    public function lookupReturnCredit(Request $request)
    {
        $term = trim($request->input('term') ?? $request->input('return_no') ?? '');
        if (empty($term)) {
            return response()->json(['matches' => [], 'return_credit' => null]);
        }

        $returns = SalesReturn::with(['client', 'invoice:id,invoice_no'])
            ->where('status', 'active')
            ->where('is_settled', 0)
            ->where(function ($q) use ($term) {
                $q->where('return_no', 'like', "%{$term}%")
                    ->orWhereHas('client', function ($cq) use ($term) {
                        $cq->where('mobile', 'like', "%{$term}%")
                            ->orWhere('name', 'like', "%{$term}%");
                    });
            })
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $matches = [];
        foreach ($returns as $sr) {
            $remaining = round((float) $sr->remaining_credit, 2);
            if ($remaining <= 0.01) {
                continue;
            }
            if ($sr->client) {
                $this->attachClientExtras($sr->client);
            }
            $matches[] = [
                'id'                  => $sr->id,
                'sales_return_id'     => $sr->id,
                'return_no'           => $sr->return_no,
                'return_date'         => $sr->return_date,
                'invoice_id'          => $sr->invoice_id,
                'invoice_no'          => $sr->invoice?->invoice_no,
                'client_id'           => $sr->client_id,
                'client'              => $sr->client,
                'total_refund_amount' => round((float) $sr->total_refund_amount, 2),
                'refunded_amount'     => round((float) $sr->refunded_amount, 2),
                'adjusted_amount'     => round((float) $sr->adjusted_amount, 2),
                'remaining_credit'    => $remaining,
                'settlement_type'     => $sr->settlement_type,
                'is_settled'          => (bool) $sr->is_settled,
            ];
        }

        $exact = collect($matches)->first(function ($m) use ($term) {
            return strcasecmp($m['return_no'], $term) === 0;
        }) ?? ($matches[0] ?? null);

        return response()->json([
            'return_credit' => $exact,
            'matches'       => $matches,
        ]);
    }

    public function processReturn(Request $request)
    {
        $request->validate([
            'invoice_id' => 'required|exists:invoices,id',
            'return_reason' => 'required|string|in:Client request,Wastage,Date Expaired',
            'settlement_type' => 'nullable|string|in:refund,credit,due_adjusted',
            'return_items' => 'required|array|min:1',
            'return_items.*.item_id' => 'required|exists:items,id',
            'return_items.*.qty' => 'required|numeric|min:0.01',
            'return_items.*.rate' => 'required|numeric|min:0',
            'payment_method' => 'nullable|string',
            'mbanking_type' => 'nullable|string',
            'trxid' => 'nullable|string',
            'note' => 'nullable|string',
        ]);

        try {
            DB::beginTransaction();

            $invoice = Invoice::with(['details.item', 'client'])->findOrFail($request->invoice_id);
            $returnReason = $request->input('return_reason', 'Client request');
            $returnItems = $request->return_items;
            $totalRefund = 0;
            $validatedItems = [];

            foreach ($returnItems as $item) {
                $qty = floatval($item['qty']);
                if ($qty <= 0) continue;

                $itemId = $item['item_id'];
                $colorId = !empty($item['color_id']) ? $item['color_id'] : null;
                $sizeId = !empty($item['size_id']) ? $item['size_id'] : null;
                $rate = floatval($item['rate']);

                // Find matching line in invoice details
                $matchingDetail = $invoice->details->first(function ($d) use ($itemId, $colorId, $sizeId) {
                    return $d->item_id == $itemId &&
                        (($colorId === null && empty($d->color_id)) || $d->color_id == $colorId) &&
                        (($sizeId === null && empty($d->size_id)) || $d->size_id == $sizeId);
                });

                if (!$matchingDetail) {
                    throw new Exception("পণ্যটি (Item ID: {$itemId}) এই ইনভয়েসের অন্তর্ভুক্ত নয়!");
                }

                // Check previously returned quantity in both stock_transactions and wastage_details for this invoice
                $clientReturned = StockTransaction::where('reference_type', 'SalesReturn')
                    ->where('reference_id', (string)$invoice->id)
                    ->where('item_id', $itemId)
                    ->where(function($q) use ($colorId) {
                        if ($colorId) {
                            $q->where('color_id', $colorId);
                        } else {
                            $q->whereNull('color_id');
                        }
                    })
                    ->where(function($q) use ($sizeId) {
                        if ($sizeId) {
                            $q->where('size_id', $sizeId);
                        } else {
                            $q->whereNull('size_id');
                        }
                    })
                    ->where('status', 'active')
                    ->sum('qty_in');

                $wastageReturned = WastageDetail::where('remarks', 'like', "POS Return Invoice ID: {$invoice->id}%")
                    ->where('item_id', $itemId)
                    ->where(function($q) use ($colorId) {
                        if ($colorId) {
                            $q->where('color_id', $colorId);
                        } else {
                            $q->whereNull('color_id');
                        }
                    })
                    ->where(function($q) use ($sizeId) {
                        if ($sizeId) {
                            $q->where('size_id', $sizeId);
                        } else {
                            $q->whereNull('size_id');
                        }
                    })
                    ->where('status', 'active')
                    ->sum('quantity');

                $alreadyReturned = floatval($clientReturned) + floatval($wastageReturned);
                $maxReturnable = max(0, floatval($matchingDetail->qty) - floatval($alreadyReturned));

                // 🛑 STRICT VALIDATION: Return qty cannot exceed purchased or remaining qty
                if ($qty > $maxReturnable) {
                    $itemTitle = $matchingDetail->item ? $matchingDetail->item->title : "Item #{$itemId}";
                    throw new Exception("ভুল পরিমাণ! '{$itemTitle}' পণ্যের ক্ষেত্রে ফেরতযোগ্য সর্বোচ্চ পরিমাণ হলো {$maxReturnable} (ইনভয়েসে বিক্রয়: {$matchingDetail->qty}, পূর্বের ফেরত: {$alreadyReturned})। আপনি দিয়েছেন: {$qty}।");
                }

                $itemRefund = $qty * $rate;
                $totalRefund += $itemRefund;

                $validatedItems[] = [
                    'matching_detail' => $matchingDetail,
                    'item_id' => $itemId,
                    'color_id' => $colorId,
                    'size_id' => $sizeId,
                    'qty' => $qty,
                    'rate' => $rate,
                    'item_refund' => $itemRefund,
                ];
            }

            if ($totalRefund <= 0 || empty($validatedItems)) {
                throw new Exception("ফেরত দেওয়ার জন্য কোনো বৈধ পণ্য বা পরিমাণ পাওয়া যায়নি।");
            }

            $adminUser = auth()->guard('admin')->user() ?? auth()->user();
            $adminId = $adminUser ? $adminUser->id : 1;
            $adminName = $adminUser ? ($adminUser->name ?? $adminUser->full_name ?? 'POS System') : 'POS System';
            $wastage = null;
            $wastageAuditNo = null;

            // Route 1: 'Client request' -> Direct store stock restoration
            if ($returnReason === 'Client request') {
                foreach ($validatedItems as $vItem) {
                    StockTransaction::create([
                        'item_id' => $vItem['item_id'],
                        'color_id' => $vItem['color_id'],
                        'size_id' => $vItem['size_id'],
                        'transaction_date' => date('Y-m-d'),
                        'transaction_type' => 'Adjustment',
                        'reference_type' => 'SalesReturn',
                        'reference_id' => (string)$invoice->id,
                        'qty_in' => $vItem['qty'],
                        'qty_out' => 0,
                        'status' => 'active',
                    ]);
                }
            } 
            // Route 2 & 3: 'Wastage' or 'Date Expaired' -> Record in Wastage module, do NOT add to store stock
            else {
                $wastageAuditNo = Wastage::generateAuditNumber();

                $totalWastageQty = array_sum(array_column($validatedItems, 'qty'));

                $wastage = Wastage::create([
                    'audit_number'      => $wastageAuditNo,
                    'audit_date'        => date('Y-m-d'),
                    'audited_by'        => $adminName,
                    'auditor_id'        => null,
                    'branch_id'         => $invoice->branch_id ?? 1,
                    'total_qty'         => $totalWastageQty,
                    'total_loss_amount' => $totalRefund,
                    'status'            => 'approved',
                    'note'              => "POS Return (Invoice #{$invoice->invoice_no} [ID:{$invoice->id}]) - Reason: {$returnReason}" . (!empty($request->note) ? " | Note: {$request->note}" : ''),
                    'approved_by'       => $adminId,
                    'approved_date'     => now(),
                    'created_by'        => $adminId,
                    'created_ip'        => $request->ip(),
                ]);

                foreach ($validatedItems as $vItem) {
                    $mDetail = $vItem['matching_detail'];
                    WastageDetail::create([
                        'wastage_id'   => $wastage->id,
                        'category_id'  => $mDetail->item?->category_id ?? null,
                        'item_id'      => $vItem['item_id'],
                        'color_id'     => $vItem['color_id'],
                        'size_id'      => $vItem['size_id'],
                        'unit_id'      => $mDetail->item?->unit_id ?? null,
                        'quantity'     => $vItem['qty'],
                        'unit_price'   => $vItem['rate'],
                        'total_amount' => $vItem['item_refund'],
                        'reason'       => $returnReason,
                        'expired_date' => ($returnReason === 'Date Expaired') ? date('Y-m-d') : null,
                        'serial_no'    => $mDetail->serial_no ?? null,
                        'remarks'      => "POS Return Invoice ID: {$invoice->id} (Invoice #{$invoice->invoice_no})" . (!empty($request->note) ? " - {$request->note}" : ''),
                        'status'       => 'active',
                    ]);
                }
            }

            // 1. Ensure Sales Return Account exists in Chart of Accounts
            $salesReturnAccount = Account::where('system_key_name', 'sales-return')->first();
            if (!$salesReturnAccount) {
                $incomeParent = Account::where('system_key_name', 'sales-revenue')->first();
                $parentId = $incomeParent ? $incomeParent->parent_id : 39;

                $salesReturnAccount = Account::create([
                    'parent_id'         => $parentId,
                    'account_code'      => 4150,
                    'account_name'      => 'Sales Return',
                    'account_type'      => 'Income',
                    'default_type'      => 'System',
                    'system_key_name'   => 'sales-return',
                    'balance_type'      => 'Debit',
                    'status'            => 'active',
                ]);
            }

            $settlementType = $request->input('settlement_type', 'refund');
            $paymentMethod = $request->input('payment_method', 'Cash');
            $returnNo = SalesReturn::generateReturnNo();
            $totalReturnQty = array_sum(array_column($validatedItems, 'qty'));

            // 2. Create SalesReturn record first so downstream references point to $salesReturn->id
            $salesReturn = SalesReturn::create([
                'return_no'           => $returnNo,
                'invoice_id'          => $invoice->id,
                'client_id'           => $invoice->client_id,
                'branch_id'           => $invoice->branch_id ?? 1,
                'return_date'         => date('Y-m-d'),
                'return_reason'       => $returnReason,
                'settlement_type'     => $settlementType,
                'note'                => $request->input('note', null),
                'payment_method'      => $settlementType === 'refund'
                    ? $paymentMethod
                    : ($settlementType === 'due_adjusted' ? 'Due Adjustment' : 'Return Credit'),
                'mbanking_type'       => $settlementType === 'refund' ? $request->input('mbanking_type', null) : null,
                'trxid'               => $settlementType === 'refund' ? $request->input('trxid', null) : null,
                'total_qty'           => $totalReturnQty,
                'total_refund_amount' => $totalRefund,
                'refunded_amount'     => $settlementType === 'refund' ? $totalRefund : 0,
                'adjusted_amount'     => 0,
                'is_settled'          => $settlementType === 'refund' ? 1 : 0,
                'payment_id'          => null,
                'wastage_id'          => $wastage ? $wastage->id : null,
                'created_by'          => $adminId,
                'status'              => 'active',
            ]);

            foreach ($validatedItems as $vItem) {
                $mDetail = $vItem['matching_detail'];
                SalesReturnDetail::create([
                    'sales_return_id'   => $salesReturn->id,
                    'invoice_detail_id' => $mDetail->id ?? null,
                    'item_id'           => $vItem['item_id'],
                    'category_id'       => $mDetail->item?->category_id ?? null,
                    'color_id'          => $vItem['color_id'],
                    'size_id'           => $vItem['size_id'],
                    'unit_id'           => $mDetail->item?->unit_id ?? null,
                    'qty'               => $vItem['qty'],
                    'rate'              => $vItem['rate'],
                    'refund_amount'     => $vItem['item_refund'],
                    'return_reason'     => $returnReason,
                    'serial_no'         => $mDetail->serial_no ?? null,
                    'note'              => $request->input('note', null),
                    'status'            => 'active',
                ]);
            }

            $payment = null;
            $absorbedAmount = 0;

            if ($settlementType === 'refund') {
                // Instant Cash/Bank Refund: Payment ('Pay') + Dr Sales Return / Cr Cash
                $fundAccount = null;
                if ($paymentMethod === 'Cash') {
                    $fundAccount = Account::where('system_key_name', 'Cash')
                        ->where('account_type', 'Asset')
                        ->first()
                        ?? Account::where('system_key_name', 'Cash')->first();
                } elseif ($paymentMethod === 'MobileBanking' || in_array($paymentMethod, ['bKash', 'Nagad', 'Rocket'])) {
                    $fundAccount = Account::where('system_key_name', 'MobileBanking')->first()
                        ?? Account::where('account_name', 'bKash/Nagad/Rocket')->first()
                        ?? Account::where('account_name', $paymentMethod)->first();
                } else {
                    $fundAccount = Account::where('account_name', $paymentMethod)->first()
                        ?? Account::where('system_key_name', $paymentMethod)->first();
                }
                $fundAccountId = $fundAccount ? $fundAccount->id : 1;

                $slipNo = Payment::getPaySlipNo();
                $payment = Payment::create([
                    'payslipno'       => $slipNo,
                    'payment_type'    => 'Pay',
                    'client_id'       => $invoice->client_id,
                    'payment_date'    => date('Y-m-d'),
                    'discount'        => 0,
                    'amount'          => $totalRefund,
                    'fund_account_id' => $fundAccountId,
                    'payment_method'  => $paymentMethod,
                    'mbanking_type'   => $request->input('mbanking_type', null),
                    'trxid'           => $request->input('trxid', null),
                    'account_name'    => 'Sales Return',
                    'status'          => 'active',
                ]);

                PaymentDetail::create([
                    'payment_id'     => $payment->id,
                    'reference_type' => 'SalesReturn',
                    'reference_id'   => $salesReturn->id,
                    'account_id'     => $salesReturnAccount->id,
                    'amount'         => $totalRefund,
                    'is_closed'      => 1,
                    'status'         => 'active',
                ]);

                $salesReturn->payment_id = $payment->id;
                $salesReturn->save();

                $this->createVoucherFromPayment($payment, $payment->id);
            } else {
                // Held Return Credit or Invoice Due Adjustment:
                // Journal Voucher: Dr Sales Return / Cr Accounts Receivable (Client)
                $this->createSalesReturnCreditVoucher($salesReturn);

                if ($settlementType === 'due_adjusted') {
                    $lockedInv = Invoice::lockForUpdate()->find($invoice->id);
                    $invDue = max(
                        0,
                        round(
                            (float) $lockedInv->amount
                            - $this->getRefPaidAmount('Invoice', $lockedInv->id)
                            - $this->getRefReturnAdjustedAmount($lockedInv->id),
                            2
                        )
                    );
                    $absorbedAmount = round(min($totalRefund, $invDue), 2);
                    if ($absorbedAmount > 0) {
                        SalesReturnAdjustment::create([
                            'sales_return_id' => $salesReturn->id,
                            'invoice_id'      => $lockedInv->id,
                            'payment_id'      => null,
                            'client_id'       => $invoice->client_id,
                            'adjusted_amount' => $absorbedAmount,
                            'adjustment_date' => date('Y-m-d'),
                            'note'            => "Adjusted against Invoice #{$lockedInv->invoice_no} due on return",
                            'created_by'      => $adminId,
                            'status'          => 'active',
                        ]);
                        $this->recalculateReference('Invoice', $lockedInv->id);
                    }

                    $salesReturn->settlement_type = ($absorbedAmount >= ($totalRefund - 0.01)) ? 'due_adjusted' : 'credit';
                    $salesReturn->save();
                    $salesReturn->recalculateSettlement();
                }
            }

            $salesReturn->refresh();

            DB::commit();

            if ($settlementType === 'credit') {
                $statusMsg = ($returnReason === 'Client request' ? 'পণ্য স্টকে যুক্ত হয়েছে এবং ' : "ওয়েস্টেজ অডিট (#{$wastageAuditNo}) এন্ট্রি হয়েছে এবং ")
                    . "রিটার্ন ক্রেডিট ({$returnNo}: ৳ " . number_format($totalRefund, 2) . ") নতুন ইনভয়েসে এডজাস্ট করার জন্য সংরক্ষিত হয়েছে।";
            } elseif ($settlementType === 'due_adjusted') {
                $remText = $salesReturn->remaining_credit > 0.01
                    ? " অবশিষ্ট ৳ " . number_format($salesReturn->remaining_credit, 2) . " ক্রেডিট হিসেবে আছে।"
                    : "";
                $statusMsg = "ইনভয়েসের বকেয়া থেকে ৳ " . number_format($absorbedAmount, 2) . " সমন্বয় করা হয়েছে।" . $remText;
            } else {
                $statusMsg = ($returnReason === 'Client request')
                    ? 'পণ্য স্টকে সফলভাবে যুক্ত হয়েছে এবং পেমেন্ট রেকর্ড সম্পন্ন হয়েছে।'
                    : "পণ্য ওয়েস্টেজ মডিউলে (Audit #{$wastageAuditNo}) এন্ট্রি হয়েছে এবং পেমেন্ট রেকর্ড সম্পন্ন হয়েছে।";
            }

            return response()->json([
                'success'          => true,
                'message'          => "Sales return processed successfully ({$returnReason})! {$statusMsg}",
                'return_no'        => $returnNo,
                'sales_return_id'  => $salesReturn->id,
                'refund_amount'    => $totalRefund,
                'settlement_type'  => $salesReturn->settlement_type,
                'absorbed_amount'  => $absorbedAmount,
                'remaining_credit' => round((float) $salesReturn->remaining_credit, 2),
                'payment_id'       => $payment?->id,
                'payslipno'        => $payment?->payslipno,
                'wastage_audit_no' => $wastageAuditNo,
                'return_reason'    => $returnReason,
                'note'             => $salesReturn->note,
            ]);

        } catch (Exception $ex) {
            DB::rollBack();
            return response()->json(['exception' => $ex->getMessage()], 422);
        }
    }

    public function convertPoints(Request $request)
    {
        $request->validate([
            'client_id' => 'required|exists:clients,id',
            'points' => 'required|numeric|min:1',
        ]);

        $siteSetting = SiteSetting::first();
        if (!$siteSetting || !$siteSetting->coupon_enabled) {
            return response()->json(['message' => 'Coupon & Points System is not enabled in settings.'], 422);
        }

        $client = Client::findOrFail($request->client_id);
        $points = floatval($request->points);

        if ($client->points_balance < $points) {
            return response()->json(['message' => 'Insufficient points balance.'], 422);
        }

        $minPoints = intval($siteSetting->min_points_to_redeem ?? 10);
        if ($points < $minPoints) {
            return response()->json(['message' => "Minimum {$minPoints} points required to convert."], 422);
        }

        $rate = floatval($siteSetting->point_redeem_rate ?: 10);
        $amountTk = round($points / $rate, 2);

        DB::beginTransaction();
        try {
            $newBal = max(0, $client->points_balance - $points);
            $client->points_balance = $newBal;
            $client->save();

            ClientPointTransaction::create([
                'client_id' => $client->id,
                'type' => 'Convert_To_Cash',
                'points_in' => 0,
                'points_out' => $points,
                'balance' => $newBal,
                'rate' => $rate,
                'amount_equivalent' => $amountTk,
                'description' => "Converted {$points} loyalty points to Tk. {$amountTk} cash",
                'transaction_date' => date('Y-m-d'),
                'status' => 'active',
                'created_by' => auth()->id() ?? 1,
                'created_ip' => $request->ip(),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Successfully converted {$points} points to Tk. {$amountTk}!",
                'points_balance' => $newBal,
                'amount_tk' => $amountTk,
            ]);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Handle Label Printing view and AJAX items search for barcodes
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function labelprint(Request $request)
    {
        if ($request->format() == 'html' || (!$request->ajax() && !$request->wantsJson() && !$request->has('term') && !$request->has('allData') && !$request->has('from_barcode') && !$request->has('date_filter'))) {
            return view('admin.layouts.admin_app');
        }

        $query = Item::where('status', 'active');

        // Keyword Search (Barcode or Title)
        if ($request->filled('term')) {
            $term = trim($request->term);
            $query->where(function ($q) use ($term) {
                $q->where('barcode', 'like', "%{$term}%")
                  ->orWhere('title', 'like', "%{$term}%");
            });
        }

        // Category Filter
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        // Barcode Range Filter (From Barcode - To Barcode)
        if ($request->filled('from_barcode') && $request->filled('to_barcode')) {
            $fromBarcode = trim($request->from_barcode);
            $toBarcode = trim($request->to_barcode);
            if (is_numeric($fromBarcode) && is_numeric($toBarcode)) {
                $fromNum = (int)$fromBarcode;
                $toNum = (int)$toBarcode;
                if ($fromNum > $toNum) {
                    $tmp = $fromNum;
                    $fromNum = $toNum;
                    $toNum = $tmp;
                }
                $query->whereRaw("CAST(barcode AS UNSIGNED) BETWEEN ? AND ?", [$fromNum, $toNum]);
            } else {
                $query->whereBetween('barcode', [$fromBarcode, $toBarcode]);
            }
        } elseif ($request->filled('from_barcode')) {
            $fromBarcode = trim($request->from_barcode);
            if (is_numeric($fromBarcode)) {
                $query->whereRaw("CAST(barcode AS UNSIGNED) >= ?", [(int)$fromBarcode]);
            } else {
                $query->where('barcode', '>=', $fromBarcode);
            }
        } elseif ($request->filled('to_barcode')) {
            $toBarcode = trim($request->to_barcode);
            if (is_numeric($toBarcode)) {
                $query->whereRaw("CAST(barcode AS UNSIGNED) <= ?", [(int)$toBarcode]);
            } else {
                $query->where('barcode', '<=', $toBarcode);
            }
        }

        // New Items / Date Filter Preset
        if ($request->filled('date_filter')) {
            $dateFilter = $request->date_filter;
            if ($dateFilter === 'today') {
                $query->whereDate('created_at', now()->toDateString());
            } elseif ($dateFilter === 'yesterday') {
                $query->whereDate('created_at', now()->subDay()->toDateString());
            } elseif ($dateFilter === 'this_week' || $dateFilter === 'last_7_days') {
                $query->whereDate('created_at', '>=', now()->subDays(7)->toDateString());
            } elseif ($dateFilter === 'this_month' || $dateFilter === 'last_30_days') {
                $query->whereDate('created_at', '>=', now()->subDays(30)->toDateString());
            }
        }

        // Custom Date Range
        if ($request->filled('from_date') && $request->filled('to_date')) {
            $fromDate = vue_to_server_date($request->from_date);
            $toDate = vue_to_server_date($request->to_date);
            if ($fromDate && $toDate) {
                $query->whereDate('created_at', '>=', $fromDate)
                      ->whereDate('created_at', '<=', $toDate);
            }
        } elseif ($request->filled('from_date')) {
            $fromDate = vue_to_server_date($request->from_date);
            if ($fromDate) {
                $query->whereDate('created_at', '>=', $fromDate);
            }
        } elseif ($request->filled('to_date')) {
            $toDate = vue_to_server_date($request->to_date);
            if ($toDate) {
                $query->whereDate('created_at', '<=', $toDate);
            }
        }

        // Has Barcode Filter
        if ($request->filled('has_barcode')) {
            if ($request->has_barcode === 'yes') {
                $query->whereNotNull('barcode')->where('barcode', '!=', '');
            } elseif ($request->has_barcode === 'no') {
                $query->where(function ($q) {
                    $q->whereNull('barcode')->orWhere('barcode', '');
                });
            }
        }

        // Price Filter
        if ($request->filled('min_price') && is_numeric($request->min_price)) {
            $query->where('opening_rate', '>=', $request->min_price);
        }
        if ($request->filled('max_price') && is_numeric($request->max_price)) {
            $query->where('opening_rate', '<=', $request->max_price);
        }

        // Limit handling:
        // - If searching keyword (term): limit to 20 for instant search dropdown (<20ms).
        // - If modal browse inventory: default to 100 or user provided limit.
        if ($request->filled('limit') && is_numeric($request->limit)) {
            $query->limit((int)$request->limit);
        } elseif ($request->filled('term') && !$request->has('allData')) {
            $query->limit(20);
        } elseif ($request->has('allData') && !$request->has('full_inventory')) {
            $query->limit(100);
        }

        $items = $query->with([
            'category:id,title',
            'unit:id,title',
            'itemPrices.color:id,title',
            'itemPrices.size:id,title',
        ])->latest('created_at')->get();

        return response()->json($items);
    }

    /**
     * Calculate expiry date from sale date and warranty period string.
     */
    public function calculateExpiryDate($saleDateStr, $warrantyPeriodStr)
    {
        if (empty($warrantyPeriodStr)) return null;

        try {
            $saleDate = \Carbon\Carbon::parse($saleDateStr);
            $period = strtolower(trim($warrantyPeriodStr));

            if (str_contains($period, 'lifetime')) {
                return $saleDate->copy()->addYears(50)->format('Y-m-d');
            }

            preg_match('/(\d+)\s*(year|yr|month|mon|day|d)/i', $period, $matches);

            if (!empty($matches)) {
                $amount = intval($matches[1]);
                $unit = strtolower($matches[2]);

                if (str_starts_with($unit, 'y')) {
                    return $saleDate->copy()->addYears($amount)->format('Y-m-d');
                } elseif (str_starts_with($unit, 'm')) {
                    return $saleDate->copy()->addMonths($amount)->format('Y-m-d');
                } elseif (str_starts_with($unit, 'd')) {
                    return $saleDate->copy()->addDays($amount)->format('Y-m-d');
                }
            }

            // Fallback: check plain words
            if (str_contains($period, 'year')) {
                return $saleDate->copy()->addYear()->format('Y-m-d');
            } elseif (str_contains($period, 'month')) {
                return $saleDate->copy()->addMonth()->format('Y-m-d');
            } elseif (str_contains($period, 'week')) {
                return $saleDate->copy()->addWeek()->format('Y-m-d');
            }

            return $saleDate->copy()->addYear()->format('Y-m-d');
        } catch (\Exception $e) {
            return null;
        }
    }
}
