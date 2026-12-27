<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            if (! Schema::hasColumn('expenses', 'payment_method')) {
                $table->string('payment_method', 32)->nullable()->after('paid_by');
            }
        });

        $timestamp = now();
        foreach ([
            ['name' => 'BBM / Solar', 'slug' => 'bbm-solar'],
            ['name' => 'Uang makan operasional', 'slug' => 'uang-makan-operasional'],
            ['name' => 'Gaji', 'slug' => 'gaji'],
            ['name' => 'Operasional', 'slug' => 'operasional'],
            ['name' => 'Lain-lain', 'slug' => 'lain-lain'],
        ] as $category) {
            DB::table('expense_categories')->insertOrIgnore([
                ...$category,
                'is_active' => true,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            if (Schema::hasColumn('expenses', 'payment_method')) {
                $table->dropColumn('payment_method');
            }
        });

        foreach (['uang-makan-operasional', 'gaji', 'operasional', 'lain-lain'] as $slug) {
            $categoryId = DB::table('expense_categories')->where('slug', $slug)->value('id');
            if ($categoryId !== null
                && ! DB::table('expenses')->where('expense_category_id', $categoryId)->exists()
                && ! DB::table('fund_requests')->where('expense_category_id', $categoryId)->exists()) {
                DB::table('expense_categories')->where('id', $categoryId)->delete();
            }
        }
    }
};
