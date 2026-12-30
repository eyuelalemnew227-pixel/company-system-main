<?php

namespace App\Http\Controllers\Eval;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Department;
use App\Models\EvaluationPeriod;
use App\Models\EvalQuestionGroup;
use App\Models\EvalResponse;
use App\Models\EvalUnit;
use App\Models\FiscalYear;
use App\Services\Eval\EvalResponseArchiveService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class EvalRecordController extends Controller
{
    public function __construct(
        private EvalFillController $fill,
        private EvalResponseArchiveService $archive,
    ) {
    }

    public function index(Request $request)
    {
        $fiscalYearId = $request->fiscal_year_id;
        $periodId = $request->eval_period_id;

        if ($fiscalYearId === 'all' || $fiscalYearId === '') {
            $fiscalYearId = null;
        }
        if ($periodId === 'all' || $periodId === '') {
            $periodId = null;
        }

        $responses = EvalResponse::query()
            ->with([
                'period:id,evaluation_period_name,fiscal_year_id',
                'group:id,name,purpose,eval_unit_id,is_head_to_head',
                'group.unit:id,name',
                'evaluator:id,first_name,last_name',
                'evaluatee:id,first_name,last_name,department_id',
                'evaluateePosition:id,title',
                'evaluateeUnit:id,name',
            ])
            ->when($request->search, function ($query, $search) {
                $query->where(function ($inner) use ($search) {
                    $inner->whereHas('evaluatee', function ($employee) use ($search) {
                        $employee->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    })->orWhereHas('evaluator', function ($employee) use ($search) {
                        $employee->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    })->orWhereHas('evaluateeUnit', fn ($unit) => $unit->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($periodId, fn ($query) => $query->where('eval_period_id', $periodId))
            ->when(!$periodId && $fiscalYearId, function ($query) use ($fiscalYearId) {
                $query->whereIn('eval_period_id', EvaluationPeriod::where('fiscal_year_id', $fiscalYearId)->pluck('id'));
            })
            ->when($request->eval_unit_id && $request->eval_unit_id !== 'all', function ($query) use ($request) {
                $unitId = $request->eval_unit_id;
                if ($unitId === 'head_to_head') {
                    $query->whereHas('group', fn ($group) => $group->where('is_head_to_head', true));

                    return;
                }

                $query->where(function ($inner) use ($unitId) {
                    $inner->whereHas('group', fn ($group) => $group->where('eval_unit_id', $unitId))
                        ->orWhere(function ($headToHead) use ($unitId) {
                            $headToHead->whereHas('group', fn ($group) => $group->where('is_head_to_head', true))
                                ->where(function ($positions) use ($unitId) {
                                    $positions->whereHas('evaluateePosition', fn ($position) => $position->where('eval_unit_id', $unitId))
                                        ->orWhereHas('evaluatorPosition', fn ($position) => $position->where('eval_unit_id', $unitId));
                                });
                        });
                });
            })
            ->when($request->branch_id && $request->branch_id !== 'all', fn ($query) => $query->where('branch_id', $request->branch_id))
            ->when($request->department_id && $request->department_id !== 'all', function ($query) use ($request) {
                $query->whereHas('evaluatee', fn ($employee) => $employee->where('department_id', $request->department_id));
            })
            ->when($request->purpose && $request->purpose !== 'all', function ($query) use ($request) {
                $query->whereHas('group', fn ($group) => $group->where('purpose', $request->purpose));
            })
            ->latest('submitted_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('evaluation/records/index', [
            'responses' => $responses,
            'periods' => EvaluationPeriod::orderByDesc('id')->get(['id', 'evaluation_period_name', 'fiscal_year_id'])->map(fn (EvaluationPeriod $period) => [
                'id' => $period->id,
                'name' => $period->evaluation_period_name,
                'fiscal_year_id' => $period->fiscal_year_id,
            ]),
            'fiscalYears' => FiscalYear::orderByDesc('id')->get(['id', 'name']),
            'units' => EvalUnit::orderBy('name')->get(['id', 'name']),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'purposes' => EvalQuestionGroup::PURPOSES,
            'request' => $request->only('search', 'fiscal_year_id', 'eval_period_id', 'eval_unit_id', 'status', 'branch_id', 'department_id', 'purpose'),
        ]);
    }

    public function show(EvalResponse $evalResponse)
    {
        return Inertia::render('evaluation/records/show', [
            'response' => $this->fill->responsePayload($evalResponse),
        ]);
    }

    public function edit(EvalResponse $evalResponse)
    {
        $evalResponse->load(['period:id,evaluation_period_name', 'group:id,name,purpose', 'evaluator:id,first_name,last_name', 'evaluatee:id,first_name,last_name', 'evaluateePosition:id,title', 'evaluateeUnit:id,name', 'evaluatorPosition:id,title', 'scores']);

        return Inertia::render('evaluation/records/edit', [
            'response' => [
                'id' => $evalResponse->id,
                'comment' => $evalResponse->comment,
                'status' => 'submitted',
                'period' => $evalResponse->period?->evaluation_period_name,
                'group' => $evalResponse->group?->name,
                'purpose' => $evalResponse->group?->purposeLabel(),
                'evaluator' => trim(($evalResponse->evaluator?->first_name ?? '') . ' ' . ($evalResponse->evaluator?->last_name ?? '')),
                'evaluatee' => $evalResponse->evaluateeLabel(),
                'evaluatee_position' => $evalResponse->isDepartmentEvaluation() ? 'Department' : $evalResponse->evaluateePosition?->title,
                'evaluator_position' => $evalResponse->evaluatorPosition?->title,
                'scores' => $evalResponse->scores->map(fn ($score) => [
                    'id' => $score->id,
                    'question_text' => $score->question_text,
                    'weight' => $score->weight,
                    'score' => $score->score,
                ])->values(),
            ],
        ]);
    }

    public function update(Request $request, EvalResponse $evalResponse)
    {
        $evalResponse->load('scores');
        $scoreIds = $evalResponse->scores->pluck('id')->all();

        $validated = $request->validate([
            'comment' => 'nullable|string',
            'scores' => 'required|array',
            'scores.*.id' => 'required|integer',
            'scores.*.score' => 'required|integer|min:1|max:5',
        ]);

        $submittedIds = collect($validated['scores'])->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();
        if ($submittedIds->all() !== collect($scoreIds)->sort()->values()->all()) {
            return back()->withErrors(['scores' => 'Score every question in this evaluation.']);
        }

        DB::transaction(function () use ($evalResponse, $validated) {
            $weightTotal = 0;
            $weighted = 0;

            foreach ($evalResponse->scores as $score) {
                $nextScore = (int) collect($validated['scores'])->firstWhere('id', $score->id)['score'];
                $weight = (float) ($score->weight ?: 1);
                $weightTotal += $weight;
                $weighted += $nextScore * $weight;
                $score->update(['score' => $nextScore]);
            }

            $evalResponse->update([
                'comment' => $validated['comment'] ?? null,
                'total_score' => $weightTotal > 0 ? round($weighted / $weightTotal, 2) : null,
            ]);
        });

        return redirect()->route('evaluation.records.show', $evalResponse)->with('message', 'Evaluation record updated.');
    }

    public function destroy(Request $request, EvalResponse $evalResponse)
    {
        $this->archive->archive($evalResponse, (int) $request->user()->id);

        return redirect()->route('evaluation.records.index')->with('message', 'Evaluation record deleted.');
    }
}
