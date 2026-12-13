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
        Schema::create('customer_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('delivery_id')->unique()->constrained()->restrictOnDelete();
            $table->date('delivery_date');
            $table->string('vehicle_plate', 32);
            $table->string('driver_name')->nullable();
            $table->decimal('billable_quantity', 10, 2);
            $table->string('quantity_unit', 16);
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('amount');
            $table->string('ticket_reference')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_invoice_lines');
    }
};
