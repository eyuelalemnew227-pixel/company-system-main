<?php

namespace App\Services\Eval;

use App\Models\EvaluationPeriod;
use App\Models\EvalPositionAssignment;
use App\Models\EvalQuestionGroup;
use App\Models\EvalResponse;
use App\Models\User;
use Illuminate\Support\Collection;

class EvalFillTaskService
{
    public function tasksForUser(User $user, ?int $periodId = null): Collection
    {
        if (!$user->employee_id) {
            return collect();
        }

        $periods = EvaluationPeriod::query()
            ->where('status', 'active')
            ->when($periodId, fn ($query) => $query->where('id', $periodId))
            ->orderByDesc('id')
            ->get();

        if ($periods->isEmpty()) {
            return collect();
        }

        $assignments = EvalPositionAssignment::query()
            ->with(['position.unit', 'position.parent:id,eval_unit_id', 'branch', 'employee'])
            ->where('employee_id', $user->employee_id)
            ->whereNull('ends_on')
            ->get();

        if ($assignments->isEmpty()) {
            return collect();
        }

        $positionIds = $assignments->pluck('eval_position_id');

        $groups = EvalQuestionGroup::query()
            ->with(['questions', 'evaluatorPosition.unit', 'evaluateePosition.unit', 'evaluateeUnit', 'unit', 'evaluatorHeads:id', 'evaluateeHeads:id'])
            ->where('is_active', true)
            ->where(function ($query) use ($positionIds) {
                $query->whereIn('evaluator_position_id', $positionIds)
                    ->orWhere(function ($headToHead) use ($positionIds) {
                        $headToHead->where('is_head_to_head', true)
                            ->whereHas('evaluatorHeads', fn ($heads) => $heads->whereIn('eval_positions.id', $positionIds));
                    });
            })
            ->where(function ($query) {
                $query->whereNotNull('evaluatee_position_id')
                    ->orWhere(function ($department) {
                        $department->where('purpose', 'department_to_department')
                            ->whereNotNull('evaluatee_unit_id');
                    })
                    ->orWhere('is_head_to_head', true);
            })
            ->get();

        $evaluateePositionIds = $groups->pluck('evaluatee_position_id')
            ->merge($groups->flatMap(fn (EvalQuestionGroup $group) => $group->evaluateeHeads->pluck('id')))
            ->filter()
            ->unique();

        $evaluateeAssignments = EvalPositionAssignment::query()
            ->with(['employee', 'position.unit', 'branch'])
            ->whereNull('ends_on')
            ->whereIn('eval_position_id', $evaluateePositionIds)
            ->get()
            ->groupBy('eval_position_id');

        $submitted = EvalResponse::query()
            ->whereIn('eval_period_id', $periods->pluck('id'))
            ->where('evaluator_employee_id', $user->employee_id)
            ->get()
            ->keyBy(fn (EvalResponse $response) => $response->evaluatee_unit_id
                ? $this->unitTaskKey($response->eval_period_id, $response->eval_question_group_id, $response->evaluatee_unit_id)
                : $this->employeeTaskKey($response->eval_period_id, $response->eval_question_group_id, $response->evaluatee_employee_id));

        $tasks = collect();

        foreach ($periods as $period) {
            foreach ($assignments as $assignment) {
                foreach ($groups as $group) {
                    if ($group->questions->isEmpty()) {
                        continue;
                    }

                    if ($group->isHeadToHead()) {
                        if (!$group->evaluatorHeads->contains('id', $assignment->eval_position_id)) {
                            continue;
                        }

                        if (!$assignment->position?->isUnitHead()) {
                            continue;
                        }

                        foreach ($group->evaluateeHeads as $evaluateeHead) {
                            if ((int) $evaluateeHead->id === (int) $assignment->eval_position_id) {
                                continue;
                            }

                            foreach ($evaluateeAssignments->get($evaluateeHead->id, collect()) as $evaluateeAssignment) {
                                $this->pushEmployeeTask($tasks, $period, $group, $assignment, $evaluateeAssignment, $submitted, $user->employee_id);
                            }
                        }

                        continue;
                    }

                    if ((int) $group->evaluator_position_id !== (int) $assignment->eval_position_id) {
                        continue;
                    }

                    if ($group->isDepartmentEvaluation()) {
                        if (!$assignment->position?->isUnitHead() || !$group->evaluatee_unit_id) {
                            continue;
                        }

                        if ((int) $group->evaluatee_unit_id === (int) $assignment->position?->eval_unit_id) {
                            continue;
                        }

                        $key = $this->unitTaskKey($period->id, $group->id, $group->evaluatee_unit_id);
                        $response = $submitted->get($key);

                        $tasks->push([
                            'key' => $key,
                            'period_id' => $period->id,
                            'period_name' => $period->evaluation_period_name,
                            'group_id' => $group->id,
                            'group_name' => $group->name,
                            'purpose' => $group->purpose,
                            'purpose_label' => $group->purposeLabel(),
                            'unit_name' => $group->unit?->name,
                            'evaluator_assignment_id' => $assignment->id,
                            'evaluator_position' => $assignment->position?->title,
                            'evaluator_position_id' => $assignment->eval_position_id,
                            'evaluatee_assignment_id' => null,
                            'evaluatee_unit_id' => $group->evaluatee_unit_id,
                            'evaluatee_employee_id' => null,
                            'evaluatee_name' => $group->evaluateeUnit?->name ?? 'Department',
                            'evaluatee_code' => null,
                            'evaluatee_position' => 'Department',
                            'branch_id' => $assignment->branch_id,
                            'branch_name' => $assignment->branch?->name,
                            'question_count' => $group->questions->count(),
                            'status' => $response ? 'submitted' : 'pending',
                            'acceptance_status' => $response?->status,
                            'response_id' => $response?->id,
                            'total_score' => $response?->total_score,
                            'fill_url' => "/evaluation/fill/{$period->id}/{$group->id}/unit/{$group->evaluatee_unit_id}",
                        ]);

                        continue;
                    }

                    foreach ($evaluateeAssignments->get($group->evaluatee_position_id, collect()) as $evaluateeAssignment) {
                        $this->pushEmployeeTask($tasks, $period, $group, $assignment, $evaluateeAssignment, $submitted, $user->employee_id);
                    }
                }
            }
        }

        return $tasks->values();
    }

