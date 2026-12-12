<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('sales_returns')) {
            Schema::table('sales_returns', function (Blueprint $table) {
                if (!Schema::hasColumn('sales_returns', 'settlement_type')) {
                    $table->string('settlement_type', 30)->default('refund')->nullable()->after('return_reason')->comment('refund, credit, due_adjusted');
                }
                if (!Schema::hasColumn('sales_returns', 'refunded_amount')) {
                    $table->decimal('refunded_amount', 12, 2)->default(0)->after('total_refund_amount');
                }
                if (!Schema::hasColumn('sales_returns', 'adjusted_amount')) {
                    $table->decimal('adjusted_amount', 12, 2)->default(0)->after('refunded_amount');
                }
                if (!Schema::hasColumn('sales_returns', 'is_settled')) {
                    $table->boolean('is_settled')->default(0)->after('adjusted_amount')->index();
                }
            });

            DB::table('sales_returns')
                ->whereNotNull('payment_id')
                ->where('total_refund_amount', '>', 0)
                ->update([
                    'settlement_type' => 'refund',
                    'refunded_amount' => DB::raw('total_refund_amount'),
                    'is_settled'      => 1,
                ]);

            DB::table('sales_returns')
                ->where('total_refund_amount', '<=', 0)
                ->update([
                    'is_settled' => 1,
                ]);
        }

        if (!Schema::hasTable('sales_return_adjustments')) {
            Schema::create('sales_return_adjustments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sales_return_id')->index();
                $table->unsignedBigInteger('invoice_id')->index();
                $table->unsignedBigInteger('payment_id')->nullable()->index();
                $table->unsignedBigInteger('client_id')->nullable()->index();
                $table->decimal('adjusted_amount', 12, 2)->default(0);
                $table->date('adjustment_date')->index();
                $table->text('note')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->enum('status', ['active', 'deactive'])->default('active');
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (!Schema::hasColumn('invoices', 'return_adjusted_amount')) {
                    $table->decimal('return_adjusted_amount', 12, 2)->default(0)->after('paid_amount');
                }
            });
        }
    }

    public function down()
    {
        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'return_adjusted_amount')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropColumn('return_adjusted_amount');
            });
        }

        Schema::dropIfExists('sales_return_adjustments');

        if (Schema::hasTable('sales_returns')) {
            Schema::table('sales_returns', function (Blueprint $table) {
                foreach (['is_settled', 'adjusted_amount', 'refunded_amount', 'settlement_type'] as $col) {
                    if (Schema::hasColumn('sales_returns', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
