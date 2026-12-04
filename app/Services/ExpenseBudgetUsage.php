<?php

namespace App\Services;

use App\Models\ExpenseBudget;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ExpenseBudgetUsage
{
    /**
     * Journalized debit totals for the given monthly expense budget lines.
     *
     * cnet_journalized_expense_data.branch_code stores the branch id.
     * Amounts are totaled for that branch, expense account, and fiscal month.
     * The journal has no department, so Head Office department lines for the
     * same account and month share that branch total.
     *
     * @param  iterable<ExpenseBudget>  $budgets
     * @return array<int, array{amount: string, percent: float|null, tone: string}>
     */
    public function forBudgets(iterable $budgets): array
    {
        $budgets = collect($budgets);
        if ($budgets->isEmpty()) {
            return [];
        }

        $amounts = $this->usageAmountsById($budgets->pluck('id')->map(fn ($id) => (int) $id)->all());

        $summaries = [];
        foreach ($budgets as $budget) {
            $summaries[(int) $budget->id] = $this->summarize(
                (float) $budget->planned_budget,
                (float) ($amounts[(int) $budget->id] ?? 0),
            );
        }

        return $summaries;
    }

    /**
     * Journal rows are counted once when several budget lines share them.
     *
     * @param  iterable<int>  $budgetIds
     */
    public function sumForBudgetIds(iterable $budgetIds): float
    {
        $ids = collect($budgetIds)->map(fn ($id) => (int) $id)->filter()->values()->all();
        if ($ids === []) {
            return 0.0;
        }

        $amounts = [];

        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = DB::table('cnet_journalized_expense_data as journal')
                ->join('fiscal_months', function ($join) {
                    $join->whereRaw('journal.expense_date BETWEEN fiscal_months.gregorian_start_date AND fiscal_months.gregorian_end_date');
                })
                ->join('expense_budgets', function ($join) {
                    $join->on('expense_budgets.branch_id', '=', 'journal.branch_code')
                        ->on('expense_budgets.expense_item_id', '=', 'journal.expense_parent_acct_id')
                        ->on('expense_budgets.fiscal_month_id', '=', 'fiscal_months.id');
                })
                ->whereIn('expense_budgets.id', $chunk)
                ->groupBy('journal.id', 'journal.total_debit')
                ->select('journal.id', 'journal.total_debit')
                ->get();

            foreach ($rows as $row) {
                $amounts[(int) $row->id] = (float) $row->total_debit;
            }
        }

        return (float) array_sum($amounts);
    }

    /**
     * @return array{amount: string, percent: float|null, tone: string}
     */
    public function summarize(float $planned, float $usage): array
    {
        $nearFrom = (float) config('expense_budget.usage.near_from_percent', 80);
        $percent = $planned > 0 ? round(($usage / $planned) * 100, 1) : ($usage > 0 ? null : 0.0);

        $tone = 'within';
        if ($percent === null || $percent > 100) {
            $tone = 'over';
        } elseif ($percent >= $nearFrom) {
            $tone = 'near';
        }

        return [
            'amount' => number_format($usage, 2, '.', ''),
            'percent' => $percent,
            'tone' => $tone,
        ];
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, float>
     */
    private function usageAmountsById(array $ids): Collection
    {
        $amounts = collect();

        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = DB::table('expense_budgets')
                ->join('fiscal_months', 'fiscal_months.id', '=', 'expense_budgets.fiscal_month_id')
                ->leftJoin('cnet_journalized_expense_data as journal', function ($join) {
                    $join->on('journal.branch_code', '=', 'expense_budgets.branch_id')
                        ->on('journal.expense_parent_acct_id', '=', 'expense_budgets.expense_item_id')
                        ->whereRaw('journal.expense_date BETWEEN fiscal_months.gregorian_start_date AND fiscal_months.gregorian_end_date');
                })
                ->whereIn('expense_budgets.id', $chunk)
                ->groupBy('expense_budgets.id')
                ->selectRaw('expense_budgets.id as id, COALESCE(SUM(journal.total_debit), 0) as usage_amount')
                ->pluck('usage_amount', 'id');

            foreach ($rows as $id => $amount) {
                $amounts[(int) $id] = (float) $amount;
            }
        }

        return $amounts;
    }
}
