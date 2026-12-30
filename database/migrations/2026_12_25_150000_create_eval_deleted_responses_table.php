<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eval_deleted_responses', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('eval_response_id');
            $table->foreignId('eval_period_id')->nullable()->constrained('evaluation_periods')->restrictOnDelete();
            $table->foreignId('eval_question_group_id')->nullable()->constrained('eval_question_groups')->restrictOnDelete();
            $table->foreignId('evaluator_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('evaluatee_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->json('response_data');
            $table->json('scores_data');
            $table->foreignId('deleted_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('deleted_at');
            $table->timestamps();

            $table->index('eval_response_id');
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eval_deleted_responses');
    }
};
