<?php

namespace App\Http\Controllers\Eval;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EvalPosition;
use App\Models\EvalPositionAssignment;
use App\Models\EvalUnit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class EvalAssignmentController extends Controller
{
    public function index(Request $request)
    {
        $assignments = EvalPositionAssignment::query()
            ->with([
                'employee:id,first_name,last_name,employee_code,status',
                'position.unit:id,name',
                'branch:id,name',
            ])
            ->when($request->search, function ($query, $search) {
                $query->whereHas('employee', function ($employee) use ($search) {
                    $employee->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('employee_code', 'like', "%{$search}%");
                })->orWhereHas('position', fn ($position) => $position->where('title', 'like', "%{$search}%"));
            })
            ->when($request->eval_unit_id && $request->eval_unit_id !== 'all', function ($query) use ($request) {
                $query->whereHas('position', fn ($position) => $position->where('eval_unit_id', $request->eval_unit_id));
            })
            ->when($request->status === 'ended', fn ($query) => $query->whereNotNull('ends_on'))
            ->when($request->status !== 'ended' && $request->status !== 'all', fn ($query) => $query->whereNull('ends_on'))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('evaluation/assignments/index', [
            'assignments' => $assignments,
            'units' => EvalUnit::orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'request' => $request->only('search', 'eval_unit_id', 'status'),
        ]);
    }

    public function create(Request $request)
    {
        return Inertia::render('evaluation/assignments/create', [
            'positions' => EvalPosition::with('unit:id,name')
                ->where('is_active', true)
                ->orderBy('title')
                ->get(['id', 'eval_unit_id', 'title', 'scope', 'max_incumbents']),
            'employees' => Employee::query()
                ->with('department:id,name')
                ->where('status', 'active')
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name', 'employee_code', 'branch_id', 'department_id']),
            'departments' => Department::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'selectedPositionId' => $request->query('eval_position_id'),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'eval_position_id' => 'required|exists:eval_positions,id',
            'employee_ids' => 'required|array|min:1',
            'employee_ids.*' => 'integer|distinct|exists:employees,id',
            'branch_id' => 'nullable|exists:branches,id',
            'starts_on' => 'nullable|date',
            'is_primary' => 'boolean',
        ]);

        $position = EvalPosition::findOrFail($validated['eval_position_id']);
        $employeeIds = array_values(array_unique($validated['employee_ids']));
        $branchId = $position->scope === 'branch' ? ($validated['branch_id'] ?? null) : null;

        if ($position->scope === 'branch' && empty($branchId)) {
            return back()->withErrors(['branch_id' => 'Branch is required for this position.']);
        }

        $alreadyAssigned = EvalPositionAssignment::query()
            ->with('employee:id,first_name,last_name')
            ->where('eval_position_id', $position->id)
            ->whereIn('employee_id', $employeeIds)
            ->where('branch_id', $branchId)
            ->whereNull('ends_on')
            ->get();

        if ($alreadyAssigned->isNotEmpty()) {
            $names = $alreadyAssigned
                ->map(fn ($assignment) => trim(($assignment->employee->first_name ?? '') . ' ' . ($assignment->employee->last_name ?? '')))
                ->filter()
                ->implode(', ');

            return back()->withErrors([
                'employee_ids' => $names
                    ? "Already assigned to that position: {$names}."
                    : 'One or more selected employees are already assigned to that position.',
            ]);
        }

        if ($position->max_incumbents) {
            $activeCount = $position->activeAssignments()
                ->when($position->scope === 'branch', fn ($query) => $query->where('branch_id', $branchId))
                ->count();

            if (($activeCount + count($employeeIds)) > $position->max_incumbents) {
                return back()->withErrors(['eval_position_id' => 'This position does not have enough remaining seats for the selected employees.']);
            }
        }

        $startsOn = $validated['starts_on'] ?? now()->toDateString();
        $isPrimary = $validated['is_primary'] ?? true;

        DB::transaction(function () use ($position, $employeeIds, $branchId, $startsOn, $isPrimary) {
            foreach ($employeeIds as $employeeId) {
                EvalPositionAssignment::create([
                    'eval_position_id' => $position->id,
                    'employee_id' => $employeeId,
                    'branch_id' => $branchId,
                    'starts_on' => $startsOn,
                    'is_primary' => $isPrimary,
                ]);
            }
        });

        $message = count($employeeIds) === 1
            ? 'Employee assigned to position.'
            : count($employeeIds) . ' employees assigned to position.';

        return redirect()->route('evaluation.assignments.index')->with('message', $message);
    }

    public function end(EvalPositionAssignment $evalPositionAssignment)
    {
        if ($evalPositionAssignment->ends_on) {
            return back()->with('error', 'This assignment is already ended.');
        }

        $evalPositionAssignment->update(['ends_on' => now()->toDateString()]);

        return back()->with('message', 'Assignment ended.');
    }
}
