<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_visits', function (Blueprint $table): void {
            $table->id();
            $table->string('visit_number', 32)->unique();
            $table->string('customer_name', 255);
            $table->string('vehicle_type', 32);
            $table->string('plate_number', 32);
            $table->timestamp('arrived_at');
            $table->string('arrival_photo_path');
            $table->timestamp('departed_at')->nullable();
            $table->string('departure_photo_path')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['arrived_at', 'customer_name', 'vehicle_type']);
            $table->index(['plate_number', 'arrived_at']);
            $table->index(['departed_at', 'recorded_by']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_visits');
    }
};
