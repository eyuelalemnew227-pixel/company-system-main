<?php

namespace App\Services\Eval;

use App\Models\EvalPosition;
use App\Models\EvalPositionAssignment;
use Illuminate\Support\Collection;

class EvalUnitHeadService
{
    public function isUnitHead(?EvalPosition $position): bool
    {
        if (!$position) {
            return false;
        }

        $position->loadMissing('parent:id,eval_unit_id');

        if (!$position->parent_position_id) {
            return true;
        }

        return (int) $position->parent?->eval_unit_id !== (int) $position->eval_unit_id;
    }

    public function memberUnitIds(int $employeeId): Collection
    {
        return EvalPositionAssignment::query()
            ->where('employee_id', $employeeId)
            ->whereNull('ends_on')
            ->whereHas('position')
            ->with('position:id,eval_unit_id')
            ->get()
            ->pluck('position.eval_unit_id')
            ->filter()
            ->unique()
            ->values();
    }

    public function headedUnitIds(int $employeeId): Collection
    {
        return EvalPositionAssignment::query()
            ->where('employee_id', $employeeId)
            ->whereNull('ends_on')
            ->with(['position.parent:id,eval_unit_id'])
            ->get()
            ->filter(fn (EvalPositionAssignment $assignment) => $this->isUnitHead($assignment->position))
            ->pluck('position.eval_unit_id')
            ->filter()
            ->unique()
            ->values();
    }

    public function isHeadOfUnit(int $employeeId, ?int $unitId): bool
    {
        if (!$unitId) {
            return false;
        }

        return $this->headedUnitIds($employeeId)->contains(fn ($id) => (int) $id === (int) $unitId);
    }

    public function isMemberOfUnit(int $employeeId, ?int $unitId): bool
    {
        if (!$unitId) {
            return false;
        }

        return $this->memberUnitIds($employeeId)->contains(fn ($id) => (int) $id === (int) $unitId);
    }
}
