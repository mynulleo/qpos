<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Defensive schema checks for older tenant databases
        if (Schema::hasTable('items')) {
            Schema::table('items', function (Blueprint $table) {
                if (!Schema::hasColumn('items', 'sku')) {
                    $table->string('sku', 191)->nullable()->after('barcode');
                }
                if (!Schema::hasColumn('items', 'retail_price')) {
                    $table->decimal('retail_price', 15, 2)->nullable()->default(0.00);
                }
                if (!Schema::hasColumn('items', 'wholesale_price')) {
                    $table->decimal('wholesale_price', 15, 2)->nullable()->default(0.00);
                }
            });
        }

        if (Schema::hasTable('item_prices')) {
            Schema::table('item_prices', function (Blueprint $table) {
                if (!Schema::hasColumn('item_prices', 'retail_price')) {
                    $table->decimal('retail_price', 15, 2)->nullable()->default(0.00);
                }
                if (!Schema::hasColumn('item_prices', 'wholesale_price')) {
                    $table->decimal('wholesale_price', 15, 2)->nullable()->default(0.00);
                }
            });
        }

        // 2. Sync Sidebar Menu: "Item & Price Import" under "Stock & Inventory"
        if (Schema::hasTable('menus')) {
            $inventoryParentId = DB::table('menus')
                ->whereNull('parent_id')
                ->where(function ($q) {
                    $q->where('menu_name', 'Stock & Inventory')
                        ->orWhere('menu_name', 'like', '%Inventory%');
                })
                ->value('id');

            if (!$inventoryParentId) {
                $inventoryParentId = DB::table('menus')
                    ->where('route_name', 'item.index')
                    ->value('parent_id');
            }

            $existingImportMenu = DB::table('menus')
                ->where('route_name', 'bulkdataimport.item')
                ->first();

            if ($existingImportMenu) {
                DB::table('menus')
                    ->where('id', $existingImportMenu->id)
                    ->update([
                        'menu_name'  => 'Item & Price Import',
                        'icon'       => "<i class='fas fa-file-import'></i>",
                        'status'     => 'active',
                        'updated_at' => now(),
                    ]);
            } elseif ($inventoryParentId) {
                DB::table('menus')->insert([
                    'parent_id'     => $inventoryParentId,
                    'menu_name'     => 'Item & Price Import',
                    'module_name'   => null,
                    'icon'          => "<i class='fas fa-file-import'></i>",
                    'route_name'    => 'bulkdataimport.item',
                    'params'        => null,
                    'sorting'       => 2,
                    'show_dasboard' => 0,
                    'show_profile'  => 0,
                    'status'        => 'active',
                    'created_at'    => now(),
                    'updated_at'    => now(),
                ]);
            }
        }

        // 3. Sync Permissions & Role Permissions
        if (Schema::hasTable('permissions') && Schema::hasTable('role_permissions')) {
            // 3a. BulkDataImportController permissions
            $bulkParentId = $this->ensureControllerParent('BulkDataImportController');
            $bulkPermIds = [
                $this->ensurePermission($bulkParentId, 'item', 'bulkdataimport.item'),
                $this->ensurePermission($bulkParentId, 'itemimport', 'bulkdataimport.itemimport'),
                $this->ensurePermission($bulkParentId, 'itemSampleCsv', 'bulkdataimport.itemSampleCsv'),
                $this->ensurePermission($bulkParentId, 'downloadItemSampleCsv', 'bulkdataimport.downloadItemSampleCsv'),
                $this->ensurePermission($bulkParentId, 'exportItemsCsv', 'bulkdataimport.exportItemsCsv'),
            ];

            // Grant Bulk Item Import permissions to System Admin roles (1,2) and any role that has 'item.index'
            $itemIndexPermId = DB::table('permissions')->where('route', 'item.index')->value('id');
            $rolesWithItemAccess = [1, 2];
            if ($itemIndexPermId) {
                $itemRoleIds = DB::table('role_permissions')
                    ->where('permission_id', $itemIndexPermId)
                    ->pluck('role_id')
                    ->toArray();
                $rolesWithItemAccess = array_values(array_unique(array_merge($rolesWithItemAccess, $itemRoleIds)));
            }
            $this->assignPermissionsToRoles($rolesWithItemAccess, $bulkPermIds);

            // 3b. PaymentController Return Credit endpoints permissions
            $paymentParentId = $this->ensureControllerParent('PaymentController');
            $paymentExtraPermIds = [
                $this->ensurePermission($paymentParentId, 'clientReturnCredits', 'Payment.clientReturnCredits'),
                $this->ensurePermission($paymentParentId, 'getReturnAdjustments', 'Payment.getReturnAdjustments'),
            ];

            $paymentIndexPermId = DB::table('permissions')->where('route', 'payment.index')->value('id');
            $rolesWithPaymentAccess = [1, 2];
            if ($paymentIndexPermId) {
                $payRoleIds = DB::table('role_permissions')
                    ->where('permission_id', $paymentIndexPermId)
                    ->pluck('role_id')
                    ->toArray();
                $rolesWithPaymentAccess = array_values(array_unique(array_merge($rolesWithPaymentAccess, $payRoleIds)));
            }
            $this->assignPermissionsToRoles($rolesWithPaymentAccess, $paymentExtraPermIds);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('menus')) {
            DB::table('menus')
                ->where('route_name', 'bulkdataimport.item')
                ->where('menu_name', 'Item & Price Import')
                ->update(['menu_name' => 'Item Import', 'updated_at' => now()]);
        }

        if (Schema::hasTable('permissions') && Schema::hasTable('role_permissions')) {
            $addedRoutes = [
                'bulkdataimport.itemSampleCsv',
                'bulkdataimport.exportItemsCsv',
                'Payment.clientReturnCredits',
                'Payment.getReturnAdjustments',
            ];
            $permIds = DB::table('permissions')->whereIn('route', $addedRoutes)->pluck('id')->toArray();
            if (!empty($permIds)) {
                DB::table('role_permissions')->whereIn('permission_id', $permIds)->delete();
                DB::table('permissions')->whereIn('id', $permIds)->delete();
            }
        }
    }

    private function ensureControllerParent(string $controllerName): int
    {
        $existingId = DB::table('permissions')
            ->whereNull('parent_id')
            ->where('name', $controllerName)
            ->value('id');

        if ($existingId) {
            return (int) $existingId;
        }

        return (int) DB::table('permissions')->insertGetId([
            'name'      => $controllerName,
            'route'     => null,
            'parent_id' => null,
        ]);
    }

    private function ensurePermission(int $parentId, string $name, string $route): int
    {
        $existingId = DB::table('permissions')
            ->where('route', $route)
            ->value('id');

        if ($existingId) {
            return (int) $existingId;
        }

        return (int) DB::table('permissions')->insertGetId([
            'name'      => $name,
            'route'     => $route,
            'parent_id' => $parentId,
        ]);
    }

    private function assignPermissionsToRoles(array $roleIds, array $permissionIds): void
    {
        $validRoleIds = DB::table('roles')->whereIn('id', $roleIds)->pluck('id')->toArray();
        foreach ($validRoleIds as $roleId) {
            foreach ($permissionIds as $permId) {
                if (!$permId) continue;
                $exists = DB::table('role_permissions')
                    ->where('role_id', $roleId)
                    ->where('permission_id', $permId)
                    ->exists();
                if (!$exists) {
                    DB::table('role_permissions')->insert([
                        'role_id'       => $roleId,
                        'permission_id' => $permId,
                    ]);
                }
            }
        }
    }
};
