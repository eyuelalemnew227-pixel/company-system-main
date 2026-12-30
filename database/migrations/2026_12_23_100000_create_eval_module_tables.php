<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eval_units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->constrained('eval_units')->nullOnDelete();
            $table->string('unit_type', 40)->default('department');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('eval_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eval_unit_id')->constrained('eval_units')->cascadeOnDelete();
            $table->string('title');
            $table->foreignId('parent_position_id')->nullable()->constrained('eval_positions')->nullOnDelete();
            $table->string('scope', 20)->default('department');
            $table->unsignedInteger('max_incumbents')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('eval_position_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eval_position_id')->constrained('eval_positions')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_primary')->default(true);
            $table->timestamps();

            $table->index(['eval_position_id', 'employee_id', 'branch_id'], 'eval_assignment_lookup');
        });

        Schema::create('eval_questions', function (Blueprint $table) {
            $table->id();
            $table->text('question_text');
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('eval_question_groups', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('eval_unit_id')->constrained('eval_units')->cascadeOnDelete();
            $table->string('name');
            $table->string('purpose', 40);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('eval_question_group_question', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eval_question_group_id')->constrained('eval_question_groups')->cascadeOnDelete();
            $table->foreignId('eval_question_id')->constrained('eval_questions')->cascadeOnDelete();
            $table->decimal('weight', 8, 2)->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['eval_question_group_id', 'eval_question_id'], 'eval_group_question_unique');
        });

        Schema::create('eval_position_question_group', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eval_position_id')->constrained('eval_positions')->cascadeOnDelete();
            $table->foreignId('eval_question_group_id')->constrained('eval_question_groups')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['eval_position_id', 'eval_question_group_id'], 'eval_position_group_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eval_position_question_group');
        Schema::dropIfExists('eval_question_group_question');
        Schema::dropIfExists('eval_question_groups');
        Schema::dropIfExists('eval_questions');
        Schema::dropIfExists('eval_position_assignments');
        Schema::dropIfExists('eval_positions');
        Schema::dropIfExists('eval_units');
    }
};
