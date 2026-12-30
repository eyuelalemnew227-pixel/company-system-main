<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvalPositionAssignment extends Model
{
    protected $fillable = [
        'eval_position_id',
        'employee_id',
        'branch_id',
        'starts_on',
        'ends_on',
        'is_primary',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_primary' => 'boolean',
    ];

    public function position(): BelongsTo
    {
        return $this->belongsTo(EvalPosition::class, 'eval_position_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeActive($query)
    {
        return $query->whereNull('ends_on');
    }
}
