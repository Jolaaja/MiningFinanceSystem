<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $timestamp = now();

        DB::table('expense_categories')->insert([
            [
                'name' => 'Operasional Lapangan',
                'slug' => 'operasional-lapangan',
                'is_active' => true,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'name' => 'Pengeluaran Lainnya',
                'slug' => 'pengeluaran-lainnya',
                'is_active' => true,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['operasional-lapangan', 'pengeluaran-lainnya'] as $slug) {
            $categoryId = DB::table('expense_categories')->where('slug', $slug)->value('id');

            if ($categoryId === null) {
                continue;
            }

            $isUsedByExpense = DB::table('expenses')->where('expense_category_id', $categoryId)->exists();
            $isUsedByFundRequest = DB::table('fund_requests')->where('expense_category_id', $categoryId)->exists();

            if (! $isUsedByExpense && ! $isUsedByFundRequest) {
                DB::table('expense_categories')->where('id', $categoryId)->delete();
            }
        }
    }
};
