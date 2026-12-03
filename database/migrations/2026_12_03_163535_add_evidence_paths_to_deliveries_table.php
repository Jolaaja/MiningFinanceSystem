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
            $table->string('ticket_evidence_path')->nullable();
            $table->string('departure_evidence_path')->nullable();
            $table->string('arrival_evidence_path')->nullable();
            $table->string('unloading_evidence_path')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropColumn([
                'ticket_evidence_path',
                'departure_evidence_path',
                'arrival_evidence_path',
                'unloading_evidence_path',
            ]);
        });
    }
};
