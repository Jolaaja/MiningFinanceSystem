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
        Schema::create('fund_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('equipment_id')->nullable()->constrained()->nullOnDelete();
            $table->date('needed_by')->index();
            $table->unsignedBigInteger('requested_amount');
            $table->text('purpose');
            $table->string('status', 32)->default('pending');
            $table->unsignedBigInteger('approved_amount')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 1000)->nullable();
            $table->unsignedBigInteger('disbursed_amount')->nullable();
            $table->string('disbursement_method', 16)->nullable();
            $table->timestamp('disbursed_at')->nullable();
            $table->string('disbursement_reference')->nullable();
            $table->foreignId('disbursed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('spent_amount')->nullable();
            $table->string('evidence_path')->nullable();
            $table->string('evidence_missing_reason', 500)->nullable();
            $table->timestamp('settlement_submitted_at')->nullable();
            $table->unsignedBigInteger('returned_amount')->nullable();
            $table->string('return_reference')->nullable();
            $table->string('settlement_note', 1000)->nullable();
            $table->foreignId('settlement_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settlement_verified_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fund_requests');
    }
};
