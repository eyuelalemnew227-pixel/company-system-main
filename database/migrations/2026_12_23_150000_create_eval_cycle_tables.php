<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eval_responses', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('eval_period_id')->constrained('evaluation_periods')->restrictOnDelete();
            $table->foreignId('eval_question_group_id')->constrained('eval_question_groups')->restrictOnDelete();
            $table->foreignId('evaluator_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('evaluatee_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('evaluator_assignment_id')->nullable()->constrained('eval_position_assignments')->nullOnDelete();
            $table->foreignId('evaluatee_assignment_id')->nullable()->constrained('eval_position_assignments')->nullOnDelete();
            $table->foreignId('evaluator_position_id')->nullable()->constrained('eval_positions')->nullOnDelete();
            $table->foreignId('evaluatee_position_id')->nullable()->constrained('eval_positions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->text('comment')->nullable();
            $table->decimal('total_score', 8, 2)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['eval_period_id', 'eval_question_group_id', 'evaluator_employee_id', 'evaluatee_assignment_id'],
                'eval_response_unique_task'
            );
        });

        Schema::create('eval_response_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eval_response_id')->constrained('eval_responses')->cascadeOnDelete();
            $table->foreignId('eval_question_id')->nullable()->constrained('eval_questions')->nullOnDelete();
            $table->text('question_text');
            $table->decimal('weight', 8, 2)->default(1);
            $table->unsignedTinyInteger('score');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eval_response_scores');
        Schema::dropIfExists('eval_responses');
    }
};
