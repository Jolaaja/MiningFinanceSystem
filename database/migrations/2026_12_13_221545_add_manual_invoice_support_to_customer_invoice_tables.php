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
        Schema::table('customer_invoices', function (Blueprint $table): void {
            $table->unsignedBigInteger('delivery_order_id')->nullable()->change();
            $table->string('customer_name')->nullable();
            $table->text('customer_address')->nullable();
            $table->date('due_date')->nullable();
        });

        Schema::table('customer_invoice_lines', function (Blueprint $table): void {
            $table->dropUnique('customer_invoice_lines_delivery_id_unique');
            $table->unsignedBigInteger('delivery_id')->nullable()->change();
            $table->date('delivery_date')->nullable()->change();
            $table->string('vehicle_plate', 32)->nullable()->change();
            $table->string('description')->nullable();
            $table->unique('delivery_id', 'customer_invoice_lines_delivery_id_unique');
        });

        Schema::create('customer_invoice_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_invoice_id')->constrained()->restrictOnDelete();
            $table->date('payment_date');
            $table->unsignedBigInteger('amount');
            $table->string('payment_method', 20);
            $table->string('payment_reference')->nullable();
            $table->string('payment_evidence_path');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['payment_date', 'customer_invoice_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (
            DB::table('customer_invoice_payments')->exists()
            || DB::table('customer_invoices')->whereNull('delivery_order_id')->exists()
        ) {
            throw new RuntimeException('Manual invoices or payments exist; migrate forward to preserve their data.');
        }

        Schema::dropIfExists('customer_invoice_payments');

        Schema::table('customer_invoice_lines', function (Blueprint $table): void {
            $table->dropUnique('customer_invoice_lines_delivery_id_unique');
            $table->unsignedBigInteger('delivery_id')->nullable(false)->change();
            $table->date('delivery_date')->nullable(false)->change();
            $table->string('vehicle_plate', 32)->nullable(false)->change();
            $table->dropColumn('description');
            $table->unique('delivery_id', 'customer_invoice_lines_delivery_id_unique');
        });

        Schema::table('customer_invoices', function (Blueprint $table): void {
            $table->unsignedBigInteger('delivery_order_id')->nullable(false)->change();
            $table->dropColumn(['customer_name', 'customer_address', 'due_date']);
        });
    }
};
