<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class EvalQuestion extends Model
{
    protected $fillable = [
        'question_text',
        'evaluation_type_id',
        'status',
    ];

    public function evaluationType(): BelongsTo
    {
        return $this->belongsTo(EvaluationType::class);
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(EvalQuestionGroup::class, 'eval_question_group_question')
            ->withPivot(['weight', 'sort_order'])
            ->withTimestamps();
    }
}
