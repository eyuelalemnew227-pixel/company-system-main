<?php

namespace Tests\Unit;

use App\Models\ExpenseBudget;
use App\Services\ExpenseBudgetUsage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExpenseBudgetUsageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('cnet_journalized_expense_data');
        Schema::dropIfExists('expense_budgets');
        Schema::dropIfExists('fiscal_months');

        Schema::create('fiscal_months', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('fiscal_year_id');
            $table->string('name');
            $table->integer('efy_month_number');
            $table->date('gregorian_start_date');
            $table->date('gregorian_end_date');
            $table->timestamps();
        });

        Schema::create('expense_budgets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('fiscal_year_id');
            $table->unsignedBigInteger('fiscal_month_id');
            $table->integer('expense_item_id');
            $table->decimal('planned_budget', 12, 2);
            $table->unsignedBigInteger('created_by')->default(1);
            $table->boolean('is_deleted')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('cnet_journalized_expense_data', function (Blueprint $table) {
            $table->id();
            $table->date('expense_date');
            $table->unsignedBigInteger('expense_parent_acct_id')->nullable();
            $table->string('branch_code')->nullable();
            $table->decimal('total_debit', 18, 4)->default(0);
            $table->timestamps();
        });
    }

    public function test_usage_turns_amber_from_80_percent_and_red_above_budget(): void
    {
        $usage = app(ExpenseBudgetUsage::class);

        $this->assertSame('within', $usage->summarize(100, 79.94)['tone']);
        $this->assertSame('near', $usage->summarize(100, 80)['tone']);
        $this->assertSame('near', $usage->summarize(100, 100)['tone']);
        $this->assertSame('over', $usage->summarize(100, 100.06)['tone']);
        $this->assertSame('over', $usage->summarize(0, 10)['tone']);
        $this->assertNull($usage->summarize(0, 10)['percent']);
        $this->assertSame('within', $usage->summarize(0, 0)['tone']);
    }

    public function test_journalized_debits_match_the_branch_account_and_fiscal_month(): void
    {
        DB::table('fiscal_months')->insert([
            'id' => 2,
            'fiscal_year_id' => 1,
            'name' => 'Hamle',
            'efy_month_number' => 1,
            'gregorian_start_date' => '2025-07-08',
            'gregorian_end_date' => '2025-08-07',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('expense_budgets')->insert([
            [
                'id' => 1,
                'branch_id' => 5,
                'department_id' => 16,
                'fiscal_year_id' => 1,
                'fiscal_month_id' => 2,
                'expense_item_id' => 6911,
                'planned_budget' => 1000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 2,
                'branch_id' => 5,
                'department_id' => 62,
                'fiscal_year_id' => 1,
                'fiscal_month_id' => 2,
                'expense_item_id' => 6911,
                'planned_budget' => 400,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('cnet_journalized_expense_data')->insert([
            $this->journal('5', 6911, '2025-07-08', 200),
            $this->journal('5', 6911, '2025-08-07', 100),
            $this->journal('5', 6911, '2025-08-08', 999),
            $this->journal('5', 6920, '2025-07-10', 90),
            $this->journal('4', 6911, '2025-07-10', 700),
        ]);

        $finance = new ExpenseBudget;
        $finance->id = 1;
        $finance->planned_budget = 1000;

        $administration = new ExpenseBudget;
        $administration->id = 2;
        $administration->planned_budget = 400;

        $service = app(ExpenseBudgetUsage::class);
        $usage = $service->forBudgets([$finance, $administration]);

        $this->assertSame('300.00', $usage[1]['amount']);
        $this->assertSame(30.0, $usage[1]['percent']);
        $this->assertSame('within', $usage[1]['tone']);

        $this->assertSame('300.00', $usage[2]['amount']);
        $this->assertSame(75.0, $usage[2]['percent']);
        $this->assertSame('within', $usage[2]['tone']);
        $this->assertSame(300.0, $service->sumForBudgetIds([1, 2]));
    }

    private function journal(string $branchId, int $accountId, string $date, float $amount): array
    {
        return [
            'branch_code' => $branchId,
            'expense_parent_acct_id' => $accountId,
            'expense_date' => $date,
            'total_debit' => $amount,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
