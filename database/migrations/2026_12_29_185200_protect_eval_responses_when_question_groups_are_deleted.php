<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('eval_question_groups')) {
            DB::statement('ALTER TABLE eval_question_groups ENGINE=InnoDB');
        }

        if (Schema::hasTable('eval_deleted_responses')) {
            DB::statement('ALTER TABLE eval_deleted_responses ENGINE=InnoDB');
        }

        $this->replaceGroupForeignKey('eval_responses', false);
        $this->replaceGroupForeignKey('eval_deleted_responses', true);
    }

    public function down(): void
    {
        $this->replaceGroupForeignKey('eval_responses', false, 'cascade');
        $this->replaceGroupForeignKey('eval_deleted_responses', true, 'null');
    }

    private function replaceGroupForeignKey(string $table, bool $nullable, string $onDelete = 'restrict'): void
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'eval_question_group_id')) {
            return;
        }

        $this->dropGroupForeignKey($table);

        Schema::table($table, function (Blueprint $blueprint) use ($nullable, $onDelete) {
            $foreign = $blueprint->foreign('eval_question_group_id')
                ->references('id')
                ->on('eval_question_groups');

            if ($onDelete === 'cascade') {
                $foreign->cascadeOnDelete();
            } elseif ($onDelete === 'null') {
                $foreign->nullOnDelete();
            } else {
                $foreign->restrictOnDelete();
            }
        });
    }

    private function dropGroupForeignKey(string $table): void
    {
        $database = Schema::getConnection()->getDatabaseName();
        $foreignKeys = DB::select(
            'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$database, $table, 'eval_question_group_id']
        );

        foreach ($foreignKeys as $foreignKey) {
            Schema::table($table, function (Blueprint $blueprint) use ($foreignKey) {
                $blueprint->dropForeign($foreignKey->CONSTRAINT_NAME);
            });
        }
    }
};
