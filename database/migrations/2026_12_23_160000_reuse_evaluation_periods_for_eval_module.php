<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('eval_responses')) {
            return;
        }

        $this->dropEvalPeriodForeignKey();

        if (Schema::hasTable('eval_periods')) {
            $fallbackId = DB::table('evaluation_periods')->where('status', 'active')->orderByDesc('id')->value('id')
                ?? DB::table('evaluation_periods')->orderByDesc('id')->value('id');

            foreach (DB::table('eval_responses')->get(['id', 'eval_period_id']) as $response) {
                $oldPeriod = DB::table('eval_periods')->where('id', $response->eval_period_id)->first();
                $matchedId = null;

                if ($oldPeriod) {
                    $matchedId = DB::table('evaluation_periods')
                        ->where('fiscal_year_id', $oldPeriod->fiscal_year_id)
                        ->where('fiscal_month_id', $oldPeriod->fiscal_month_id)
                        ->orderByDesc('id')
                        ->value('id');
                }

                $nextId = $matchedId ?: $fallbackId;
                if ($nextId) {
                    DB::table('eval_responses')->where('id', $response->id)->update([
                        'eval_period_id' => $nextId,
                    ]);
                }
            }

            Schema::dropIfExists('eval_periods');
        }

        Schema::table('eval_responses', function (Blueprint $table) {
            $table->foreign('eval_period_id')
                ->references('id')
                ->on('evaluation_periods')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('eval_periods')) {
            Schema::create('eval_periods', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->cascadeOnDelete();
                $table->foreignId('fiscal_month_id')->constrained('fiscal_months')->cascadeOnDelete();
                $table->string('status', 20)->default('active');
                $table->timestamps();
            });
        }

        $this->dropEvalPeriodForeignKey();

        Schema::table('eval_responses', function (Blueprint $table) {
            $table->foreign('eval_period_id')
                ->references('id')
                ->on('eval_periods')
                ->cascadeOnDelete();
        });
    }

    private function dropEvalPeriodForeignKey(): void
    {
        $database = Schema::getConnection()->getDatabaseName();
        $foreignKeys = DB::select(
            'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$database, 'eval_responses', 'eval_period_id']
        );

        foreach ($foreignKeys as $foreignKey) {
            Schema::table('eval_responses', function (Blueprint $table) use ($foreignKey) {
                $table->dropForeign($foreignKey->CONSTRAINT_NAME);
            });
        }
    }
};
