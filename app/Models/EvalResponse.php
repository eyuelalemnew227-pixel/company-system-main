<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvalResponse extends Model
{
    protected $fillable = [
        'eval_period_id',
        'eval_question_group_id',
        'evaluator_employee_id',
        'evaluatee_employee_id',
        'evaluator_assignment_id',
        'evaluatee_assignment_id',
        'evaluator_position_id',
        'evaluatee_position_id',
        'evaluatee_unit_id',
        'branch_id',
        'comment',
        'total_score',
        'status',
        'accepted_at',
        'rejected_at',
        'rejection_reason',
        'submitted_at',
    ];

    protected $casts = [
        'total_score' => 'decimal:2',
        'submitted_at' => 'datetime',
        'accepted_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    public function scopeAccepted($query)
    {
        return $query->where('status', 'accepted');
    }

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

    public function evaluatorPosition(): BelongsTo
    {
        return $this->belongsTo(EvalPosition::class, 'evaluator_position_id');
    }

    public function evaluateePosition(): BelongsTo
    {
        return $this->belongsTo(EvalPosition::class, 'evaluatee_position_id');
    }

    public function evaluateeUnit(): BelongsTo
    {
        return $this->belongsTo(EvalUnit::class, 'evaluatee_unit_id');
    }

    public function isDepartmentEvaluation(): bool
    {
        return (bool) $this->evaluatee_unit_id;
    }

    public function evaluateeLabel(): string
    {
        if ($this->isDepartmentEvaluation()) {
            return $this->evaluateeUnit?->name ?? 'Department';
        }

        return trim(($this->evaluatee?->first_name ?? '') . ' ' . ($this->evaluatee?->last_name ?? ''));
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(EvalResponseScore::class);
    }
}
