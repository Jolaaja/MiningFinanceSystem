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
        Schema::table('expenses', function (Blueprint $table): void {
            $table->string('payment_evidence_path')->nullable();
        });

        Schema::table('delivery_order_payments', function (Blueprint $table): void {
            $table->string('payment_evidence_path')->nullable();
        });

        Schema::table('fund_requests', function (Blueprint $table): void {
            $table->string('return_evidence_path')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fund_requests', function (Blueprint $table): void {
            $table->dropColumn('return_evidence_path');
        });

        Schema::table('delivery_order_payments', function (Blueprint $table): void {
            $table->dropColumn('payment_evidence_path');
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropColumn('payment_evidence_path');
        });
    }
};
