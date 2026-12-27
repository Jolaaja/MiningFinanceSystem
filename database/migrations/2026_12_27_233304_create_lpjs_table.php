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
        Schema::create('lpjs', function (Blueprint $table) {
            $table->id();
            $table->string('lpj_number', 32)->unique();
            $table->string('lpj_type', 16);
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedBigInteger('total_expense')->default(0);
            $table->string('status', 32)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('finance_reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finance_reviewed_at')->nullable();
            $table->foreignId('director_reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('director_reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->string('pdf_path')->nullable();
            $table->timestamps();

            $table->index(['lpj_type', 'period_start', 'period_end', 'status']);
        });

        Schema::create('lpj_expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lpj_id')->constrained('lpjs')->cascadeOnDelete();
            $table->foreignId('expense_id')->constrained('expenses')->restrictOnDelete();
            $table->unsignedBigInteger('expense_amount');
            $table->timestamps();

            $table->unique(['lpj_id', 'expense_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lpj_expenses');
        Schema::dropIfExists('lpjs');
    }
};
