<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE eval_questions ENGINE=InnoDB');

        Schema::table('eval_questions', function (Blueprint $table) {
            $table->json('evaluation_types')->nullable()->after('question_text');
        });

        $rows = DB::table('eval_question_group_question')
            ->join('eval_question_groups', 'eval_question_groups.id', '=', 'eval_question_group_question.eval_question_group_id')
            ->select('eval_question_group_question.eval_question_id', 'eval_question_groups.purpose')
            ->get()
            ->groupBy('eval_question_id');

        foreach ($rows as $questionId => $groupRows) {
            $types = $groupRows->pluck('purpose')->filter()->unique()->values()->all();
            DB::table('eval_questions')->where('id', $questionId)->update([
                'evaluation_types' => json_encode($types),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('eval_questions', function (Blueprint $table) {
            $table->dropColumn('evaluation_types');
        });
    }
};
