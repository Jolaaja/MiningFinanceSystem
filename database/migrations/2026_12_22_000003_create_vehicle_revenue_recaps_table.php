<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_revenue_recaps', function (Blueprint $table): void {
            $table->id();
            $table->date('recap_date')->unique();
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->foreignId('locked_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('locked_at');
            $table->timestamps();
        });

        Schema::create('vehicle_revenue_recap_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_revenue_recap_id')->constrained()->cascadeOnDelete();
            $table->string('customer_name', 255);
            $table->string('vehicle_type', 32);
            $table->unsignedInteger('vehicle_count');
            $table->unsignedBigInteger('unit_rate');
            $table->unsignedBigInteger('amount');
            $table->timestamps();

            $table->unique(['vehicle_revenue_recap_id', 'customer_name', 'vehicle_type'], 'vehicle_revenue_recap_line_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_revenue_recap_lines');
        Schema::dropIfExists('vehicle_revenue_recaps');
    }
};
