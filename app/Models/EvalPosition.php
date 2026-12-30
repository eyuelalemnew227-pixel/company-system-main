<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvalPosition extends Model
{
    protected $fillable = [
        'eval_unit_id',
        'title',
        'parent_position_id',
        'scope',
        'max_incumbents',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'max_incumbents' => 'integer',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(EvalUnit::class, 'eval_unit_id');
    }

    public function isUnitHead(): bool
    {
        $this->loadMissing('parent:id,eval_unit_id');

        if (!$this->parent_position_id) {
            return true;
        }

        return (int) $this->parent?->eval_unit_id !== (int) $this->eval_unit_id;
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_position_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_position_id')->orderBy('sort_order')->orderBy('title');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EvalPositionAssignment::class);
    }

    public function activeAssignments(): HasMany
    {
        return $this->assignments()->whereNull('ends_on');
    }

    public function questionGroups(): BelongsToMany
    {
        return $this->belongsToMany(EvalQuestionGroup::class, 'eval_position_question_group')
            ->withTimestamps();
    }

    public function groupsAsEvaluator(): HasMany
    {
        return $this->hasMany(EvalQuestionGroup::class, 'evaluator_position_id');
    }

    public function groupsAsEvaluatee(): HasMany
    {
        return $this->hasMany(EvalQuestionGroup::class, 'evaluatee_position_id');
    }

    public function headToHeadGroupsAsEvaluator(): BelongsToMany
    {
        return $this->belongsToMany(
            EvalQuestionGroup::class,
            'eval_question_group_evaluator_positions',
            'eval_position_id',
            'eval_question_group_id'
        )->withTimestamps();
    }

    public function headToHeadGroupsAsEvaluatee(): BelongsToMany
    {
        return $this->belongsToMany(
            EvalQuestionGroup::class,
            'eval_question_group_evaluatee_positions',
            'eval_position_id',
            'eval_question_group_id'
        )->withTimestamps();
    }

    public function peers()
    {
        return self::query()
            ->where('eval_unit_id', $this->eval_unit_id)
            ->where('id', '!=', $this->id)
            ->where(function ($query) {
                if ($this->parent_position_id) {
                    $query->where('parent_position_id', $this->parent_position_id);
                } else {
                    $query->whereNull('parent_position_id');
                }
            })
            ->orderBy('sort_order')
            ->orderBy('title');
    }

    public function wouldCreateCycle(?int $parentId): bool
    {
        if (!$parentId) {
            return false;
        }

        if ($parentId === $this->id) {
            return true;
        }

        $current = self::find($parentId);
        $guard = 0;
        while ($current && $guard < 100) {
            if ((int) $current->id === (int) $this->id) {
                return true;
            }
            $current = $current->parent;
            $guard++;
        }

        return false;
    }
}
