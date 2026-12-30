<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('eval_question_groups', 'is_head_to_head')) {
            Schema::table('eval_question_groups', function (Blueprint $table) {
                $table->boolean('is_head_to_head')->default(false)->after('purpose');
            });
        }

        $unitColumn = collect(DB::select('SHOW COLUMNS FROM eval_question_groups'))
            ->firstWhere('Field', 'eval_unit_id');

        if ($unitColumn && strtoupper((string) $unitColumn->Null) !== 'YES') {
            DB::statement('ALTER TABLE eval_question_groups MODIFY eval_unit_id BIGINT UNSIGNED NULL');
        }

        if (!Schema::hasTable('eval_question_group_evaluator_positions')) {
            Schema::create('eval_question_group_evaluator_positions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('eval_question_group_id');
                $table->unsignedBigInteger('eval_position_id');
                $table->timestamps();

                $table->unique(['eval_question_group_id', 'eval_position_id'], 'eval_group_evaluator_position_unique');
                $table->index('eval_position_id');
            });
        }

        if (!Schema::hasTable('eval_question_group_evaluatee_positions')) {
            Schema::create('eval_question_group_evaluatee_positions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('eval_question_group_id');
                $table->unsignedBigInteger('eval_position_id');
                $table->timestamps();

                $table->unique(['eval_question_group_id', 'eval_position_id'], 'eval_group_evaluatee_position_unique');
                $table->index('eval_position_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('eval_question_group_evaluatee_positions');
        Schema::dropIfExists('eval_question_group_evaluator_positions');

        if (Schema::hasColumn('eval_question_groups', 'is_head_to_head')) {
            Schema::table('eval_question_groups', function (Blueprint $table) {
                $table->dropColumn('is_head_to_head');
            });
        }
    }
};
