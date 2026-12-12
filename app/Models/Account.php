<?php

/**
 * @Quill Information Technology
 */

namespace App\Models;

use App\Models\Base\BaseModel;
use Illuminate\Support\Facades\DB;

class Account extends BaseModel
{
    protected $table = 'accounts';
    protected $guarded = ['id'];
    protected $logName = "Account";

    protected $appends = ['name'];

    public function getNameAttribute()
    {
        if (!array_key_exists('account_name', $this->attributes) && array_key_exists('name', $this->attributes)) {
            return $this->attributes['name'];
        }
        $code = trim($this->attributes['account_code'] ?? '');
        $name = $this->attributes['account_name'] ?? '';
        return $code !== '' ? "{$code} - {$name}" : $name;
    }

    public function parent()
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    public static function generateAccountCode()
    {
        $account_code = 111;
        $last_account = Account::latest('id')->first(['id', 'account_code']);
        if ($last_account && !empty($last_account->account_code)) {
            if (is_numeric($last_account->account_code)) {
                $account_code = intval($last_account->account_code) + 1;
            } elseif (preg_match('/^(.*?)(\d+)$/', $last_account->account_code, $matches)) {
                $prefix = $matches[1];
                $num = intval($matches[2]) + 1;
                $account_code = $prefix . str_pad($num, strlen($matches[2]), '0', STR_PAD_LEFT);
            }
        }
        return $account_code;
    }

    /*
        $data = [
            'name'           => 'Rahim',
            'clientid'       => 111,
            'reference_type' => 'client|employee',
            'reference_id'   => 15,
            'account_type'   => 'asset|liability',
            'parent_id'      => 3
        ];
    */
    public static function createPersonAccount(array $data)
    {

        return DB::transaction(function () use ($data) {

            $accountCode = self::generateAccountCode();

            return self::create([
                'account_code'          => $accountCode,
                'account_name'          => ucfirst($data['entityid']) . ' - ' . $data['name'],
                'account_type'          => $data['account_type'],
                'parent_id'             => $data['parent_id'],
                'reference_type'        => $data['reference_type'],
                'reference_id'          => $data['reference_id'],
                'opening_balance'       => 0,
                'opening_balance_type'  => 'Debit',
                'status'                => 1,
            ]);
        });
    }

    public static function updatePersonAccount(string $refType, int $refId, int $accid, string $accountName): bool
    {
        $account = Account::where('reference_type', $refType)
            ->where('reference_id', $refId)
            ->lockForUpdate()
            ->first();

        if (! $account) {
            return false; // or throw exception
        }

        // if (! in_array($account->type, ['asset', 'liability'])) {
        //     throw new LogicException('Invalid account type for person');
        // }

        $accountName = ucfirst($accid) . ' - ' . $accountName;

        return $account->update([
            'account_name' => $accountName
        ]);
    }
}
