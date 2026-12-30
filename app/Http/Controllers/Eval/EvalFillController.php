<?php

namespace App\Http\Controllers\Eval;

use App\Http\Controllers\Controller;
use App\Models\EvaluationPeriod;
use App\Models\EvalQuestionGroup;
use App\Models\EvalResponse;
use App\Models\EvalUnit;
use App\Services\Eval\EvalFillTaskService;
use App\Services\Eval\EvalResponseArchiveService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class EvalFillController extends Controller
{
    public function __construct(
        private EvalFillTaskService $tasks,
        private EvalResponseArchiveService $archive,
    ) {
    }

    public function index(Request $request)
    {
        $tasks = $this->tasks->tasksForUser($request->user());

        return Inertia::render('evaluation/fill/index', [
            'tasks' => $tasks,
            'periods' => EvaluationPeriod::where('status', 'active')->orderByDesc('id')->get(['id', 'evaluation_period_name'])->map(fn (EvaluationPeriod $period) => [
                'id' => $period->id,
                'name' => $period->evaluation_period_name,
            ]),
            'hasEmployee' => (bool) $request->user()->employee_id,
            'request' => $request->only('search', 'eval_period_id', 'status', 'branch_id'),
        ]);
    }

    public function show(Request $request, EvaluationPeriod $evalPeriod, EvalQuestionGroup $evalQuestionGroup, int $evaluateeAssignment)
    {
        abort_unless($evalPeriod->status === 'active', 403, 'This evaluation period is not active.');

        $task = $this->tasks->findTaskForUser($request->user(), $evalPeriod->id, $evalQuestionGroup->id, $evaluateeAssignment);
        abort_unless($task, 403, 'You are not assigned to fill this evaluation.');

        if ($task['status'] === 'submitted' && $task['response_id']) {
            return redirect()->route('evaluation.fill.history.show', $task['response_id']);
        }

        return $this->fillForm($evalPeriod, $evalQuestionGroup, $task);
    }

    public function showUnit(Request $request, EvaluationPeriod $evalPeriod, EvalQuestionGroup $evalQuestionGroup, EvalUnit $evalUnit)
    {
        abort_unless($evalPeriod->status === 'active', 403, 'This evaluation period is not active.');

        $task = $this->tasks->findUnitTaskForUser($request->user(), $evalPeriod->id, $evalQuestionGroup->id, $evalUnit->id);
        abort_unless($task, 403, 'You are not assigned to fill this evaluation.');

        if ($task['status'] === 'submitted' && $task['response_id']) {
            return redirect()->route('evaluation.fill.history.show', $task['response_id']);
        }

        return $this->fillForm($evalPeriod, $evalQuestionGroup, $task);
    }

    public function store(Request $request, EvaluationPeriod $evalPeriod, EvalQuestionGroup $evalQuestionGroup, int $evaluateeAssignment)
    {
        abort_unless($evalPeriod->status === 'active', 403, 'This evaluation period is not active.');

        $task = $this->tasks->findTaskForUser($request->user(), $evalPeriod->id, $evalQuestionGroup->id, $evaluateeAssignment);
        abort_unless($task, 403, 'You are not assigned to fill this evaluation.');
        abort_if($task['status'] === 'submitted' || $this->alreadySubmitted($request, $evalPeriod, $evalQuestionGroup, $task), 403, 'This evaluation is already submitted.');

        $evalQuestionGroup->load('questions');
        abort_if($evalQuestionGroup->questions->isEmpty(), 403, 'This question group has no questions.');
        $questionIds = $evalQuestionGroup->questions->pluck('id')->all();

        $validated = $request->validate([
            'comment' => 'nullable|string',
            'scores' => 'required|array',
            'scores.*.question_id' => 'required|integer',
            'scores.*.score' => 'required|integer|min:1|max:5',
        ]);

        $submittedIds = collect($validated['scores'])->pluck('question_id')->map(fn ($id) => (int) $id)->sort()->values();
        if ($submittedIds->all() !== collect($questionIds)->sort()->values()->all()) {
            return back()->withErrors(['scores' => 'Score every question in this group.']);
        }

        return $this->storeTask($request, $evalPeriod, $evalQuestionGroup, $task, $validated);
    }

    public function storeUnit(Request $request, EvaluationPeriod $evalPeriod, EvalQuestionGroup $evalQuestionGroup, EvalUnit $evalUnit)
    {
        abort_unless($evalPeriod->status === 'active', 403, 'This evaluation period is not active.');

        $task = $this->tasks->findUnitTaskForUser($request->user(), $evalPeriod->id, $evalQuestionGroup->id, $evalUnit->id);
        abort_unless($task, 403, 'You are not assigned to fill this evaluation.');
        abort_if($task['status'] === 'submitted' || $this->alreadySubmitted($request, $evalPeriod, $evalQuestionGroup, $task), 403, 'This evaluation is already submitted.');

        $evalQuestionGroup->load('questions');
        abort_if($evalQuestionGroup->questions->isEmpty(), 403, 'This question group has no questions.');
        $questionIds = $evalQuestionGroup->questions->pluck('id')->all();

        $validated = $request->validate([
            'comment' => 'nullable|string',
            'scores' => 'required|array',
            'scores.*.question_id' => 'required|integer',
            'scores.*.score' => 'required|integer|min:1|max:5',
        ]);

        $submittedIds = collect($validated['scores'])->pluck('question_id')->map(fn ($id) => (int) $id)->sort()->values();
        if ($submittedIds->all() !== collect($questionIds)->sort()->values()->all()) {
            return back()->withErrors(['scores' => 'Score every question in this group.']);
        }

        return $this->storeTask($request, $evalPeriod, $evalQuestionGroup, $task, $validated);
    }

    public function history(Request $request)
    {
        $responses = EvalResponse::query()
            ->with(['period:id,evaluation_period_name,status', 'group:id,name,purpose', 'evaluatee:id,first_name,last_name,employee_code', 'evaluateePosition:id,title', 'evaluateeUnit:id,name'])
            ->where('evaluator_employee_id', $request->user()->employee_id)
            ->when($request->search, function ($query, $search) {
                $query->where(function ($inner) use ($search) {
                    $inner->whereHas('evaluatee', function ($employee) use ($search) {
                        $employee->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    })->orWhereHas('evaluateeUnit', fn ($unit) => $unit->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('submitted_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('evaluation/fill/history', [
            'responses' => $responses,
            'purposes' => EvalQuestionGroup::PURPOSES,
            'request' => $request->only('search'),
        ]);
    }

    public function showHistory(Request $request, EvalResponse $evalResponse)
    {
        abort_unless((int) $evalResponse->evaluator_employee_id === (int) $request->user()->employee_id, 403);

        return Inertia::render('evaluation/fill/view', [
            'response' => $this->responsePayload($evalResponse),
        ]);
    }

    public function editHistory(Request $request, EvalResponse $evalResponse)
    {
        if ($denied = $this->authorizeEvaluatorChange($request, $evalResponse)) {
            return $denied;
        }

        $evalResponse->load(['period:id,evaluation_period_name', 'group:id,name,purpose', 'evaluatee:id,first_name,last_name', 'evaluateePosition:id,title', 'evaluateeUnit:id,name', 'evaluatorPosition:id,title', 'scores']);

        return Inertia::render('evaluation/fill/edit', [
            'response' => [
                'id' => $evalResponse->id,
                'comment' => $evalResponse->comment,
                'period' => $evalResponse->period?->evaluation_period_name,
                'group' => $evalResponse->group?->name,
                'purpose' => $evalResponse->group?->purposeLabel(),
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

    public function updateHistory(Request $request, EvalResponse $evalResponse)
    {
        if ($denied = $this->authorizeEvaluatorChange($request, $evalResponse)) {
            return $denied;
        }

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

        return redirect()->route('evaluation.fill.history.show', $evalResponse)->with('message', 'Evaluation updated.');
    }

    public function destroyHistory(Request $request, EvalResponse $evalResponse)
    {
        if ($denied = $this->authorizeEvaluatorChange($request, $evalResponse)) {
            return $denied;
        }

        $this->archive->archive($evalResponse, (int) $request->user()->id);

        return redirect()->route('evaluation.fill.history')->with('message', 'Evaluation cancelled and moved to Deleted Records. You can fill it again.');
    }

    public function responsePayload(EvalResponse $evalResponse): array
    {
        $evalResponse->load([
            'period:id,evaluation_period_name,status',
            'group:id,name,purpose',
            'evaluator:id,first_name,last_name,employee_code',
            'evaluatee:id,first_name,last_name,employee_code',
            'evaluateeUnit:id,name',
            'evaluatorPosition:id,title',
            'evaluateePosition:id,title',
            'scores',
        ]);

        return [
            'id' => $evalResponse->id,
            'period' => $evalResponse->period?->evaluation_period_name,
            'group' => $evalResponse->group?->name,
            'purpose' => EvalQuestionGroup::PURPOSES[$evalResponse->group?->purpose] ?? $evalResponse->group?->purpose,
            'evaluator' => trim(($evalResponse->evaluator?->first_name ?? '') . ' ' . ($evalResponse->evaluator?->last_name ?? '')),
            'evaluatee' => $evalResponse->evaluateeLabel(),
            'evaluator_position' => $evalResponse->evaluatorPosition?->title,
            'evaluatee_position' => $evalResponse->isDepartmentEvaluation() ? 'Department' : $evalResponse->evaluateePosition?->title,
            'is_department' => $evalResponse->isDepartmentEvaluation(),
            'comment' => $evalResponse->comment,
            'total_score' => $evalResponse->total_score,
            'status' => 'submitted',
            'accepted_at' => optional($evalResponse->accepted_at)?->toDateTimeString(),
            'rejected_at' => optional($evalResponse->rejected_at)?->toDateTimeString(),
            'rejection_reason' => $evalResponse->rejection_reason,
            'period_is_active' => $evalResponse->period?->status === 'active',
            'is_editable' => $this->canEvaluatorChange($evalResponse),
            'submitted_at' => optional($evalResponse->submitted_at)?->toDateTimeString(),
            'scores' => $evalResponse->scores,
        ];
    }

    private function authorizeEvaluatorChange(Request $request, EvalResponse $evalResponse)
    {
        abort_unless((int) $evalResponse->evaluator_employee_id === (int) $request->user()->employee_id, 403);

        $evalResponse->loadMissing('period');

        if (!$this->canEvaluatorChange($evalResponse)) {
            return redirect()->route('evaluation.fill.history.show', $evalResponse)
                ->with('error', 'This evaluation can no longer be edited or cancelled.');
        }

        return null;
    }

    private function canEvaluatorChange(EvalResponse $evalResponse): bool
    {
        $evalResponse->loadMissing('period');

        return $evalResponse->period?->status === 'active';
    }

    private function fillForm(EvaluationPeriod $evalPeriod, EvalQuestionGroup $evalQuestionGroup, array $task)
    {
        $evalQuestionGroup->load(['questions', 'evaluatorPosition', 'evaluateePosition', 'evaluateeUnit', 'unit']);
        abort_if($evalQuestionGroup->questions->isEmpty(), 403, 'This question group has no questions.');

        return Inertia::render('evaluation/fill/show', [
            'task' => $task,
            'period' => [
                'id' => $evalPeriod->id,
                'name' => $evalPeriod->evaluation_period_name,
            ],
            'group' => [
                'id' => $evalQuestionGroup->id,
                'name' => $evalQuestionGroup->name,
                'purpose_label' => $evalQuestionGroup->isHeadToHead() ? 'Department Head-to-head' : $evalQuestionGroup->purposeLabel(),
                'questions' => $evalQuestionGroup->questions->map(fn ($question) => [
                    'id' => $question->id,
                    'question_text' => $question->question_text,
                    'weight' => $question->pivot->weight,
                ])->values(),
            ],
        ]);
    }

    private function alreadySubmitted(Request $request, EvaluationPeriod $evalPeriod, EvalQuestionGroup $evalQuestionGroup, array $task): bool
    {
        return EvalResponse::query()
            ->where('eval_period_id', $evalPeriod->id)
            ->where('eval_question_group_id', $evalQuestionGroup->id)
            ->where('evaluator_employee_id', $request->user()->employee_id)
            ->when(
                !empty($task['evaluatee_unit_id']),
                fn ($query) => $query->where('evaluatee_unit_id', $task['evaluatee_unit_id']),
                fn ($query) => $query->where('evaluatee_employee_id', $task['evaluatee_employee_id']),
            )
            ->exists();
    }

    private function storeTask(Request $request, EvaluationPeriod $evalPeriod, EvalQuestionGroup $evalQuestionGroup, array $task, array $validated)
    {
        $evalQuestionGroup->load('questions');

        try {
            $response = DB::transaction(function () use ($request, $evalPeriod, $evalQuestionGroup, $task, $validated) {
                $weightTotal = 0;
                $weighted = 0;

                $response = EvalResponse::create([
                    'eval_period_id' => $evalPeriod->id,
                    'eval_question_group_id' => $evalQuestionGroup->id,
                    'evaluator_employee_id' => $request->user()->employee_id,
                    'evaluatee_employee_id' => $task['evaluatee_employee_id'],
                    'evaluator_assignment_id' => $task['evaluator_assignment_id'],
                    'evaluatee_assignment_id' => $task['evaluatee_assignment_id'],
                    'evaluator_position_id' => $task['evaluator_position_id'] ?? $evalQuestionGroup->evaluator_position_id,
                    'evaluatee_position_id' => $task['evaluatee_position_id'] ?? $evalQuestionGroup->evaluatee_position_id,
                    'evaluatee_unit_id' => $task['evaluatee_unit_id'] ?? null,
                    'branch_id' => $task['branch_id'] ?? null,
                    'comment' => $validated['comment'] ?? null,
                    'status' => 'submitted',
                    'submitted_at' => now(),
                ]);

                foreach ($evalQuestionGroup->questions as $question) {
                    $score = (int) collect($validated['scores'])->firstWhere('question_id', $question->id)['score'];
                    $weight = (float) ($question->pivot->weight ?: 1);
                    $weightTotal += $weight;
                    $weighted += $score * $weight;

                    $response->scores()->create([
                        'eval_question_id' => $question->id,
                        'question_text' => $question->question_text,
                        'weight' => $weight,
                        'score' => $score,
                    ]);
                }

                $response->update([
                    'total_score' => $weightTotal > 0 ? round($weighted / $weightTotal, 2) : null,
                ]);

                return $response;
            });
        } catch (QueryException) {
            abort(403, 'This evaluation is already submitted.');
        }

        return redirect()->route('evaluation.fill.history.show', $response)->with('message', 'Evaluation submitted.');
    }
}
