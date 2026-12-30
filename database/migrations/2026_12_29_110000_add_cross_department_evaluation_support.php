<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('eval_question_groups', 'designated_evaluator_assignment_id')) {
            Schema::table('eval_question_groups', function (Blueprint $table) {
                $table->foreignId('designated_evaluator_assignment_id')
                    ->nullable()
                    ->after('evaluator_position_id')
                    ->constrained('eval_position_assignments')
                    ->nullOnDelete();
            });
        }

        DB::table('eval_positions')
            ->where('title', 'Branch Manager')
            ->where('scope', 'branch')
            ->update(['max_incumbents' => null]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('eval_question_groups', 'designated_evaluator_assignment_id')) {
            Schema::table('eval_question_groups', function (Blueprint $table) {
                $table->dropConstrainedForeignId('designated_evaluator_assignment_id');
            });
        }
    }
};
