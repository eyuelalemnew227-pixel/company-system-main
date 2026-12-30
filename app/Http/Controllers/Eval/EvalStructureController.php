<?php

namespace App\Http\Controllers\Eval;

use App\Http\Controllers\Controller;
use App\Models\EvalPosition;
use App\Models\EvalQuestionGroup;
use App\Models\EvalUnit;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EvalStructureController extends Controller
{
    public function index(Request $request)
    {
        $units = EvalUnit::query()
            ->with(['positions' => function ($query) {
                $query->withCount(['activeAssignments', 'groupsAsEvaluator', 'groupsAsEvaluatee', 'headToHeadGroupsAsEvaluator', 'headToHeadGroupsAsEvaluatee', 'children'])
                    ->orderBy('sort_order')
                    ->orderBy('title');
            }])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $positions = EvalPosition::query()
            ->with('unit:id,name')
            ->orderBy('title')
            ->get(['id', 'eval_unit_id', 'title', 'parent_position_id', 'scope']);

        $selectedUnitId = $request->integer('unit') ?: null;
        if ($selectedUnitId && !$units->contains('id', $selectedUnitId)) {
            $selectedUnitId = null;
        }

        $expandedIds = collect(explode(',', (string) $request->query('expanded', '')))
            ->filter(fn ($id) => $id !== '' && ctype_digit((string) $id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        return Inertia::render('evaluation/structure/index', [
            'units' => $units,
            'positions' => $positions,
            'selectedUnitId' => $selectedUnitId,
            'expandedIds' => $expandedIds,
        ]);
    }

    public function storeUnit(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|exists:eval_units,id',
            'unit_type' => 'required|in:executive,department,operations',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        EvalUnit::create($validated + ['sort_order' => $validated['sort_order'] ?? 0]);

        return back()->with('message', 'Evaluation unit created.');
    }

    public function updateUnit(Request $request, EvalUnit $evalUnit)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|exists:eval_units,id',
            'unit_type' => 'required|in:executive,department,operations',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        if (!empty($validated['parent_id']) && (int) $validated['parent_id'] === (int) $evalUnit->id) {
            return back()->withErrors(['parent_id' => 'A unit cannot be its own parent.']);
        }

        $evalUnit->update($validated);

        return back()->with('message', 'Evaluation unit updated.');
    }

    public function destroyUnit(EvalUnit $evalUnit)
    {
        if ($evalUnit->children()->exists() || $evalUnit->positions()->exists()) {
            return back()->with('error', 'Remove child units and positions before deleting this unit.');
        }

        $evalUnit->delete();

        return back()->with('message', 'Evaluation unit deleted.');
    }

    public function storePosition(Request $request)
    {
        $validated = $this->validatePosition($request);
        EvalPosition::create($validated);

        return back()->with('message', 'Evaluation position created.');
    }

    public function showPosition(EvalPosition $evalPosition)
    {
        $evalPosition->load([
            'unit',
            'parent.unit',
            'children.unit',
            'groupsAsEvaluator.evaluateePosition:id,title',
            'groupsAsEvaluator.evaluateeUnit:id,name',
            'groupsAsEvaluatee.evaluatorPosition:id,title',
            'headToHeadGroupsAsEvaluator.evaluateeHeads:id,title',
            'headToHeadGroupsAsEvaluatee.evaluatorHeads:id,title',
            'activeAssignments.employee:id,first_name,last_name,employee_code,status',
            'activeAssignments.branch:id,name',
        ]);

        $evalPosition->setRelation(
            'groupsAsEvaluator',
            $evalPosition->groupsAsEvaluator->concat(
                $evalPosition->headToHeadGroupsAsEvaluator->map(function (EvalQuestionGroup $group) use ($evalPosition) {
                    $group->setRelation(
                        'evaluateeHeads',
                        $group->evaluateeHeads->where('id', '!=', $evalPosition->id)->values()
                    );

                    return $group;
                })
            )->values()
        );
        $evalPosition->setRelation(
            'groupsAsEvaluatee',
            $evalPosition->groupsAsEvaluatee->concat(
                $evalPosition->headToHeadGroupsAsEvaluatee->map(function (EvalQuestionGroup $group) use ($evalPosition) {
                    $group->setRelation(
                        'evaluatorHeads',
                        $group->evaluatorHeads->where('id', '!=', $evalPosition->id)->values()
                    );

                    return $group;
                })
            )->values()
        );
        $evalPosition->unsetRelation('headToHeadGroupsAsEvaluator');
        $evalPosition->unsetRelation('headToHeadGroupsAsEvaluatee');

        $peers = $evalPosition->peers()->with('unit:id,name')->get();

        $parentOptions = EvalPosition::query()
            ->with('unit:id,name')
            ->where('id', '!=', $evalPosition->id)
            ->orderBy('title')
            ->get(['id', 'eval_unit_id', 'title']);

        return Inertia::render('evaluation/structure/position', [
            'position' => $evalPosition,
            'peers' => $peers,
            'parentOptions' => $parentOptions,
            'purposes' => EvalQuestionGroup::PURPOSES,
            'structureReturn' => [
                'unit' => $evalPosition->eval_unit_id,
                'expanded' => $this->ancestorIds($evalPosition),
            ],
        ]);
    }

    public function updatePosition(Request $request, EvalPosition $evalPosition)
    {
        $validated = $this->validatePosition($request, $evalPosition);

        if ($evalPosition->wouldCreateCycle($validated['parent_position_id'] ?? null)) {
            return back()->withErrors(['parent_position_id' => 'That parent would create a cycle in the structure.']);
        }

        $evalPosition->update($validated);

        return back()->with('message', 'Evaluation position updated.');
    }

    public function destroyPosition(EvalPosition $evalPosition)
    {
        if ($evalPosition->children()->exists()) {
            return back()->with('error', 'Reassign or delete child positions first.');
        }

        if ($evalPosition->activeAssignments()->exists()) {
            return back()->with('error', 'End active assignments before deleting this position.');
        }

        $unitId = $evalPosition->eval_unit_id;
        $evalPosition->questionGroups()->detach();
        $evalPosition->headToHeadGroupsAsEvaluator()->detach();
        $evalPosition->headToHeadGroupsAsEvaluatee()->detach();
        $evalPosition->delete();

        return redirect()->route('evaluation.structure.index', ['unit' => $unitId])->with('message', 'Evaluation position deleted.');
    }

    public function insertBetween(Request $request, EvalPosition $evalPosition)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'scope' => 'required|in:company,department,branch',
            'max_incumbents' => 'nullable|integer|min:1',
        ]);

        $inserted = EvalPosition::create([
            'eval_unit_id' => $evalPosition->eval_unit_id,
            'title' => $validated['title'],
            'parent_position_id' => $evalPosition->parent_position_id,
            'scope' => $validated['scope'],
            'max_incumbents' => $validated['max_incumbents'] ?? null,
            'sort_order' => $evalPosition->sort_order,
            'is_active' => true,
        ]);

        $evalPosition->update(['parent_position_id' => $inserted->id]);

        return redirect()->route('evaluation.structure.positions.show', $inserted)
            ->with('message', 'Position inserted above the selected role.');
    }

    public function syncQuestionGroups(Request $request, EvalPosition $evalPosition)
    {
        $validated = $request->validate([
            'question_group_ids' => 'array',
            'question_group_ids.*' => 'integer|exists:eval_question_groups,id',
        ]);

        $ids = $validated['question_group_ids'] ?? [];
        $allowed = EvalQuestionGroup::query()
            ->where('eval_unit_id', $evalPosition->eval_unit_id)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->all();

        $evalPosition->questionGroups()->sync($allowed);

        return back()->with('message', 'Question groups attached to this position.');
    }

    private function ancestorIds(EvalPosition $position): array
    {
        $ids = [];
        $parentId = $position->parent_position_id;

        while ($parentId) {
            $ids[] = $parentId;
            $parentId = EvalPosition::whereKey($parentId)->value('parent_position_id');
        }

        return $ids;
    }

    private function validatePosition(Request $request, ?EvalPosition $position = null): array
    {
        return $request->validate([
            'eval_unit_id' => 'required|exists:eval_units,id',
            'title' => 'required|string|max:255',
            'parent_position_id' => 'nullable|exists:eval_positions,id',
            'scope' => 'required|in:company,department,branch',
            'max_incumbents' => 'nullable|integer|min:1',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);
    }
}
