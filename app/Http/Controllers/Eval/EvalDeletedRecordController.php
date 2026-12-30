<?php

namespace App\Http\Controllers\Eval;

use App\Http\Controllers\Controller;
use App\Models\EvaluationPeriod;
use App\Models\EvalDeletedResponse;
use App\Models\EvalQuestionGroup;
use App\Models\EvalResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class EvalDeletedRecordController extends Controller
{
    public function index(Request $request)
    {
        $records = EvalDeletedResponse::query()
            ->with([
                'period:id,evaluation_period_name',
                'group:id,name,purpose',
                'evaluator:id,first_name,last_name',
                'evaluatee:id,first_name,last_name',
                'evaluateeUnit:id,name',
                'deletedBy:id,name',
            ])
            ->when($request->search, function ($query, $search) {
                $query->where(function ($inner) use ($search) {
                    $inner->whereHas('evaluatee', function ($employee) use ($search) {
                        $employee->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    })->orWhereHas('evaluator', function ($employee) use ($search) {
                        $employee->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    })->orWhereHas('evaluateeUnit', fn ($unit) => $unit->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('deletedBy', fn ($user) => $user->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($request->eval_period_id && $request->eval_period_id !== 'all', fn ($query) => $query->where('eval_period_id', $request->eval_period_id))
            ->latest('deleted_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (EvalDeletedResponse $record) => [
                'id' => $record->id,
                'eval_response_id' => $record->eval_response_id,
                'evaluator' => $record->evaluator,
                'evaluatee' => $record->evaluatee,
                'evaluatee_unit' => $record->evaluateeUnit,
                'evaluatee_label' => $record->evaluateeUnit?->name
                    ?: trim(($record->evaluatee?->first_name ?? '') . ' ' . ($record->evaluatee?->last_name ?? '')),
                'group' => $record->group,
                'period' => $record->period,
                'response_data' => $record->response_data,
                'deleted_by_name' => $record->deletedBy?->name,
                'deleted_at' => optional($record->deleted_at)?->toDateTimeString(),
            ]);

        return Inertia::render('evaluation/records/deleted', [
            'records' => $records,
            'periods' => EvaluationPeriod::orderByDesc('id')->get(['id', 'evaluation_period_name'])->map(fn (EvaluationPeriod $period) => [
                'id' => $period->id,
                'name' => $period->evaluation_period_name,
            ]),
            'purposes' => EvalQuestionGroup::PURPOSES,
            'request' => $request->only('search', 'eval_period_id'),
        ]);
    }

    public function restore(EvalDeletedResponse $evalDeletedResponse)
    {
        $data = $evalDeletedResponse->response_data ?? [];

        $conflictQuery = EvalResponse::query()
            ->where('eval_period_id', $data['eval_period_id'] ?? null)
            ->where('eval_question_group_id', $data['eval_question_group_id'] ?? null)
            ->where('evaluator_employee_id', $data['evaluator_employee_id'] ?? null);

        if (!empty($data['evaluatee_unit_id']) || $evalDeletedResponse->evaluatee_unit_id) {
            $conflictQuery->where('evaluatee_unit_id', $data['evaluatee_unit_id'] ?? $evalDeletedResponse->evaluatee_unit_id);
        } else {
            $conflictQuery->where('evaluatee_employee_id', $data['evaluatee_employee_id'] ?? $evalDeletedResponse->evaluatee_employee_id);
        }

        $conflict = $conflictQuery->exists();

        if ($conflict) {
            return back()->with('error', 'This evaluation cannot be restored because the evaluator has already submitted it again.');
        }

        try {
            DB::transaction(function () use ($evalDeletedResponse, $data) {
                $response = EvalResponse::create([
                    'eval_period_id' => $data['eval_period_id'],
                    'eval_question_group_id' => $data['eval_question_group_id'],
                    'evaluator_employee_id' => $data['evaluator_employee_id'],
                    'evaluatee_employee_id' => $data['evaluatee_employee_id'] ?? null,
                    'evaluatee_unit_id' => $data['evaluatee_unit_id'] ?? $evalDeletedResponse->evaluatee_unit_id,
                    'evaluator_assignment_id' => $data['evaluator_assignment_id'] ?? null,
                    'evaluatee_assignment_id' => $data['evaluatee_assignment_id'] ?? null,
                    'evaluator_position_id' => $data['evaluator_position_id'] ?? null,
                    'evaluatee_position_id' => $data['evaluatee_position_id'] ?? null,
                    'branch_id' => $data['branch_id'] ?? null,
                    'comment' => $data['comment'] ?? null,
                    'total_score' => $data['total_score'] ?? null,
                    'status' => 'submitted',
                    'accepted_at' => $data['accepted_at'] ?? null,
                    'rejected_at' => $data['rejected_at'] ?? null,
                    'rejection_reason' => $data['rejection_reason'] ?? null,
                    'submitted_at' => $data['submitted_at'] ?? null,
                ]);

                foreach ($evalDeletedResponse->scores_data ?? [] as $score) {
                    $response->scores()->create([
                        'eval_question_id' => $score['eval_question_id'] ?? null,
                        'question_text' => $score['question_text'],
                        'weight' => $score['weight'] ?? 1,
                        'score' => $score['score'],
                    ]);
                }

                $evalDeletedResponse->delete();
            });
        } catch (\Throwable) {
            return back()->with('error', 'This evaluation could not be restored.');
        }

        return redirect()->route('evaluation.records.deleted')->with('message', 'Evaluation record restored.');
    }
}
