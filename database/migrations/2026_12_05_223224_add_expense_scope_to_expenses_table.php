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
            $table->string('expense_type', 32)->default('mine_operational')->index();
        });

        DB::table('expenses')
            ->whereIn('user_id', DB::table('users')->select('id')->where('role', 'owner'))
            ->update(['expense_type' => 'director_operational']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropIndex(['expense_type']);
            $table->dropColumn('expense_type');
        });
    }
};
