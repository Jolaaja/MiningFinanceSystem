<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use Illuminate\Database\Seeder;

class ExpenseCategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'BBM / Solar', 'slug' => 'bbm-solar'],
            ['name' => 'Makan', 'slug' => 'makan'],
            ['name' => 'Uang jalan', 'slug' => 'uang-jalan'],
            ['name' => 'Sparepart', 'slug' => 'sparepart'],
            ['name' => 'Operasional lainnya', 'slug' => 'operasional-lainnya'],
            ['name' => 'Operasional Lapangan', 'slug' => 'operasional-lapangan'],
            ['name' => 'Pengeluaran Lainnya', 'slug' => 'pengeluaran-lainnya'],
            ['name' => 'Uang makan operasional', 'slug' => 'uang-makan-operasional'],
            ['name' => 'Gaji', 'slug' => 'gaji'],
            ['name' => 'Operasional', 'slug' => 'operasional'],
            ['name' => 'Lain-lain', 'slug' => 'lain-lain'],
        ] as $category) {
            ExpenseCategory::firstOrCreate(['slug' => $category['slug']], $category);
        }
    }
}
