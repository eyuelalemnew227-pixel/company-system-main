<?php

namespace App\Http\Controllers\Eval;

use App\Http\Controllers\Controller;
use App\Models\EvaluationType;
use App\Models\EvalPosition;
use App\Models\EvalQuestion;
use App\Models\EvalQuestionGroup;
use App\Models\EvalUnit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EvalQuestionGroupController extends Controller
{
    public const HEAD_TO_HEAD_UNIT = 'head_to_head';

    public function index(Request $request)
    {
        $groups = EvalQuestionGroup::query()
            ->with([
                'unit:id,name',
                'evaluatorPosition:id,title',
                'evaluateePosition:id,title',
                'evaluateeUnit:id,name',
                'evaluatorHeads:id,title',
                'evaluateeHeads:id,title',
            ])
            ->withCount('questions')
            ->when($request->search, fn ($query, $search) => $query->where('name', 'like', "%{$search}%"))
            ->when($request->eval_unit_id === self::HEAD_TO_HEAD_UNIT, fn ($query) => $query->where('is_head_to_head', true))
            ->when($request->eval_unit_id && $request->eval_unit_id !== 'all' && $request->eval_unit_id !== self::HEAD_TO_HEAD_UNIT, fn ($query) => $query->where('eval_unit_id', $request->eval_unit_id))
            ->when($request->purpose && $request->purpose !== 'all', fn ($query) => $query->where('purpose', $request->purpose))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('evaluation/question-groups/index', [
            'groups' => $groups,
            'units' => EvalUnit::orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'purposes' => EvalQuestionGroup::PURPOSES,
            'request' => $request->only('search', 'eval_unit_id', 'purpose'),
        ]);
    }

    public function create(Request $request)
    {
        return Inertia::render('evaluation/question-groups/create', [
            'units' => EvalUnit::orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'positions' => $this->positionOptions(),
            'heads' => $this->headOptions(),
            'questions' => $this->questionOptions(),
            'evaluationTypes' => EvaluationType::orderBy('name')->get(['id', 'name']),
            'purposes' => EvalQuestionGroup::PURPOSES,
            'selectedUnitId' => $request->query('eval_unit_id'),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateGroup($request);
        $group = EvalQuestionGroup::create(collect($validated)->only([
            'eval_unit_id',
            'name',
            'purpose',
            'is_head_to_head',
            'evaluator_position_id',
            'evaluatee_position_id',
            'evaluatee_unit_id',
            'is_active',
        ])->all() + ['is_active' => $validated['is_active'] ?? true]);
        $this->syncHeads($group, $validated);
        $this->syncQuestions($group, $request);

        return redirect()->route('evaluation.question-groups.index')->with('message', 'Question group created.');
    }

    public function edit(EvalQuestionGroup $evalQuestionGroup)
    {
        $evalQuestionGroup->load(['questions:id,question_text,evaluation_type_id', 'evaluatorHeads:id', 'evaluateeHeads:id']);

        return Inertia::render('evaluation/question-groups/edit', [
            'group' => array_merge($evalQuestionGroup->toArray(), [
                'evaluator_head_ids' => $evalQuestionGroup->evaluatorHeads->pluck('id')->values(),
                'evaluatee_head_ids' => $evalQuestionGroup->evaluateeHeads->pluck('id')->values(),
            ]),
            'units' => EvalUnit::orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'positions' => $this->positionOptions(),
            'heads' => $this->headOptions(),
            'questions' => $this->questionOptions(),
            'evaluationTypes' => EvaluationType::orderBy('name')->get(['id', 'name']),
            'purposes' => EvalQuestionGroup::PURPOSES,
            'current_weights' => $evalQuestionGroup->questions->pluck('pivot.weight', 'id'),
        ]);
    }

    public function update(Request $request, EvalQuestionGroup $evalQuestionGroup)
    {
        $validated = $this->validateGroup($request, $evalQuestionGroup);
        $evalQuestionGroup->update(collect($validated)->only([
            'eval_unit_id',
            'name',
            'purpose',
            'is_head_to_head',
            'evaluator_position_id',
            'evaluatee_position_id',
            'evaluatee_unit_id',
            'is_active',
        ])->all());
        $this->syncHeads($evalQuestionGroup, $validated);
        $this->syncQuestions($evalQuestionGroup, $request);

        return redirect()->route('evaluation.question-groups.index')->with('message', 'Question group updated.');
    }

    public function destroy(EvalQuestionGroup $evalQuestionGroup)
    {
        if ($evalQuestionGroup->responses()->exists() || $evalQuestionGroup->deletedResponses()->exists()) {
            return back()->with('error', 'This question group cannot be deleted because evaluation records still use it.');
        }

        try {
            DB::transaction(function () use ($evalQuestionGroup) {
                $evalQuestionGroup->positions()->detach();
                $evalQuestionGroup->questions()->detach();
                $evalQuestionGroup->evaluatorHeads()->detach();
                $evalQuestionGroup->evaluateeHeads()->detach();
                $evalQuestionGroup->delete();
            });
        } catch (QueryException) {
            return back()->with('error', 'This question group cannot be deleted because evaluation records still use it.');
        }

        return back()->with('message', 'Question group deleted.');
    }

    private function validateGroup(Request $request, ?EvalQuestionGroup $group = null): array
    {
        $isHeadToHead = $request->input('eval_unit_id') === self::HEAD_TO_HEAD_UNIT
            || $request->boolean('is_head_to_head');
        $isDepartment = !$isHeadToHead && $request->input('purpose') === 'department_to_department';
        $isCrossDepartment = !$isHeadToHead && $request->input('purpose') === 'cross_department';

        if ($isHeadToHead) {
            $request->merge([
                'purpose' => 'peer',
                'is_head_to_head' => true,
                'eval_unit_id' => null,
            ]);
        }

        $validated = $request->validate([
            'eval_unit_id' => [$isHeadToHead ? 'nullable' : 'required', 'exists:eval_units,id'],
            'name' => 'required|string|max:255',
            'purpose' => 'required|in:peer,bottom_up,top_down,department_to_department,cross_department',
            'is_head_to_head' => 'nullable|boolean',
            'evaluator_position_id' => [$isHeadToHead ? 'nullable' : 'required', 'exists:eval_positions,id'],
            'evaluatee_position_id' => [$isDepartment || $isHeadToHead ? 'nullable' : 'required', 'exists:eval_positions,id', 'different:evaluator_position_id'],
            'evaluatee_unit_id' => [$isDepartment ? 'required' : 'nullable', 'exists:eval_units,id'],
            'evaluator_head_ids' => $isHeadToHead ? 'required|array|min:1' : 'nullable|array',
            'evaluator_head_ids.*' => 'integer|exists:eval_positions,id',
            'evaluatee_head_ids' => $isHeadToHead ? 'required|array|min:1' : 'nullable|array',
            'evaluatee_head_ids.*' => 'integer|exists:eval_positions,id',
            'is_active' => 'nullable|boolean',
            'question_ids' => 'array',
            'question_ids.*' => 'integer|exists:eval_questions,id',
            'question_weights' => 'nullable|array',
        ]);

        $validated['is_head_to_head'] = $isHeadToHead;

        if ($isHeadToHead) {
            $evaluatorIds = collect($validated['evaluator_head_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
            $evaluateeIds = collect($validated['evaluatee_head_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
            $heads = EvalPosition::query()
                ->with('parent:id,eval_unit_id')
                ->whereIn('id', $evaluatorIds->merge($evaluateeIds)->unique())
                ->get()
                ->keyBy('id');

            foreach ($evaluatorIds->merge($evaluateeIds)->unique() as $positionId) {
                $position = $heads->get($positionId);
                if (!$position?->isUnitHead()) {
                    throw ValidationException::withMessages([
                        'evaluator_head_ids' => 'Head-to-head evaluations can only use department heads.',
                    ]);
                }
            }

            $hasPair = $evaluatorIds->contains(fn ($evaluatorId) => $evaluateeIds->contains(fn ($evaluateeId) => (int) $evaluateeId !== (int) $evaluatorId));
            if (!$hasPair) {
                throw ValidationException::withMessages([
                    'evaluatee_head_ids' => 'Select at least two different department heads so someone can evaluate someone else.',
                ]);
            }

            $validated['eval_unit_id'] = null;
            $validated['purpose'] = 'peer';
            $validated['evaluator_position_id'] = null;
            $validated['evaluatee_position_id'] = null;
            $validated['evaluatee_unit_id'] = null;
            $validated['evaluator_head_ids'] = $evaluatorIds->all();
            $validated['evaluatee_head_ids'] = $evaluateeIds->all();

            return $validated;
        }

        $evaluator = EvalPosition::with('parent:id,eval_unit_id')->findOrFail($validated['evaluator_position_id']);
        $unitId = (int) $validated['eval_unit_id'];

        if ($isDepartment) {
            if ((int) $evaluator->eval_unit_id !== $unitId) {
                throw ValidationException::withMessages([
                    'evaluator_position_id' => 'For Department to Department, the evaluator must belong to the selected department.',
                ]);
            }

            if (!$evaluator->isUnitHead()) {
                throw ValidationException::withMessages([
                    'evaluator_position_id' => 'For Department to Department, the evaluator must be the unit head.',
                ]);
            }

            if ((int) $validated['evaluatee_unit_id'] === (int) $evaluator->eval_unit_id) {
                throw ValidationException::withMessages([
                    'evaluatee_unit_id' => 'A department cannot evaluate itself.',
                ]);
            }

            $validated['evaluatee_position_id'] = null;
        } elseif ($isCrossDepartment) {
            $evaluatee = EvalPosition::findOrFail($validated['evaluatee_position_id']);
            $validated['evaluatee_unit_id'] = null;

            if ((int) $evaluator->eval_unit_id !== $unitId) {
                throw ValidationException::withMessages([
                    'evaluator_position_id' => 'For Cross Department, the evaluator must belong to the selected department.',
                ]);
            }

            if ((int) $evaluatee->eval_unit_id === (int) $evaluator->eval_unit_id) {
                throw ValidationException::withMessages([
                    'evaluatee_position_id' => 'Cross Department evaluations must use a position from another department.',
                ]);
            }
        } else {
            $evaluatee = EvalPosition::findOrFail($validated['evaluatee_position_id']);
            $validated['evaluatee_unit_id'] = null;

            if ((int) $evaluator->eval_unit_id !== $unitId && (int) $evaluatee->eval_unit_id !== $unitId) {
                throw ValidationException::withMessages([
                    'evaluator_position_id' => 'At least one of the positions must belong to the selected department.',
                ]);
            }

            if ($validated['purpose'] === 'top_down' && (int) $evaluatee->parent_position_id !== (int) $evaluator->id) {
                throw ValidationException::withMessages([
                    'evaluatee_position_id' => 'For Top Down, the evaluatee must report to the evaluator.',
                ]);
            }

            if ($validated['purpose'] === 'bottom_up' && (int) $evaluator->parent_position_id !== (int) $evaluatee->id) {
                throw ValidationException::withMessages([
                    'evaluator_position_id' => 'For Bottom Up, the evaluator must report to the evaluatee.',
                ]);
            }

            if ($validated['purpose'] === 'peer') {
                $sameParent = (int) ($evaluator->parent_position_id ?? 0) === (int) ($evaluatee->parent_position_id ?? 0);
                $sameUnit = (int) $evaluator->eval_unit_id === (int) $evaluatee->eval_unit_id;
                if (!$sameParent || !$sameUnit) {
                    throw ValidationException::withMessages([
                        'evaluatee_position_id' => 'For Peer to Peer, both positions must be in the same department and report to the same parent.',
                    ]);
                }
            }
        }

        $duplicate = EvalQuestionGroup::query()
            ->where('purpose', $validated['purpose'])
            ->where('is_head_to_head', false)
            ->where('evaluator_position_id', $validated['evaluator_position_id'])
            ->when(
                $isDepartment,
                fn ($query) => $query->where('evaluatee_unit_id', $validated['evaluatee_unit_id']),
                fn ($query) => $query->where('evaluatee_position_id', $validated['evaluatee_position_id']),
            )
            ->when($group, fn ($query) => $query->where('id', '!=', $group->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                $isDepartment ? 'evaluatee_unit_id' : 'evaluatee_position_id' => 'A question group already exists for this evaluator, evaluatee, and purpose.',
            ]);
        }

        $validated['evaluator_head_ids'] = [];
        $validated['evaluatee_head_ids'] = [];

        return $validated;
    }

    private function questionOptions()
    {
        return EvalQuestion::query()
            ->with('evaluationType:id,name')
            ->where('status', 'active')
            ->orderBy('question_text')
            ->get(['id', 'question_text', 'evaluation_type_id', 'status']);
    }

    private function positionOptions()
    {
        return EvalPosition::query()
            ->with(['unit:id,name', 'parent:id,eval_unit_id'])
            ->where('is_active', true)
            ->orderBy('title')
            ->get(['id', 'eval_unit_id', 'title', 'parent_position_id'])
            ->map(fn (EvalPosition $position) => [
                'id' => $position->id,
                'eval_unit_id' => $position->eval_unit_id,
                'title' => $position->title,
                'parent_position_id' => $position->parent_position_id,
                'is_unit_head' => $position->isUnitHead(),
                'unit' => $position->unit,
            ]);
    }

    private function headOptions()
    {
        return EvalPosition::query()
            ->with(['unit:id,name', 'parent:id,eval_unit_id'])
            ->where('is_active', true)
            ->orderBy('title')
            ->get(['id', 'eval_unit_id', 'title', 'parent_position_id'])
            ->filter(fn (EvalPosition $position) => $position->isUnitHead())
            ->map(fn (EvalPosition $position) => [
                'id' => $position->id,
                'eval_unit_id' => $position->eval_unit_id,
                'title' => $position->title,
                'parent_position_id' => $position->parent_position_id,
                'unit' => $position->unit,
            ])
            ->values();
    }

    private function syncHeads(EvalQuestionGroup $group, array $validated): void
    {
        if (!empty($validated['is_head_to_head'])) {
            $group->evaluatorHeads()->sync($validated['evaluator_head_ids'] ?? []);
            $group->evaluateeHeads()->sync($validated['evaluatee_head_ids'] ?? []);

            return;
        }

        $group->evaluatorHeads()->detach();
        $group->evaluateeHeads()->detach();
    }

    private function syncQuestions(EvalQuestionGroup $group, Request $request): void
    {
        $sync = [];
        foreach ($request->input('question_ids', []) as $index => $id) {
            $sync[$id] = [
                'weight' => $request->input("question_weights.$id", 1),
                'sort_order' => $index,
            ];
        }
        $group->questions()->sync($sync);
    }
}
