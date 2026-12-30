<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eval_question_groups', function (Blueprint $table) {
            $table->foreignId('evaluator_position_id')->nullable()->after('purpose')->constrained('eval_positions')->nullOnDelete();
            $table->foreignId('evaluatee_position_id')->nullable()->after('evaluator_position_id')->constrained('eval_positions')->nullOnDelete();
        });

        foreach (DB::table('eval_question_groups')->get() as $group) {
            $positionIds = DB::table('eval_position_question_group')
                ->where('eval_question_group_id', $group->id)
                ->pluck('eval_position_id');

            if ($positionIds->count() !== 1) {
                continue;
            }

            $positionId = (int) $positionIds->first();
            $update = ['evaluator_position_id' => $positionId];

            if ($group->purpose === 'top_down') {
                $children = DB::table('eval_positions')->where('parent_position_id', $positionId)->pluck('id');
                if ($children->count() === 1) {
                    $update['evaluatee_position_id'] = $children->first();
                }
            }

            if ($group->purpose === 'bottom_up') {
                $parentId = DB::table('eval_positions')->where('id', $positionId)->value('parent_position_id');
                if ($parentId) {
                    $update['evaluatee_position_id'] = $parentId;
                }
            }

            DB::table('eval_question_groups')->where('id', $group->id)->update($update);
        }
    }

    public function down(): void
    {
        Schema::table('eval_question_groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('evaluator_position_id');
            $table->dropConstrainedForeignId('evaluatee_position_id');
        });
    }
};
