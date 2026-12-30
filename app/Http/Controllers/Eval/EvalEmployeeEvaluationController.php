<?php

namespace App\Http\Controllers\Eval;

use App\Http\Controllers\Controller;
use App\Services\Eval\EvalEmployeeEvaluationReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EvalEmployeeEvaluationController extends Controller
{
    public function __construct(private EvalEmployeeEvaluationReportService $reports)
    {
    }

    public function index()
    {
        return redirect()->route('evaluation.employee-evaluations.head-office');
    }

    public function headOffice(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);

        return Inertia::render('evaluation/employee-evaluations/head-office', [
            'rows' => $this->reports->headOfficeRows(
                $filters['branch_id'],
                $filters['eval_unit_id'],
                $filters['period_id'],
                $filters['fiscal_year_id']
            ),
            'evaluationNames' => EvalEmployeeEvaluationReportService::HEAD_OFFICE_COLUMNS,
            ...$this->reports->filterOptions(),
            'request' => $filters['request'],
        ]);
    }

    public function headOfficeDetails(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $employeeId = (int) $request->query('employee_id');
        $evaluationName = (string) $request->query('evaluation_name');

        if (!$employeeId || !$evaluationName) {
            return response()->json(['error' => 'Missing required parameters'], 400);
        }

        return response()->json([
            'responses' => $this->reports->headOfficeDetails(
                $employeeId,
                $evaluationName,
                $filters['period_id'],
                $filters['fiscal_year_id']
            ),
        ]);
    }

    public function headOfficeExport(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $rows = $this->reports->headOfficeRows(
            $filters['branch_id'],
            $filters['eval_unit_id'],
            $filters['period_id'],
            $filters['fiscal_year_id']
        );
        $columns = $this->reports->visibleColumns(EvalEmployeeEvaluationReportService::HEAD_OFFICE_COLUMNS, $request);

        return $this->csv('employee-evaluations-head-office.csv', array_merge(['Department', 'Employee Name'], $columns, ['Final Result (100%)']), function ($out) use ($rows, $columns) {
            foreach ($rows as $row) {
                $values = array_map(fn ($column) => $row[$column] ?? '', $columns);
                fputcsv($out, array_merge([
                    $row['department'] ?? '',
                    $row['employee_name'] ?? '',
                ], $values, [
                    ($row['has_sufficient_data'] ?? false) ? ($row['overall_avg'] . '%') : '',
                ]));
            }
        });
    }

    public function branchManagers(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        [$rows, $departmentNames] = $this->reports->branchManagerRows(
            $filters['branch_id'],
            $filters['period_id'],
            $filters['fiscal_year_id']
        );

        return Inertia::render('evaluation/employee-evaluations/branch-managers', [
            'rows' => $rows,
            'departmentNames' => $departmentNames,
            ...$this->reports->filterOptions(),
            'request' => $filters['request'],
        ]);
    }

    public function branchManagerDetails(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $employeeId = (int) $request->query('employee_id');

        if (!$employeeId) {
            return response()->json(['error' => 'Employee ID is required'], 400);
        }

        return response()->json($this->reports->branchManagerDetails(
            $employeeId,
            $filters['period_id'],
            $filters['fiscal_year_id']
        ));
    }

    public function branchManagersExport(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        [$rows, $departmentNames] = $this->reports->branchManagerRows(
            $filters['branch_id'],
            $filters['period_id'],
            $filters['fiscal_year_id']
        );
        $columns = $this->reports->visibleColumns($departmentNames, $request);

        return $this->csv('employee-evaluations-branch-managers.csv', array_merge(['Branch', 'Manager Name'], $columns, ['Final Result (100%)']), function ($out) use ($rows, $columns) {
            foreach ($rows as $row) {
                $values = array_map(fn ($column) => $row[$column] ?? '', $columns);
                $numeric = array_values(array_filter($values, fn ($value) => $value !== '' && $value !== null));
                $overall = $numeric ? round(((array_sum($numeric) / count($numeric)) / 5) * 100, 2) . '%' : '';
                fputcsv($out, array_merge([$row['branch'] ?? '', $row['manager_name'] ?? ''], $values, [$overall]));
            }
        });
    }

    public function champions(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        [$rows, $championNames] = $this->reports->championsRows(
            $filters['branch_id'],
            $filters['period_id'],
            $filters['fiscal_year_id']
        );

        return Inertia::render('evaluation/employee-evaluations/champions', [
            'rows' => $rows,
            'championNames' => $championNames,
            ...$this->reports->filterOptions(),
            'request' => $filters['request'],
        ]);
    }

    public function championsDetails(Request $request)
    {
        return $this->pivotDetails($request, 'champions');
    }

    public function championsExport(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        [$rows, $championNames] = $this->reports->championsRows(
            $filters['branch_id'],
            $filters['period_id'],
            $filters['fiscal_year_id']
        );

        return $this->pivotExport($request, $rows, $championNames, 'employee-evaluations-champions.csv');
    }

    public function consolidated(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        [$rows, $staffNames] = $this->reports->consolidatedRows(
            $filters['branch_id'],
            $filters['period_id'],
            $filters['fiscal_year_id']
        );

        return Inertia::render('evaluation/employee-evaluations/consolidated', [
            'rows' => $rows,
            'staffNames' => $staffNames,
            ...$this->reports->filterOptions(),
            'request' => $filters['request'],
        ]);
    }

    public function consolidatedDetails(Request $request)
    {
        return $this->pivotDetails($request, 'consolidated');
    }

    public function consolidatedExport(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        [$rows, $staffNames] = $this->reports->consolidatedRows(
            $filters['branch_id'],
            $filters['period_id'],
            $filters['fiscal_year_id']
        );

        return $this->pivotExport($request, $rows, $staffNames, 'employee-evaluations-regional-production-maintenance.csv');
    }

    private function pivotDetails(Request $request, string $kind)
    {
        $filters = $this->reports->resolveFilters($request);
        $evaluatorId = (int) $request->query('evaluator_id');
        $evaluateeId = (int) $request->query('evaluatee_id');

        if (!$evaluatorId || !$evaluateeId) {
            return response()->json(['error' => 'Missing required parameters'], 400);
        }

        return response()->json([
            'responses' => $this->reports->evaluatorEvaluateeDetails(
                $evaluatorId,
                $evaluateeId,
                $kind,
                $filters['period_id'],
                $filters['fiscal_year_id']
            ),
        ]);
    }

    private function pivotExport(Request $request, array $rows, array $columnNames, string $filename)
    {
        $columns = $this->reports->visibleColumns($columnNames, $request);

        return $this->csv($filename, array_merge(['Evaluator Branch', 'Evaluator Name'], $columns), function ($out) use ($rows, $columns) {
            foreach ($rows as $row) {
                fputcsv($out, array_merge(
                    [$row['evaluator_branch'] ?? '', $row['evaluator_name'] ?? ''],
                    array_map(fn ($column) => $row[$column] ?? '', $columns)
                ));
            }
        });
    }

    private function csv(string $filename, array $headers, callable $writer)
    {
        return response()->stream(function () use ($headers, $writer) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, $headers);
            $writer($out);
            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
