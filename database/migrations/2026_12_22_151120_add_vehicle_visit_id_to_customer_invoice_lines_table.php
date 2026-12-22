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
        Schema::table('customer_invoice_lines', function (Blueprint $table): void {
            $table->foreignId('vehicle_visit_id')
                ->nullable()
                ->after('delivery_id')
                ->constrained('vehicle_visits')
                ->restrictOnDelete();
            $table->unique('vehicle_visit_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_invoice_lines', function (Blueprint $table): void {
            $table->dropUnique(['vehicle_visit_id']);
            $table->dropConstrainedForeignId('vehicle_visit_id');
        });
    }
};
