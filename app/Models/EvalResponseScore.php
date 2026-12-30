<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvalResponseScore extends Model
{
    protected $fillable = [
        'eval_response_id',
        'eval_question_id',
        'question_text',
        'weight',
        'score',
    ];

    protected $casts = [
        'weight' => 'decimal:2',
        'score' => 'integer',
    ];

    public function response(): BelongsTo
    {
        return $this->belongsTo(EvalResponse::class, 'eval_response_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(EvalQuestion::class, 'eval_question_id');
    }
}
