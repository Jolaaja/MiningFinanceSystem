<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_rates', function (Blueprint $table): void {
            $table->id();
            $table->string('customer_name', 255);
            $table->string('vehicle_type', 32);
            $table->date('effective_from');
            $table->unsignedBigInteger('rate');
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['customer_name', 'vehicle_type', 'effective_from']);
            $table->index(['customer_name', 'vehicle_type', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_rates');
    }
};
