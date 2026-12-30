<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('eval_responses') || $this->hasIndex('eval_responses', 'eval_response_unique_employee_task')) {
            return;
        }

        Schema::table('eval_responses', function (Blueprint $table) {
            $table->unique(
                ['eval_period_id', 'eval_question_group_id', 'evaluator_employee_id', 'evaluatee_employee_id'],
                'eval_response_unique_employee_task'
            );
        });
    }

    public function down(): void
    {
        if ($this->hasIndex('eval_responses', 'eval_response_unique_employee_task')) {
            Schema::table('eval_responses', function (Blueprint $table) {
                $table->dropUnique('eval_response_unique_employee_task');
            });
        }
    }

    private function hasIndex(string $table, string $index): bool
    {
        foreach (Schema::getIndexes($table) as $item) {
            if (($item['name'] ?? null) === $index) {
                return true;
            }
        }

        return false;
    }
};
