<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $tableName = 'customer_invoice_payment_allocations';

        if (Schema::hasTable($tableName)) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreign('delivery_order_payment_id', 'ci_pa_payment_fk')
                    ->references('id')
                    ->on('delivery_order_payments')
                    ->restrictOnDelete();
                $table->unique(
                    ['customer_invoice_id', 'delivery_order_payment_id'],
                    'ci_pa_invoice_payment_unique',
                );
            });

            return;
        }

        Schema::create($tableName, function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_invoice_id')
                ->constrained(table: 'customer_invoices', indexName: 'ci_pa_invoice_fk')
                ->restrictOnDelete();
            $table->foreignId('delivery_order_payment_id')
                ->constrained(table: 'delivery_order_payments', indexName: 'ci_pa_payment_fk')
                ->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->foreignId('allocated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['customer_invoice_id', 'delivery_order_payment_id'], 'ci_pa_invoice_payment_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_invoice_payment_allocations');
    }
};
