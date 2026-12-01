<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true)->index();
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->foreignId('resubmitted_from_id')
                ->nullable()
                ->constrained('expenses')
                ->nullOnDelete();
        });

        Schema::table('work_logs', function (Blueprint $table): void {
            $table->foreignId('resubmitted_from_id')
                ->nullable()
                ->constrained('work_logs')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('work_logs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('resubmitted_from_id');
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('resubmitted_from_id');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['is_active']);
            $table->dropColumn('is_active');
        });
    }
};
