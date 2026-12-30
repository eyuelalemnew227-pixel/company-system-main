<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvalUnit extends Model
{
    protected $fillable = [
        'name',
        'parent_id',
        'unit_type',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function positions(): HasMany
    {
        return $this->hasMany(EvalPosition::class)->orderBy('sort_order')->orderBy('title');
    }

    public function questionGroups(): HasMany
    {
        return $this->hasMany(EvalQuestionGroup::class);
    }
}
