<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->replacePeriodForeignKey('eval_responses', 'restrict');
        $this->replacePeriodForeignKey('eval_deleted_responses', 'restrict');
    }

    public function down(): void
    {
        $this->replacePeriodForeignKey('eval_responses', 'cascade');
        $this->replacePeriodForeignKey('eval_deleted_responses', 'null');
    }

    private function replacePeriodForeignKey(string $table, string $onDelete): void
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'eval_period_id')) {
            return;
        }

        $this->dropPeriodForeignKey($table);

        Schema::table($table, function (Blueprint $blueprint) use ($onDelete) {
            $foreign = $blueprint->foreign('eval_period_id')
                ->references('id')
                ->on('evaluation_periods');

            if ($onDelete === 'cascade') {
                $foreign->cascadeOnDelete();
            } elseif ($onDelete === 'null') {
                $foreign->nullOnDelete();
            } else {
                $foreign->restrictOnDelete();
            }
        });
    }

    private function dropPeriodForeignKey(string $table): void
    {
        $database = Schema::getConnection()->getDatabaseName();
        $foreignKeys = DB::select(
            'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$database, $table, 'eval_period_id']
        );

        foreach ($foreignKeys as $foreignKey) {
            Schema::table($table, function (Blueprint $blueprint) use ($foreignKey) {
                $blueprint->dropForeign($foreignKey->CONSTRAINT_NAME);
            });
        }
    }
};
