<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('eval_responses')) {
            return;
        }

        DB::statement('ALTER TABLE eval_response_scores ENGINE=InnoDB');
        DB::statement('ALTER TABLE eval_responses ENGINE=InnoDB');

        $database = Schema::getConnection()->getDatabaseName();
        $existing = DB::select(
            'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME = ?',
            [$database, 'eval_responses', 'eval_period_id', 'evaluation_periods']
        );

        if ($existing === []) {
            DB::statement('ALTER TABLE eval_responses ADD CONSTRAINT eval_responses_eval_period_id_foreign FOREIGN KEY (eval_period_id) REFERENCES evaluation_periods(id) ON DELETE RESTRICT');
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE eval_responses DROP FOREIGN KEY eval_responses_eval_period_id_foreign');
    }
};
