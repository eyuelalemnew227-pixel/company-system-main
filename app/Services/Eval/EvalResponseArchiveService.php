<?php

namespace App\Services\Eval;

use App\Models\EvalDeletedResponse;
use App\Models\EvalResponse;
use Illuminate\Support\Facades\DB;

class EvalResponseArchiveService
{
    public function archive(EvalResponse $evalResponse, int $deletedBy): EvalDeletedResponse
    {
        return DB::transaction(function () use ($evalResponse, $deletedBy) {
            $evalResponse->load('scores');

            $deleted = EvalDeletedResponse::create([
                'eval_response_id' => $evalResponse->id,
                'eval_period_id' => $evalResponse->eval_period_id,
                'eval_question_group_id' => $evalResponse->eval_question_group_id,
                'evaluator_employee_id' => $evalResponse->evaluator_employee_id,
                'evaluatee_employee_id' => $evalResponse->evaluatee_employee_id,
                'evaluatee_unit_id' => $evalResponse->evaluatee_unit_id,
                'response_data' => [
                    'eval_period_id' => $evalResponse->eval_period_id,
                    'eval_question_group_id' => $evalResponse->eval_question_group_id,
                    'evaluator_employee_id' => $evalResponse->evaluator_employee_id,
                    'evaluatee_employee_id' => $evalResponse->evaluatee_employee_id,
                    'evaluatee_unit_id' => $evalResponse->evaluatee_unit_id,
                    'evaluator_assignment_id' => $evalResponse->evaluator_assignment_id,
                    'evaluatee_assignment_id' => $evalResponse->evaluatee_assignment_id,
                    'evaluator_position_id' => $evalResponse->evaluator_position_id,
                    'evaluatee_position_id' => $evalResponse->evaluatee_position_id,
                    'branch_id' => $evalResponse->branch_id,
                    'comment' => $evalResponse->comment,
                    'total_score' => $evalResponse->total_score,
                    'status' => 'submitted',
                    'accepted_at' => optional($evalResponse->accepted_at)?->toDateTimeString(),
                    'rejected_at' => optional($evalResponse->rejected_at)?->toDateTimeString(),
                    'rejection_reason' => $evalResponse->rejection_reason,
                    'submitted_at' => optional($evalResponse->submitted_at)?->toDateTimeString(),
                ],
                'scores_data' => $evalResponse->scores->map(fn ($score) => [
                    'eval_question_id' => $score->eval_question_id,
                    'question_text' => $score->question_text,
                    'weight' => $score->weight,
                    'score' => $score->score,
                ])->values()->all(),
                'deleted_by' => $deletedBy,
                'deleted_at' => now(),
            ]);

            $evalResponse->scores()->delete();
            $evalResponse->delete();

            return $deleted;
        });
    }
}
