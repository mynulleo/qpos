<?php

/**
 * @Quill Information Technology
 */

namespace App\Http\Controllers\Admin;

use Exception;
use App\Models\Client;
use App\Models\Workorder;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SalesReturn;
use App\Models\ClientPointTransaction;
use App\Models\WarrantyClaim;
use App\Models\Quotation;
use App\Models\System\SiteSetting;
use App\Traits\ClientTrait;
use Illuminate\Http\Request;
use App\Http\Resources\Resource;
use App\Http\Controllers\Base\BaseController;

class ClientController extends BaseController
{
    use ClientTrait;
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query  = Client::with(['area:id,area_name', 'district:id,district_name'])->latest();

        if (!empty($request->district_id)) {
            $query->where('district_id', $request->district_id);
        }

        if (!empty($request->area_id)) {
            $query->where('area_id', $request->area_id);
        }

        if (!empty($request->customer_type)) {
            $query->where('customer_type', $request->customer_type);
        }

        if (!empty($request->status)) {
            $query->where('status', $request->status);
        }

        if (!empty($request->value)) {
            if (!empty($request->field_name) && $request->field_name !== 'default') {
                $query->whereLike($request->field_name, $request->value);
            } else {
                $val = trim($request->value);
                $query->where(function ($q) use ($val) {
                    $q->where('name', 'like', "%{$val}%")
                        ->orWhere('clientid', 'like', "%{$val}%")
                        ->orWhere('org_name', 'like', "%{$val}%")
                        ->orWhere('mobile', 'like', "%{$val}%")
                        ->orWhere('email', 'like', "%{$val}%")
                        ->orWhere('address', 'like', "%{$val}%");
                });
            }
        }

        if (!empty($request->from_reg_date) && empty($request->to_reg_date)) {
            $fromdate = vue_to_server_date($request->from_reg_date);
            $query->whereDate('reg_date', '>=', $fromdate);
        }

        if (empty($request->from_reg_date) && !empty($request->to_reg_date)) {
            $todate = vue_to_server_date($request->to_reg_date);
            $query->whereDate('reg_date', '<=', $todate);
        }

        if (!empty($request->from_reg_date) && !empty($request->to_reg_date)) {
            $fromdate = vue_to_server_date($request->from_reg_date);
            $todate = vue_to_server_date($request->to_reg_date);
            $query->whereBetween('reg_date', [$fromdate, $todate]);
        }

