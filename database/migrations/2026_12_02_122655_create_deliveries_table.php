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
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('delivery_date');
            $table->string('vehicle_plate', 32);
            $table->string('driver_name')->nullable();
            $table->decimal('loaded_quantity', 10, 2);
            $table->decimal('unloaded_quantity', 10, 2);
            $table->string('quantity_unit', 16);
            $table->string('revenue_trigger', 32);
            $table->unsignedBigInteger('unit_price');
            $table->decimal('billable_quantity', 10, 2)->nullable();
            $table->unsignedBigInteger('revenue_amount')->default(0);
            $table->string('ticket_reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['delivery_order_id', 'status', 'delivery_date']);
            $table->index(['delivery_date', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }
};
