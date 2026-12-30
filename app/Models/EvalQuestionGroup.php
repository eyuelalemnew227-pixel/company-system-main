<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvalQuestionGroup extends Model
{
    public const PURPOSES = [
        'peer' => 'Peer to Peer',
        'bottom_up' => 'Bottom Up',
        'top_down' => 'Top Down',
        'department_to_department' => 'Department to Department',
        'cross_department' => 'Cross Department',
    ];

    protected $fillable = [
        'eval_unit_id',
        'name',
        'purpose',
        'is_head_to_head',
        'evaluator_position_id',
        'evaluatee_position_id',
        'evaluatee_unit_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_head_to_head' => 'boolean',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(EvalUnit::class, 'eval_unit_id');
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
        return $this->purpose === 'department_to_department';
    }

    public function isCrossDepartment(): bool
    {
        return $this->purpose === 'cross_department';
    }

    public function isHeadToHead(): bool
    {
        return (bool) $this->is_head_to_head;
    }

    public function evaluatorHeads(): BelongsToMany
    {
        return $this->belongsToMany(
            EvalPosition::class,
            'eval_question_group_evaluator_positions',
            'eval_question_group_id',
            'eval_position_id'
        )->withTimestamps();
    }

    public function evaluateeHeads(): BelongsToMany
    {
        return $this->belongsToMany(
            EvalPosition::class,
            'eval_question_group_evaluatee_positions',
            'eval_question_group_id',
            'eval_position_id'
        )->withTimestamps();
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(EvalQuestion::class, 'eval_question_group_question')
            ->withPivot(['weight', 'sort_order'])
            ->withTimestamps()
            ->orderByPivot('sort_order');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(EvalResponse::class, 'eval_question_group_id');
    }

    public function deletedResponses(): HasMany
    {
        return $this->hasMany(EvalDeletedResponse::class, 'eval_question_group_id');
    }

    public function positions(): BelongsToMany
    {
        return $this->belongsToMany(EvalPosition::class, 'eval_position_question_group')
            ->withTimestamps();
    }

    public function purposeLabel(): string
    {
        return self::PURPOSES[$this->purpose] ?? $this->purpose;
    }
}
