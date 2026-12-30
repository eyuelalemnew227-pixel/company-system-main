<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvalDeletedResponse extends Model
{
    protected $fillable = [
        'eval_response_id',
        'eval_period_id',
        'eval_question_group_id',
        'evaluator_employee_id',
        'evaluatee_employee_id',
        'evaluatee_unit_id',
        'response_data',
        'scores_data',
        'deleted_by',
        'deleted_at',
    ];

    protected $casts = [
        'response_data' => 'array',
        'scores_data' => 'array',
        'deleted_at' => 'datetime',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(EvaluationPeriod::class, 'eval_period_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(EvalQuestionGroup::class, 'eval_question_group_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'evaluator_employee_id');
    }

    public function evaluatee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'evaluatee_employee_id');
    }

    public function evaluateeUnit(): BelongsTo
    {
        return $this->belongsTo(EvalUnit::class, 'evaluatee_unit_id');
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }
}