    public function findTaskForUser(User $user, int $periodId, int $groupId, int $evaluateeAssignmentId): ?array
    {
        return $this->tasksForUser($user, $periodId)->first(
            fn (array $task) => (int) $task['group_id'] === $groupId
                && (int) $task['evaluatee_assignment_id'] === $evaluateeAssignmentId
        );
    }

    public function findUnitTaskForUser(User $user, int $periodId, int $groupId, int $evaluateeUnitId): ?array
    {
        return $this->tasksForUser($user, $periodId)->first(
            fn (array $task) => (int) $task['group_id'] === $groupId
                && (int) ($task['evaluatee_unit_id'] ?? 0) === $evaluateeUnitId
        );
    }

    public function expectedTasks(?int $periodId = null, bool $allPeriods = false): Collection
    {
        $periods = EvaluationPeriod::query()
            ->when($periodId, fn ($query) => $query->where('id', $periodId))
            ->when(!$periodId && !$allPeriods, fn ($query) => $query->where('status', 'active'))
            ->get();

        $assignments = EvalPositionAssignment::query()
            ->with(['position.unit', 'position.parent:id,eval_unit_id', 'branch', 'employee'])
            ->whereNull('ends_on')
            ->get();

        $groups = EvalQuestionGroup::query()
            ->with(['evaluatorPosition.parent', 'evaluateePosition', 'evaluateeUnit', 'unit', 'questions', 'evaluatorHeads:id', 'evaluateeHeads:id'])
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where(function ($regular) {
                    $regular->whereNotNull('evaluator_position_id')
                        ->where(function ($evaluatee) {
                            $evaluatee->whereNotNull('evaluatee_position_id')
                                ->orWhere(function ($department) {
                                    $department->where('purpose', 'department_to_department')
                                        ->whereNotNull('evaluatee_unit_id');
                                });
                        });
                })->orWhere('is_head_to_head', true);
            })
            ->get()
            ->filter(fn (EvalQuestionGroup $group) => $group->questions->isNotEmpty());

        $assignmentsByPosition = $assignments->groupBy('eval_position_id');
        $submitted = EvalResponse::query()
            ->whereIn('eval_period_id', $periods->pluck('id'))
            ->get()
            ->keyBy(fn (EvalResponse $response) => $response->evaluatee_unit_id
                ? $this->unitTaskKey($response->eval_period_id, $response->eval_question_group_id, $response->evaluatee_unit_id, $response->evaluator_employee_id)
                : $this->employeeTaskKey(
                    $response->eval_period_id,
                    $response->eval_question_group_id,
                    $response->evaluatee_employee_id,
                    $response->evaluator_employee_id
                ));

        $tasks = collect();

        foreach ($periods as $period) {
            foreach ($groups as $group) {
                if ($group->isHeadToHead()) {
                    foreach ($group->evaluatorHeads as $evaluatorHead) {
                        foreach ($assignmentsByPosition->get($evaluatorHead->id, collect()) as $assignment) {
                            if (!$assignment->position?->isUnitHead()) {
                                continue;
                            }

                            foreach ($group->evaluateeHeads as $evaluateeHead) {
                                if ((int) $evaluateeHead->id === (int) $assignment->eval_position_id) {
                                    continue;
                                }

                                foreach ($assignmentsByPosition->get($evaluateeHead->id, collect()) as $evaluateeAssignment) {
                                    $this->pushExpectedEmployeeTask($tasks, $period, $group, $assignment, $evaluateeAssignment, $submitted);
                                }
                            }
                        }
                    }

                    continue;
                }

                foreach ($assignmentsByPosition->get($group->evaluator_position_id, collect()) as $assignment) {
                    if ($group->isDepartmentEvaluation()) {
                        if (!$assignment->position?->isUnitHead() || !$group->evaluatee_unit_id) {
                            continue;
                        }

                        if ((int) $group->evaluatee_unit_id === (int) $assignment->position?->eval_unit_id) {
                            continue;
                        }

                        $key = $this->unitTaskKey($period->id, $group->id, $group->evaluatee_unit_id, $assignment->employee_id);
                        $response = $submitted->get($key);

                        $tasks->push([
                            'period_id' => $period->id,
                            'period_name' => $period->evaluation_period_name,
                            'group_name' => $group->name,
                            'purpose_label' => $group->purposeLabel(),
                            'unit_name' => $group->unit?->name,
                            'evaluator_name' => trim(($assignment->employee?->first_name ?? '') . ' ' . ($assignment->employee?->last_name ?? '')),
                            'evaluator_position' => $assignment->position?->title,
                            'evaluatee_name' => $group->evaluateeUnit?->name ?? 'Department',
                            'evaluatee_position' => 'Department',
                            'branch_name' => $assignment->branch?->name,
                            'status' => $response ? 'submitted' : 'pending',
                            'response_id' => $response?->id,
                        ]);

                        continue;
                    }

                    foreach ($assignmentsByPosition->get($group->evaluatee_position_id, collect()) as $evaluateeAssignment) {
                        $this->pushExpectedEmployeeTask($tasks, $period, $group, $assignment, $evaluateeAssignment, $submitted);
                    }
                }
            }
        }

        return $tasks->values();
    }

    private function pushEmployeeTask(Collection $tasks, $period, EvalQuestionGroup $group, EvalPositionAssignment $assignment, EvalPositionAssignment $evaluateeAssignment, Collection $submitted, int $employeeId): void
    {
        if ((int) $evaluateeAssignment->employee_id === $employeeId) {
            return;
        }

        if (!$this->branchesMatch($assignment, $evaluateeAssignment, $group)) {
            return;
        }

        $key = $this->employeeTaskKey($period->id, $group->id, $evaluateeAssignment->employee_id);
        if ($tasks->contains(fn (array $task) => ($task['key'] ?? null) === $key)) {
            return;
        }

        $response = $submitted->get($key);

        $tasks->push([
            'key' => $key,
            'period_id' => $period->id,
            'period_name' => $period->evaluation_period_name,
            'group_id' => $group->id,
            'group_name' => $group->name,
            'purpose' => $group->purpose,
            'purpose_label' => $group->isHeadToHead() ? 'Department Head-to-head' : $group->purposeLabel(),
            'unit_name' => $group->isHeadToHead() ? null : $group->unit?->name,
            'evaluator_assignment_id' => $assignment->id,
            'evaluator_position' => $assignment->position?->title,
            'evaluator_position_id' => $assignment->eval_position_id,
            'evaluatee_assignment_id' => $evaluateeAssignment->id,
            'evaluatee_position_id' => $evaluateeAssignment->eval_position_id,
            'evaluatee_unit_id' => null,
            'evaluatee_employee_id' => $evaluateeAssignment->employee_id,
            'evaluatee_name' => trim(($evaluateeAssignment->employee?->first_name ?? '') . ' ' . ($evaluateeAssignment->employee?->last_name ?? '')),
            'evaluatee_code' => $evaluateeAssignment->employee?->employee_code,
            'evaluatee_position' => $evaluateeAssignment->position?->title,
            'branch_id' => $evaluateeAssignment->branch_id ?? $assignment->branch_id,
            'branch_name' => $evaluateeAssignment->branch?->name ?? $assignment->branch?->name,
            'question_count' => $group->questions->count(),
            'status' => $response ? 'submitted' : 'pending',
            'acceptance_status' => $response?->status,
            'response_id' => $response?->id,
            'total_score' => $response?->total_score,
            'fill_url' => "/evaluation/fill/{$period->id}/{$group->id}/{$evaluateeAssignment->id}",
        ]);
    }

    private function pushExpectedEmployeeTask(Collection $tasks, $period, EvalQuestionGroup $group, EvalPositionAssignment $assignment, EvalPositionAssignment $evaluateeAssignment, Collection $submitted): void
    {
        if ((int) $evaluateeAssignment->employee_id === (int) $assignment->employee_id) {
            return;
        }

        if (!$this->branchesMatch($assignment, $evaluateeAssignment, $group)) {
            return;
        }

        $key = $this->employeeTaskKey($period->id, $group->id, $evaluateeAssignment->employee_id, $assignment->employee_id);
        if ($tasks->contains(fn (array $task) => ($task['task_key'] ?? null) === $key)) {
            return;
        }

        $response = $submitted->get($key);

        $tasks->push([
            'task_key' => $key,
            'period_id' => $period->id,
            'period_name' => $period->evaluation_period_name,
            'group_name' => $group->name,
            'purpose_label' => $group->isHeadToHead() ? 'Department Head-to-head' : $group->purposeLabel(),
            'unit_name' => $group->isHeadToHead() ? null : $group->unit?->name,
            'evaluator_name' => trim(($assignment->employee?->first_name ?? '') . ' ' . ($assignment->employee?->last_name ?? '')),
            'evaluator_position' => $assignment->position?->title,
            'evaluatee_name' => trim(($evaluateeAssignment->employee?->first_name ?? '') . ' ' . ($evaluateeAssignment->employee?->last_name ?? '')),
            'evaluatee_position' => $evaluateeAssignment->position?->title,
            'branch_name' => $evaluateeAssignment->branch?->name ?? $assignment->branch?->name,
            'status' => $response ? 'submitted' : 'pending',
            'response_id' => $response?->id,
        ]);
    }

    private function branchesMatch(EvalPositionAssignment $evaluator, EvalPositionAssignment $evaluatee, EvalQuestionGroup $group): bool
    {
        if ($group->isCrossDepartment()) {
            $evaluatorIsBranch = $evaluator->position?->scope === 'branch' || $group->evaluatorPosition?->scope === 'branch';
            $evaluateeIsBranch = $evaluatee->position?->scope === 'branch' || $group->evaluateePosition?->scope === 'branch';

            if ($evaluateeIsBranch && !$evaluatee->branch_id) {
                return false;
            }

            if ($evaluatorIsBranch && $evaluateeIsBranch) {
                return $evaluator->branch_id && (int) $evaluator->branch_id === (int) $evaluatee->branch_id;
            }

            return true;
        }

        $needsBranch = $evaluator->position?->scope === 'branch' || $evaluatee->position?->scope === 'branch'
            || $group->evaluatorPosition?->scope === 'branch' || $group->evaluateePosition?->scope === 'branch';

        if (!$needsBranch) {
            return true;
        }

        return $evaluator->branch_id && $evaluatee->branch_id && (int) $evaluator->branch_id === (int) $evaluatee->branch_id;
    }

    private function employeeTaskKey(int $periodId, int $groupId, ?int $evaluateeEmployeeId, ?int $evaluatorEmployeeId = null): string
    {
        return implode(':', array_filter([
            $periodId,
            $groupId,
            $evaluateeEmployeeId,
            $evaluatorEmployeeId,
        ], fn ($value) => $value !== null));
    }

    private function unitTaskKey(int $periodId, int $groupId, ?int $evaluateeUnitId, ?int $evaluatorEmployeeId = null): string
    {
        return implode(':', array_filter([
            'unit',
            $periodId,
            $groupId,
            $evaluateeUnitId,
            $evaluatorEmployeeId,
        ], fn ($value) => $value !== null));
    }
}
