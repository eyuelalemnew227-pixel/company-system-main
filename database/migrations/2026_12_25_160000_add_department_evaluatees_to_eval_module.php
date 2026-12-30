<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('eval_question_groups', 'evaluatee_unit_id')) {
            Schema::table('eval_question_groups', function (Blueprint $table) {
                $table->unsignedBigInteger('evaluatee_unit_id')->nullable()->after('evaluatee_position_id');
                $table->index('evaluatee_unit_id');
            });
        }

        Schema::table('eval_responses', function (Blueprint $table) {
            $table->unsignedBigInteger('evaluatee_employee_id')->nullable()->change();
        });

        if (!Schema::hasColumn('eval_responses', 'evaluatee_unit_id')) {
            Schema::table('eval_responses', function (Blueprint $table) {
                $table->unsignedBigInteger('evaluatee_unit_id')->nullable()->after('evaluatee_position_id');
                $table->index('evaluatee_unit_id');
            });
        } elseif (!$this->hasIndex('eval_responses', 'eval_responses_evaluatee_unit_id_index')
            && !$this->hasIndex('eval_responses', 'eval_responses_evaluatee_unit_id_foreign')) {
            Schema::table('eval_responses', function (Blueprint $table) {
                $table->index('evaluatee_unit_id');
            });
        }

        if (!$this->hasIndex('eval_responses', 'eval_response_unique_unit_task')) {
            Schema::table('eval_responses', function (Blueprint $table) {
                $table->unique(
                    ['eval_period_id', 'eval_question_group_id', 'evaluator_employee_id', 'evaluatee_unit_id'],
                    'eval_response_unique_unit_task'
                );
            });
        }

        if (!Schema::hasColumn('eval_deleted_responses', 'evaluatee_unit_id')) {
            Schema::table('eval_deleted_responses', function (Blueprint $table) {
                $table->unsignedBigInteger('evaluatee_unit_id')->nullable()->after('evaluatee_employee_id');
                $table->index('evaluatee_unit_id');
            });
        }
    }

    public function down(): void
    {
        if ($this->hasIndex('eval_responses', 'eval_response_unique_unit_task')) {
            Schema::table('eval_responses', function (Blueprint $table) {
                $table->dropUnique('eval_response_unique_unit_task');
            });
        }

        if (Schema::hasColumn('eval_responses', 'evaluatee_unit_id')) {
            Schema::table('eval_responses', function (Blueprint $table) {
                $table->dropColumn('evaluatee_unit_id');
            });
        }

        Schema::table('eval_responses', function (Blueprint $table) {
            $table->unsignedBigInteger('evaluatee_employee_id')->nullable(false)->change();
        });

        if (Schema::hasColumn('eval_deleted_responses', 'evaluatee_unit_id')) {
            Schema::table('eval_deleted_responses', function (Blueprint $table) {
                $table->dropColumn('evaluatee_unit_id');
            });
        }

        if (Schema::hasColumn('eval_question_groups', 'evaluatee_unit_id')) {
            Schema::table('eval_question_groups', function (Blueprint $table) {
                $table->dropColumn('evaluatee_unit_id');
            });
        }
    }

    private function hasIndex(string $table, string $index): bool
    {
        $indexes = Schema::getIndexes($table);

        foreach ($indexes as $item) {
            if (($item['name'] ?? null) === $index) {
                return true;
            }
        }

        return false;
    }
};
