<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Uses direct ALTER TABLE MODIFY COLUMN so SoftwareUpdateService never skips it as an existing column.
     */
    public function up(): void
    {
        if (Schema::hasTable('invoices')) {
            if (Schema::hasColumn('invoices', 'amount')) {
                DB::statement("ALTER TABLE `invoices` MODIFY COLUMN `amount` DECIMAL(12,2) NOT NULL");
            }
            if (Schema::hasColumn('invoices', 'paid_amount')) {
                DB::statement("ALTER TABLE `invoices` MODIFY COLUMN `paid_amount` DECIMAL(12,2) NULL DEFAULT NULL");
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('invoices')) {
            if (Schema::hasColumn('invoices', 'amount')) {
                DB::statement("ALTER TABLE `invoices` MODIFY COLUMN `amount` DECIMAL(8,2) NOT NULL");
            }
            if (Schema::hasColumn('invoices', 'paid_amount')) {
                DB::statement("ALTER TABLE `invoices` MODIFY COLUMN `paid_amount` DECIMAL(8,2) NULL DEFAULT NULL");
            }
        }
    }
};
