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
        Schema::table('deliveries', function (Blueprint $table) {
            $table->timestamp('ticket_evidence_captured_at')->nullable();
            $table->timestamp('departure_evidence_captured_at')->nullable();
            $table->timestamp('arrival_evidence_captured_at')->nullable();
            $table->timestamp('unloading_evidence_captured_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropColumn([
                'ticket_evidence_captured_at',
                'departure_evidence_captured_at',
                'arrival_evidence_captured_at',
                'unloading_evidence_captured_at',
            ]);
        });
    }
};
