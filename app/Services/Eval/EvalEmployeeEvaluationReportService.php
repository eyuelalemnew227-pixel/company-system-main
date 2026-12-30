<?php

namespace App\Services\Eval;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\EvaluationCategory;
use App\Models\EvaluationPeriod;
use App\Models\EvalPosition;
use App\Models\EvalPositionAssignment;
use App\Models\EvalResponse;
use App\Models\EvalUnit;
use App\Models\FiscalYear;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class EvalEmployeeEvaluationReportService
{
    public const HEAD_OFFICE_COLUMNS = [
        'Peer to Peer Evaluation',
        'Bottom Up Evaluation',
        'Top Down Evaluation',
        'Department to Department',
    ];

    private ?Collection $assignmentCache = null;

    public function filterOptions(): array
    {
        return [
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'units' => EvalUnit::orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'fiscalYears' => FiscalYear::orderByDesc('id')->get(['id', 'name']),
            'periods' => EvaluationPeriod::orderByDesc('id')->get(['id', 'evaluation_period_name', 'fiscal_year_id']),
        ];
    }

    public function resolveFilters(Request $request): array
    {
        $periods = EvaluationPeriod::orderByDesc('id')->get(['id', 'evaluation_period_name', 'fiscal_year_id']);
        $branchId = $this->nullableId($request->query('branch_id'));
        $unitId = $this->nullableId($request->query('eval_unit_id'));
        $fiscalYearId = $this->nullableId($request->query('fiscal_year_id'));
        $periodId = $this->nullableId($request->query('period_id'));

        if (!$request->has('fiscal_year_id') && !$request->has('period_id')) {
            $selectedPeriod = $periods->first();
            $periodId = $selectedPeriod?->id;
            $fiscalYearId = $selectedPeriod?->fiscal_year_id;
        } elseif ($fiscalYearId && !$request->has('period_id')) {
            $selectedPeriod = $periods->firstWhere('fiscal_year_id', $fiscalYearId);
            $periodId = $selectedPeriod?->id;
        } elseif ($periodId && !$fiscalYearId) {
            $fiscalYearId = $periods->firstWhere('id', $periodId)?->fiscal_year_id;
        }

        return [
            'branch_id' => $branchId,
            'eval_unit_id' => $unitId,
            'fiscal_year_id' => $fiscalYearId,
            'period_id' => $periodId,
            'request' => [
                'branch_id' => $branchId ? (string) $branchId : ($request->query('branch_id') === 'all' ? 'all' : ''),
                'eval_unit_id' => $unitId ? (string) $unitId : ($request->query('eval_unit_id') === 'all' ? 'all' : ''),
                'fiscal_year_id' => $fiscalYearId ? (string) $fiscalYearId : ($request->query('fiscal_year_id') === 'all' ? 'all' : ''),
                'period_id' => $periodId ? (string) $periodId : ($request->query('period_id') === 'all' ? 'all' : ''),
            ],
        ];
    }

    public function headOfficeRows(?int $branchId, ?int $unitId, ?int $periodId, ?int $fiscalYearId): array
    {
        $responses = $this->submittedResponses($periodId, $fiscalYearId)
            ->filter(fn (EvalResponse $response) => $this->isHeadOfficeResponse($response));

        $assignments = $this->activeAssignments();
        $weights = $this->categoryWeights();
        $departmentScores = $this->departmentScoresByUnit($responses);
        $employeeScores = [];

        foreach ($responses as $response) {
            if ($response->isDepartmentEvaluation()) {
                continue;
            }

            $column = $this->headOfficeColumn($response);
            if (!$column || !$response->evaluatee_employee_id) {
                continue;
            }

            $employeeScores[$response->evaluatee_employee_id][$column][] = $this->responseScore($response);
        }

        $employeeIds = collect(array_keys($employeeScores));
        foreach ($departmentScores as $unitScores) {
            $employeeIds = $employeeIds->merge(
                $assignments->where('position.eval_unit_id', $unitScores['unit_id'])->pluck('employee_id')
            );
        }

        $employees = Employee::query()
            ->with(['branch:id,name', 'department:id,name'])
            ->whereIn('id', $employeeIds->unique()->filter())
            ->get()
            ->keyBy('id');

        $rows = [];
        foreach ($employees as $employee) {
            $assignment = $this->preferredAssignment($assignments, $employee->id, $unitId, $branchId);
            if ($unitId && (!$assignment || (int) $assignment->position?->eval_unit_id !== $unitId)) {
                continue;
            }
            if ($branchId && !$this->employeeMatchesBranch($employee, $assignment, $branchId)) {
                continue;
            }

            $row = [
                'employee_id' => $employee->id,
                'eval_unit_id' => $assignment?->position?->eval_unit_id,
                'department' => $assignment?->position?->unit?->name ?? $employee->department?->name ?? '—',
                'employee_name' => $this->employeeName($employee),
            ];

            foreach (self::HEAD_OFFICE_COLUMNS as $column) {
                $row[$column] = null;
            }

            foreach ($employeeScores[$employee->id] ?? [] as $column => $scores) {
                $row[$column] = round(array_sum($scores) / count($scores), 2);
            }

            $unitKey = $assignment?->position?->eval_unit_id;
            if ($unitKey && isset($departmentScores[$unitKey])) {
                $row['Department to Department'] = $departmentScores[$unitKey]['avg_score'];
            }

            $weightedSum = 0;
            $weightTotal = 0;
            $hasScore = false;
            foreach (self::HEAD_OFFICE_COLUMNS as $column) {
                if ($row[$column] !== null) {
                    $hasScore = true;
                    $weight = $weights[$column] ?? 0;
                    $weightedSum += $row[$column] * $weight;
                    $weightTotal += $weight;
                }
            }

            if (!$hasScore) {
                continue;
            }

            $row['overall_avg'] = $weightTotal > 0 ? round((($weightedSum / $weightTotal) / 5) * 100, 2) : null;
            $row['has_sufficient_data'] = $weightTotal > 0;
            $rows[] = $row;
        }

        usort($rows, fn ($a, $b) => [$a['department'], $a['employee_name']] <=> [$b['department'], $b['employee_name']]);

        return $rows;
    }

    public function headOfficeDetails(int $employeeId, string $evaluationName, ?int $periodId, ?int $fiscalYearId): array
    {
        $responses = $this->submittedResponses($periodId, $fiscalYearId)
            ->filter(fn (EvalResponse $response) => $this->isHeadOfficeResponse($response));

        if ($evaluationName === 'Department to Department') {
            $unitIds = $this->activeAssignments()
                ->where('employee_id', $employeeId)
                ->pluck('position.eval_unit_id')
                ->filter()
                ->unique();

            $responses = $responses->filter(
                fn (EvalResponse $response) => $response->isDepartmentEvaluation()
                    && $unitIds->contains($response->evaluatee_unit_id)
            );
        } else {
            $responses = $responses->filter(
                fn (EvalResponse $response) => (int) $response->evaluatee_employee_id === $employeeId
                    && $this->headOfficeColumn($response) === $evaluationName
            );
        }

        return $this->detailPayload($responses);
    }

    public function branchManagerRows(?int $branchId, ?int $periodId, ?int $fiscalYearId): array
    {
        $responses = $this->submittedResponses($periodId, $fiscalYearId)
            ->filter(fn (EvalResponse $response) => $this->isBranchManagerEvaluation($response));

        $departmentNames = $responses
            ->map(fn (EvalResponse $response) => $this->evaluatorUnitName($response))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $grouped = [];
        foreach ($responses as $response) {
            $employeeId = $response->evaluatee_employee_id;
            $department = $this->evaluatorUnitName($response);
            if (!$employeeId || !$department) {
                continue;
            }

            $grouped[$employeeId]['employee'] = $response->evaluatee;
            $grouped[$employeeId]['branch'] = $response->branch?->name
                ?? $response->evaluatee?->branch?->name
                ?? '—';
            $grouped[$employeeId]['scores'][$department][] = $this->responseScore($response);
        }

        $rows = [];
        foreach ($grouped as $employeeId => $data) {
            $employee = $data['employee'];
            if ($branchId && (int) ($employee?->branch_id ?? 0) !== $branchId && !$this->assignmentMatchesBranch($employeeId, $branchId)) {
                continue;
            }

            $row = [
                'employee_id' => $employeeId,
                'branch' => $data['branch'],
                'manager_name' => $this->employeeName($employee),
            ];
            foreach ($departmentNames as $name) {
                $scores = $data['scores'][$name] ?? [];
                $row[$name] = $scores ? round(array_sum($scores) / count($scores), 2) : null;
            }
            $rows[] = $row;
        }

        usort($rows, fn ($a, $b) => [$a['branch'], $a['manager_name']] <=> [$b['branch'], $b['manager_name']]);

        return [$rows, $departmentNames];
    }

    public function branchManagerDetails(int $employeeId, ?int $periodId, ?int $fiscalYearId): array
    {
        $responses = $this->submittedResponses($periodId, $fiscalYearId)
            ->filter(fn (EvalResponse $response) => $this->isBranchManagerEvaluation($response)
                && (int) $response->evaluatee_employee_id === $employeeId);

        $byDepartment = $responses
            ->groupBy(fn (EvalResponse $response) => $this->evaluatorUnitName($response) ?: 'Department')
            ->map(function (Collection $group, string $department) {
                $evaluations = $group->map(fn (EvalResponse $response) => [
                    'evaluator_name' => $this->employeeName($response->evaluator),
                    'comment' => $response->comment,
                    'questions' => $response->scores->map(fn ($score) => [
                        'question_id' => $score->id,
                        'question_text' => $score->question_text,
                        'score' => $score->score,
                    ])->values()->all(),
                ])->values()->all();

                $scores = $group->map(fn (EvalResponse $response) => $this->responseScore($response));

                return [
                    'department_name' => $department,
                    'average_score' => $scores->count() ? round($scores->avg(), 2) : 0,
                    'evaluations' => $evaluations,
                ];
            })
            ->values();

        $allScores = $responses->map(fn (EvalResponse $response) => $this->responseScore($response));

        return [
            'overall_average' => $allScores->count() ? round($allScores->avg(), 2) : 0,
            'by_department' => $byDepartment,
        ];
    }

    public function championsRows(?int $branchId, ?int $periodId, ?int $fiscalYearId): array
    {
        return $this->evaluatorPivotRows(
            $this->submittedResponses($periodId, $fiscalYearId)
                ->filter(fn (EvalResponse $response) => $this->isChampionEvaluation($response)),
            $branchId
        );
    }

    public function consolidatedRows(?int $branchId, ?int $periodId, ?int $fiscalYearId): array
    {
        return $this->evaluatorPivotRows(
            $this->submittedResponses($periodId, $fiscalYearId)
                ->filter(fn (EvalResponse $response) => $this->isConsolidatedEvaluation($response)),
            $branchId
        );
    }

    public function evaluatorEvaluateeDetails(int $evaluatorId, int $evaluateeId, string $kind, ?int $periodId, ?int $fiscalYearId): array
    {
        $responses = $this->submittedResponses($periodId, $fiscalYearId)
            ->filter(function (EvalResponse $response) use ($evaluatorId, $evaluateeId, $kind) {
                if ((int) $response->evaluator_employee_id !== $evaluatorId || (int) $response->evaluatee_employee_id !== $evaluateeId) {
                    return false;
                }

                return $kind === 'champions'
                    ? $this->isChampionEvaluation($response)
                    : $this->isConsolidatedEvaluation($response);
            });

        return $this->detailPayload($responses);
    }

    public function visibleColumns(array $allColumns, Request $request): array
    {
        $columnsParam = (string) $request->query('columns', '');
        if ($columnsParam === '') {
            return $allColumns;
        }

        $requested = array_map('trim', explode(',', $columnsParam));
        $visible = array_values(array_intersect($allColumns, $requested));

        return $visible ?: $allColumns;
    }

    private function evaluatorPivotRows(Collection $responses, ?int $branchId): array
    {
        $columnNames = $responses
            ->map(fn (EvalResponse $response) => $this->employeeName($response->evaluatee))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $grouped = [];
        foreach ($responses as $response) {
            $evaluatorId = $response->evaluator_employee_id;
            $evaluateeName = $this->employeeName($response->evaluatee);
            if (!$evaluatorId || $evaluateeName === '') {
                continue;
            }

            $assignment = $this->preferredAssignment($this->activeAssignments(), $evaluatorId, null, $branchId);
            $branchName = $response->branch?->name
                ?? $assignment?->branch?->name
                ?? $response->evaluator?->branch?->name
                ?? '—';

            if ($branchId && !$this->employeeMatchesBranch($response->evaluator, $assignment, $branchId)) {
                continue;
            }

            $grouped[$evaluatorId]['evaluator'] = $response->evaluator;
            $grouped[$evaluatorId]['branch'] = $branchName;
            $grouped[$evaluatorId]['scores'][$evaluateeName][] = $this->responseScore($response);
            $grouped[$evaluatorId]['evaluatee_ids'][$evaluateeName] = $response->evaluatee_employee_id;
        }

        $rows = [];
        foreach ($grouped as $evaluatorId => $data) {
            $row = [
                'evaluator_id' => $evaluatorId,
                'evaluator_branch' => $data['branch'],
                'evaluator_name' => $this->employeeName($data['evaluator']),
                'evaluatee_ids' => $data['evaluatee_ids'],
            ];
            foreach ($columnNames as $name) {
                $scores = $data['scores'][$name] ?? [];
                $row[$name] = $scores ? round(array_sum($scores) / count($scores), 2) : null;
            }
            $rows[] = $row;
        }

        usort($rows, fn ($a, $b) => [$a['evaluator_branch'], $a['evaluator_name']] <=> [$b['evaluator_branch'], $b['evaluator_name']]);

        return [$rows, $columnNames];
    }

    private function submittedResponses(?int $periodId, ?int $fiscalYearId): Collection
    {
        $periodIds = [];
        if (!$periodId && $fiscalYearId) {
            $periodIds = EvaluationPeriod::where('fiscal_year_id', $fiscalYearId)->pluck('id')->all();
        }

        return EvalResponse::query()
            ->with([
                'group:id,name,purpose,is_head_to_head,eval_unit_id',
                'group.unit:id,name',
                'evaluator:id,first_name,last_name,branch_id',
                'evaluator.branch:id,name',
                'evaluatee:id,first_name,last_name,branch_id,department_id',
                'evaluatee.branch:id,name',
                'evaluatee.department:id,name',
                'evaluatorPosition:id,title,eval_unit_id',
                'evaluatorPosition.unit:id,name',
                'evaluateePosition:id,title,eval_unit_id',
                'evaluateePosition.unit:id,name',
                'evaluateeUnit:id,name',
                'branch:id,name',
                'scores',
            ])
            ->when($periodId, fn ($query) => $query->where('eval_period_id', $periodId))
            ->when(!$periodId && $fiscalYearId, function ($query) use ($periodIds) {
                if ($periodIds) {
                    $query->whereIn('eval_period_id', $periodIds);
                } else {
                    $query->whereRaw('1 = 0');
                }
            })
            ->get();
    }

    private function activeAssignments(): Collection
    {
        return $this->assignmentCache ??= EvalPositionAssignment::query()
            ->with(['position.unit:id,name', 'branch:id,name', 'employee:id,first_name,last_name,branch_id'])
            ->whereNull('ends_on')
            ->get();
    }

    private function preferredAssignment(Collection $assignments, int $employeeId, ?int $unitId, ?int $branchId): ?EvalPositionAssignment
    {
        $matches = $assignments->where('employee_id', $employeeId);
        if ($unitId) {
            $unitMatch = $matches->first(fn (EvalPositionAssignment $assignment) => (int) $assignment->position?->eval_unit_id === $unitId);
            if ($unitMatch) {
                return $unitMatch;
            }
        }
        if ($branchId) {
            $branchMatch = $matches->first(fn (EvalPositionAssignment $assignment) => (int) $assignment->branch_id === $branchId);
            if ($branchMatch) {
                return $branchMatch;
            }
        }

        return $matches->first(fn (EvalPositionAssignment $assignment) => $assignment->is_primary) ?? $matches->first();
    }

    private function departmentScoresByUnit(Collection $responses): array
    {
        return $responses
            ->filter(fn (EvalResponse $response) => $response->isDepartmentEvaluation() && $response->evaluatee_unit_id)
            ->groupBy('evaluatee_unit_id')
            ->map(function (Collection $group, $unitId) {
                $scores = $group->map(fn (EvalResponse $response) => $this->responseScore($response));

                return [
                    'unit_id' => (int) $unitId,
                    'avg_score' => round($scores->avg(), 2),
                ];
            })
            ->all();
    }

    private function isHeadOfficeResponse(EvalResponse $response): bool
    {
        if ($this->isBranchManagerEvaluation($response) || $this->isChampionEvaluation($response) || $this->isConsolidatedEvaluation($response)) {
            return false;
        }

        if ($response->isDepartmentEvaluation()) {
            return true;
        }

        return in_array($response->group?->purpose, ['peer', 'bottom_up', 'top_down'], true)
            || (bool) $response->group?->is_head_to_head;
    }

    private function isBranchManagerEvaluation(EvalResponse $response): bool
    {
        return $this->isBranchManager($response->evaluateePosition)
            && $response->group?->purpose === 'cross_department';
    }

    private function isChampionEvaluation(EvalResponse $response): bool
    {
        return $this->isBranchManager($response->evaluatorPosition)
            && $this->titleIs($response->evaluateePosition, 'Department Champion');
    }

    private function isConsolidatedEvaluation(EvalResponse $response): bool
    {
        if (!$this->isBranchManager($response->evaluatorPosition) || !$response->evaluateePosition) {
            return false;
        }

        $title = (string) $response->evaluateePosition->title;
        $unit = (string) $response->evaluateePosition->unit?->name;

        return $this->titleIs($response->evaluateePosition, 'Regional Manager')
            || strcasecmp($unit, 'Production') === 0
            || stripos($title, 'Maintenance') !== false;
    }

    private function headOfficeColumn(EvalResponse $response): ?string
    {
        if ($response->group?->is_head_to_head || $response->group?->purpose === 'peer') {
            return 'Peer to Peer Evaluation';
        }

        return match ($response->group?->purpose) {
            'bottom_up' => 'Bottom Up Evaluation',
            'top_down' => 'Top Down Evaluation',
            default => null,
        };
    }

    private function evaluatorUnitName(EvalResponse $response): ?string
    {
        return $response->evaluatorPosition?->unit?->name
            ?? $response->group?->unit?->name
            ?? null;
    }

    private function responseScore(EvalResponse $response): float
    {
        if ($response->total_score !== null) {
            return (float) $response->total_score;
        }

        $weightTotal = 0;
        $weighted = 0;
        foreach ($response->scores as $score) {
            $weight = (float) ($score->weight ?: 1);
            $weightTotal += $weight;
            $weighted += ((int) $score->score) * $weight;
        }

        return $weightTotal > 0 ? round($weighted / $weightTotal, 2) : 0;
    }

    private function detailPayload(Collection $responses): array
    {
        return $responses->map(fn (EvalResponse $response) => [
            'evaluator' => $this->employeeName($response->evaluator),
            'comment' => $response->comment,
            'questions' => $response->scores->map(fn ($score) => [
                'text' => $score->question_text,
                'score' => $score->score,
            ])->values()->all(),
        ])->values()->all();
    }

    private function categoryWeights(): array
    {
        return EvaluationCategory::query()
            ->whereIn('name', self::HEAD_OFFICE_COLUMNS)
            ->pluck('weight', 'name')
            ->all();
    }

    private function employeeMatchesBranch(?Employee $employee, ?EvalPositionAssignment $assignment, int $branchId): bool
    {
        return (int) ($assignment?->branch_id ?? 0) === $branchId
            || (int) ($employee?->branch_id ?? 0) === $branchId;
    }

    private function assignmentMatchesBranch(int $employeeId, int $branchId): bool
    {
        return $this->activeAssignments()
            ->where('employee_id', $employeeId)
            ->contains(fn (EvalPositionAssignment $assignment) => (int) $assignment->branch_id === $branchId);
    }

    private function isBranchManager(?EvalPosition $position): bool
    {
        return $this->titleIs($position, 'Branch Manager');
    }

    private function titleIs(?EvalPosition $position, string $title): bool
    {
        return $position && strcasecmp((string) $position->title, $title) === 0;
    }

    private function employeeName(?Employee $employee): string
    {
        return trim(($employee?->first_name ?? '') . ' ' . ($employee?->last_name ?? ''));
    }

    private function nullableId(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === 'all') {
            return null;
        }

        return (int) $value ?: null;
    }
}
