<?php

namespace App\Http\Controllers\Eval;

use App\Http\Controllers\Controller;
use App\Models\EvaluationPeriod;
use App\Models\EvalResponse;
use App\Models\EvalUnit;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EvalReportController extends Controller
{
    public function index(Request $request)
    {
        $requestedPeriod = $request->query('eval_period_id');
        $periodId = $requestedPeriod === 'all'
            ? null
            : ($request->integer('eval_period_id') ?: EvaluationPeriod::where('status', 'active')->latest('id')->value('id'));
        $unitId = $request->eval_unit_id && $request->eval_unit_id !== 'all' ? (int) $request->eval_unit_id : null;

        $rows = EvalResponse::query()
            ->with([
                'evaluatee:id,first_name,last_name,employee_code',
                'evaluateePosition:id,title,eval_unit_id',
                'evaluateePosition.unit:id,name',
                'evaluateeUnit:id,name',
            ])
            ->when($periodId, fn ($query) => $query->where('eval_period_id', $periodId))
            ->when($unitId, function ($query) use ($unitId) {
                $query->where(function ($inner) use ($unitId) {
                    $inner->where('evaluatee_unit_id', $unitId)
                        ->orWhereHas('evaluateePosition', fn ($position) => $position->where('eval_unit_id', $unitId));
                });
            })
            ->get()
            ->groupBy(fn (EvalResponse $response) => $response->evaluatee_unit_id
                ? 'unit:' . $response->evaluatee_unit_id
                : $response->evaluatee_employee_id . ':' . $response->evaluatee_position_id)
            ->map(function ($group) {
                $first = $group->first();

                if ($first->isDepartmentEvaluation()) {
                    return [
                        'evaluatee' => $first->evaluateeUnit?->name ?? 'Department',
                        'employee_code' => null,
                        'position' => 'Department',
                        'unit' => $first->evaluateeUnit?->name,
                        'evaluations' => $group->count(),
                        'average_score' => round($group->avg('total_score'), 2),
                    ];
                }

                return [
                    'evaluatee' => trim(($first->evaluatee?->first_name ?? '') . ' ' . ($first->evaluatee?->last_name ?? '')),
                    'employee_code' => $first->evaluatee?->employee_code,
                    'position' => $first->evaluateePosition?->title,
                    'unit' => $first->evaluateePosition?->unit?->name,
                    'evaluations' => $group->count(),
                    'average_score' => round($group->avg('total_score'), 2),
                ];
            })
            ->sortBy('evaluatee')
            ->values();

        return Inertia::render('evaluation/reports/index', [
            'rows' => $rows,
            'periods' => EvaluationPeriod::orderByDesc('id')->get(['id', 'evaluation_period_name'])->map(fn (EvaluationPeriod $period) => [
                'id' => $period->id,
                'name' => $period->evaluation_period_name,
            ]),
            'units' => EvalUnit::orderBy('name')->get(['id', 'name']),
            'request' => [
                'eval_period_id' => $requestedPeriod === 'all' ? 'all' : $periodId,
                'eval_unit_id' => $request->eval_unit_id ?? 'all',
            ],
        ]);
    }
}
