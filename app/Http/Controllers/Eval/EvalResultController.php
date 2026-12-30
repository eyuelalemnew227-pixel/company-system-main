<?php

namespace App\Http\Controllers\Eval;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EvalQuestionGroup;
use App\Models\EvalResponse;
use App\Models\EvalUnit;
use App\Services\Eval\EvalUnitHeadService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EvalResultController extends Controller
{
    public function __construct(
        private EvalFillController $fill,
        private EvalUnitHeadService $unitHeads,
    ) {
    }

    public function index(Request $request)
    {
        $employeeId = $request->user()->employee_id;
        $employee = $employeeId ? Employee::with('department:id,name')->find($employeeId) : null;
        $memberUnitIds = $employeeId ? $this->unitHeads->memberUnitIds($employeeId) : collect();

        $responses = EvalResponse::query()
            ->with(['period:id,evaluation_period_name', 'group:id,purpose', 'evaluateePosition:id,title', 'evaluateeUnit:id,name'])
            ->when($employeeId, function ($query) use ($employeeId, $memberUnitIds) {
                $query->where(function ($inner) use ($employeeId, $memberUnitIds) {
                    $inner->where('evaluatee_employee_id', $employeeId);
                    if ($memberUnitIds->isNotEmpty()) {
                        $inner->orWhereIn('evaluatee_unit_id', $memberUnitIds);
                    }
                });
            }, fn ($query) => $query->whereRaw('1 = 0'))
            ->latest('submitted_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('evaluation/results/index', [
            'responses' => $responses,
            'purposes' => EvalQuestionGroup::PURPOSES,
            'hasEmployee' => (bool) $employeeId,
            'kpi' => $this->kpiForEmployee($employee, $memberUnitIds),
        ]);
    }

    public function show(Request $request, EvalResponse $evalResponse)
    {
        $this->authorizeView($request, $evalResponse);

        $payload = $this->fill->responsePayload($evalResponse);
        unset($payload['evaluator'], $payload['evaluator_position'], $payload['group']);
        $payload['can_review'] = false;

        return Inertia::render('evaluation/results/show', [
            'response' => $payload,
        ]);
    }

    public function accept(Request $request, EvalResponse $evalResponse)
    {
        $this->authorizeView($request, $evalResponse);

        return redirect()->route('evaluation.results.show', $evalResponse)
            ->with('message', 'Submitted evaluations are counted without approval.');
    }

    public function reject(Request $request, EvalResponse $evalResponse)
    {
        $this->authorizeView($request, $evalResponse);

        return redirect()->route('evaluation.results.show', $evalResponse)
            ->with('message', 'Submitted evaluations are counted without approval.');
    }

    private function kpiForEmployee(?Employee $employee, $memberUnitIds): array
    {
        $personalAvg = null;
        $departmentAvg = null;
        $departmentName = 'N/A';

        if ($employee) {
            $personalAvg = $this->averageScore(
                EvalResponse::query()->where('evaluatee_employee_id', $employee->id)
            );

            if ($memberUnitIds->isNotEmpty()) {
                $departmentAvg = $this->averageScore(
                    EvalResponse::query()->whereIn('evaluatee_unit_id', $memberUnitIds)
                );
                $departmentName = EvalUnit::query()
                    ->whereIn('id', $memberUnitIds)
                    ->orderBy('name')
                    ->pluck('name')
                    ->implode(', ') ?: 'N/A';
            }
        }

        $combinedAvg = null;
        if ($personalAvg !== null && $departmentAvg !== null) {
            $combinedAvg = round(($personalAvg + $departmentAvg) / 2, 2);
        } elseif ($personalAvg !== null) {
            $combinedAvg = $personalAvg;
        } elseif ($departmentAvg !== null) {
            $combinedAvg = $departmentAvg;
        }

        return [
            'personal_avg_score' => $personalAvg,
            'department_avg_score' => $departmentAvg,
            'combined_avg_score' => $combinedAvg,
            'department_name' => $departmentName,
        ];
    }

    private function averageScore($query): ?float
    {
        $average = $query->whereNotNull('total_score')->avg('total_score');

        return $average !== null ? round((float) $average, 2) : null;
    }

    private function authorizeView(Request $request, EvalResponse $evalResponse): void
    {
        $employeeId = (int) $request->user()->employee_id;

        if ($evalResponse->isDepartmentEvaluation()) {
            abort_unless($this->unitHeads->isMemberOfUnit($employeeId, $evalResponse->evaluatee_unit_id), 403);

            return;
        }

        abort_unless((int) $evalResponse->evaluatee_employee_id === $employeeId, 403);
    }
}
