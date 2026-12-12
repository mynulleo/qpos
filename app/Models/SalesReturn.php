<?php

namespace App\Models;

use App\Models\Base\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesReturn extends BaseModel
{
    use SoftDeletes;

    protected $guarded = ['id'];
    protected $logName = "SalesReturn";

    /**
     * Generate unique Return Number (e.g. RET-20260911-0001)
     */
    public static function generateReturnNo()
    {
        $today = date('Ymd');
        $prefix = "RET-{$today}-";
        $latest = self::withTrashed()
            ->where('return_no', 'like', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        if ($latest && preg_match('/-(\d+)$/', $latest->return_no, $matches)) {
            $seq = intval($matches[1]) + 1;
        } else {
            $seq = 1;
        }

        return $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class, 'invoice_id', 'id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id', 'id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'id');
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class, 'payment_id', 'id');
    }

    public function wastage()
    {
        return $this->belongsTo(Wastage::class, 'wastage_id', 'id');
    }

    public function creator()
    {
        return $this->belongsTo(Admin::class, 'created_by', 'id');
    }

    public function details()
    {
        return $this->hasMany(SalesReturnDetail::class, 'sales_return_id', 'id');
    }

    public function adjustments()
    {
        return $this->hasMany(SalesReturnAdjustment::class, 'sales_return_id', 'id');
    }

    protected $appends = ['remaining_credit'];

    public function getRemainingCreditAttribute(): float
    {
        $total = floatval($this->total_refund_amount ?? 0);
        $refunded = floatval($this->refunded_amount ?? 0);
        $adjusted = floatval($this->adjusted_amount ?? 0);
        return max(0, round($total - $refunded - $adjusted, 2));
    }

    public function recalculateSettlement(): void
    {
        $refunded = floatval(
            PaymentDetail::where('reference_type', 'SalesReturn')
                ->where(function ($q) {
                    $q->where('reference_id', $this->id);
                    if (!empty($this->payment_id)) {
                        $q->orWhere('payment_id', $this->payment_id);
                    }
                })
                ->whereNull('deleted_at')
                ->whereHas('payment', function ($q) {
                    $q->whereNull('deleted_at')->where('payment_type', 'Pay');
                })
                ->sum('amount')
        );

        $adjusted = floatval(
            SalesReturnAdjustment::where('sales_return_id', $this->id)
                ->whereNull('deleted_at')
                ->sum('adjusted_amount')
        );

        $total = floatval($this->total_refund_amount ?? 0);
        $settled = ($total <= 0) || (($refunded + $adjusted) >= ($total - 0.01));

        $this->update([
            'refunded_amount' => round($refunded, 2),
            'adjusted_amount' => round($adjusted, 2),
            'is_settled'      => $settled ? 1 : 0,
        ]);
    }
}