        if ($request->allData) {
            return $query->get();
        } else {
            $summaryQuery = clone $query;
            $total_clients = (clone $summaryQuery)->count();
            $active_clients = (clone $summaryQuery)->where('status', 'active')->count();
            $deactive_clients = (clone $summaryQuery)->where('status', 'deactive')->count();
            $retail_clients = (clone $summaryQuery)->where(function ($q) {
                $q->where('customer_type', 'retail')->orWhereNull('customer_type')->orWhere('customer_type', '');
            })->count();
            $wholesale_clients = (clone $summaryQuery)->where('customer_type', 'wholesale')->count();
            $total_due = (float)(clone $summaryQuery)->sum('previous_due');

            $summary = [
                'total_clients' => $total_clients,
                'active_clients' => $active_clients,
                'deactive_clients' => $deactive_clients,
                'retail_clients' => $retail_clients,
                'wholesale_clients' => $wholesale_clients,
                'total_due' => $total_due,
            ];

            $datas = $query->paginate($request->pagination ?? 10);
            $resource = new Resource($datas);
            $resource->additional(['summary' => $summary]);
            return $resource;
        }
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('layouts.backend_app');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if ($this->validateCheck($request)) {
            try {
                $data = $request->all();
                // push the insert text
                if (empty($data['clientid'])) {
                    $data['clientid'] = Client::generateClientID();
                }

                $data['reg_date'] = vue_to_server_date($data['reg_date']);

                $res = Client::create($data);

                return $this->responseReturn("create", $res);
            } catch (Exception $ex) {
                return response()->json(['exception' => $ex->errorInfo ?? $ex->getMessage()], 422);
            }
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Client  $client
     * @return \Illuminate\Http\Response
     */
    public function show(Request $request, $id)
    {
        if ($request->format() == 'html') {
            return view('layouts.backend_app');
        }
        $client = Client::with(
            [
                'area:id,area_name',
                'bank:id,bank_name',
                'district:id,district_name',
            ]
        )->findOrFail($id);

        // Invoices list (recent first)
        $invoices = Invoice::where('client_id', $id)
            ->latest('id')
            ->get(['id', 'invoice_no', 'invoice_date', 'original_amount', 'amount', 'paid_amount', 'discount', 'coupon_discount', 'earned_points', 'redeemed_points', 'vat', 'is_closed', 'status', 'created_at']);

        // Payments list
        $payments = Payment::where('client_id', $id)
            ->with(['fund_account:id,account_name', 'bank:id,bank_name'])
            ->latest('id')
            ->get(['id', 'payslipno', 'payment_type', 'payment_date', 'amount', 'discount', 'fund_account_id', 'bank_id', 'payment_method', 'mbanking_type', 'trxid', 'status', 'created_at']);

        // Sales Returns list
        $salesReturns = SalesReturn::where('client_id', $id)
            ->with(['invoice:id,invoice_no', 'branch:id,branch_name'])
            ->latest('id')
            ->get();

        // Loyalty Points Transactions
        $pointTransactions = ClientPointTransaction::where('client_id', $id)
            ->with(['invoice:id,invoice_no', 'creator:id,full_name'])
            ->latest('id')
            ->get();

        // Warranty Claims
        $warrantyClaims = WarrantyClaim::where('client_id', $id)
            ->with(['item:id,title,barcode', 'invoice:id,invoice_no'])
            ->latest('id')
            ->get();

        // Quotations
        $quotations = Quotation::where('client_id', $id)
            ->with(['branch:id,branch_name'])
            ->latest('id')
            ->get(['id', 'branch_id', 'quotation_no', 'quotation_date', 'validity_date', 'subject', 'total_amount', 'status', 'created_at']);

        // Loyalty point redeem rate from site settings
        $siteSetting = SiteSetting::first();
        $redeemRate = (float)($siteSetting->point_redeem_rate ?? 10);
        if ($redeemRate <= 0) {
            $redeemRate = 10;
        }

        // Calculate aggregated metrics
        $totalPurchase = (float)$invoices->sum('amount');
        $totalPaid = (float)$invoices->sum('paid_amount');
        $totalReturnAdjusted = (float)$invoices->sum(function ($inv) {
            return (float)($inv->return_adjusted_amount ?? 0);
        });
        $totalInvoiceDue = (float)$invoices->sum(function ($inv) {
            $settled = (float)$inv->paid_amount + (float)($inv->return_adjusted_amount ?? 0);
            return max(0, (float)$inv->amount - $settled);
        });
        $previousDue = (float)($client->previous_due ?? 0);
        $totalDue = $totalInvoiceDue + $previousDue;

        $totalReturnsCount = $salesReturns->count();
        $totalReturnAmount = (float)$salesReturns->sum('total_refund_amount');
        $availableReturnCredit = (float)$salesReturns->where('is_settled', 0)->sum(function ($sr) {
            return max(0, (float)($sr->remaining_credit ?? 0));
        });

        $pointsBalance = (float)($client->points_balance ?? 0);
        $pointsCashValue = round($pointsBalance / $redeemRate, 2);
        $totalPointsEarned = (float)$pointTransactions->where('type', 'Earn')->sum('points_in');
        $totalPointsRedeemed = (float)$pointTransactions->where('type', 'Redeem')->sum('points_out');

        $summary = [
            'total_purchase' => $totalPurchase,
            'total_paid' => $totalPaid,
            'total_return_adjusted' => $totalReturnAdjusted,
            'total_due' => $totalDue,
            'invoice_due' => $totalInvoiceDue,
            'previous_due' => $previousDue,
            'due_limit' => (float)($client->due_limit ?? 0),
            'total_invoices' => $invoices->count(),
            'paid_invoices_count' => $invoices->where('is_closed', 1)->count(),
            'due_invoices_count' => $invoices->where('is_closed', 0)->count(),
            'total_payments_count' => $payments->count(),
            'total_payments_amount' => (float)$payments->sum('amount'),
            'total_returns' => $totalReturnsCount,
            'total_return_amount' => $totalReturnAmount,
            'available_return_credit' => round($availableReturnCredit, 2),
            'points_balance' => $pointsBalance,
            'points_redeem_rate' => $redeemRate,
            'points_cash_value' => $pointsCashValue,
            'total_points_earned' => $totalPointsEarned,
            'total_points_redeemed' => $totalPointsRedeemed,
            'total_warranty_claims' => $warrantyClaims->count(),
            'total_quotations' => $quotations->count(),
            'total_quotations_amount' => (float)$quotations->sum('total_amount'),
        ];

        $res = $client->toArray();
        $res['summary'] = $summary;
        $res['invoices'] = $invoices;
        $res['payments'] = $payments;
        $res['sales_returns'] = $salesReturns;
        $res['point_transactions'] = $pointTransactions;
        $res['warranty_claims'] = $warrantyClaims;
        $res['quotations'] = $quotations;

        return response()->json($res);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Client  $client
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        return view('layouts.backend_app');
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Client  $client
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $client = Client::find($id);
        if ($this->validateCheck($request, $client->id)) {
            try {
                $old_pre_due = $client->previous_due;
                $data = $request->all();

                $oldclientname = $client->name;
                $data['reg_date'] = vue_to_server_date($data['reg_date']);
                // push the update text
                $client->fill($data)->save();

                return $this->responseReturn("update", $client);
            } catch (Exception $ex) {
                return response()->json(['exception' => $ex->errorInfo ?? $ex->getMessage()], 422);
            }
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Client  $client
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $client = Client::find($id);
        // delete
        $res = $client->delete();
        return $this->responseReturn("delete", $res);
    }

    public function getClients()
    {
        $query = Client::where('status', 'active');

        $data = $query->get(['id', 'name', 'org_name', 'clientid', 'mobile'])->map(function ($client) {
            $displayName = !empty($client->name) ? $client->name : (!empty($client->org_name) ? $client->org_name : 'Client #' . $client->id);
            return [
                'id'        => $client->id,
                'name'      => $displayName,
                'org_name'  => $displayName,
                'clientid'  => $client->clientid,
                'mobile'    => $client->mobile,
            ];
        });
        return $data;
    }

    /**
     * Validate form field.
     *
     * @return \Illuminate\Http\Response
     */
    public function validateCheck($request, $id = null)
    {
        return true;
        return $request->validate([
            'org_name' => 'required|string',
        ], [
            //ex: 'name' => "This name is required" (custom message)
        ]);
    }

    public function getClientInfo(Request $request)
    {
        $clientid  = $request->query('client_id');   // primary key id

        if (!$clientid) {
            return response()->json([
                'message' => 'clientid or client_id is required'
            ], 422);
        }

        $client = Client::find($clientid);

        if (!$client) {
            return response()->json([
                'message' => 'Client not found'
            ], 404);
        }

        $workorders = Workorder::query()
            ->select('id', 'order_date', 'order_no', 'uno_no', 'amount', 'due_amount', 'currency_id', 'currency_rate')
            ->withSum('workorder_details as quantity', 'ordered_qty')
            ->where('status', 'active')
            ->where('due_amount', '>', 0)
            ->where('is_closed', 0)
            ->get();

        $data = [
            'clientinfo' => $client,
            'workorders' => $workorders
        ];

        return response()->json($data);
    }

    public function getClientByID($id = null)
    {
        if (!is_numeric($id) || (int) $id <= 0) {
            return response()->json(null);
        }

        $client = Client::with(
            [
                'area:id,area_name'
            ]
        )->where('id', (int) $id)->first();

        return $client ? $client->toArray() : response()->json(null);
    }
}
