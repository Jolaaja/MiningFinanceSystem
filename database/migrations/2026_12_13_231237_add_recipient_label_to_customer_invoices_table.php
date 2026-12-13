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
        Schema::table('customer_invoices', function (Blueprint $table) {
            Schema::table('customer_invoices', function (Blueprint $table): void {
                $table->string('recipient_label', 32)->default('tagihan_untuk');
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_invoices', function (Blueprint $table) {
            Schema::table('customer_invoices', function (Blueprint $table): void {
                $table->dropColumn('recipient_label');
            });
        });
    }
};
