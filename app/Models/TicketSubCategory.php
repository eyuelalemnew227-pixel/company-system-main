<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketSubCategory extends Model
{
    use HasFactory;

    public const HIRING_REQUEST_NAMES = [
        'Replacement',
        'New Position',
        'Seasonal',
        'Expansion (New Branch/Department)',
        'Position was previously on hold',
    ];

    protected $fillable = [
        'ticket_main_category_id',
        'child_category_id',
        'spare_part_category_id',
        'name',
        'is_active',
    ];

    protected $appends = ['is_hiring_request'];

    public static function isHiringRequestName(?string $name): bool
    {
        $normalized = mb_strtolower(trim((string) $name));
        if ($normalized === '') {
            return false;
        }

        foreach (self::HIRING_REQUEST_NAMES as $hiringName) {
            if (mb_strtolower($hiringName) === $normalized) {
                return true;
            }
        }

        return false;
    }

    public function getIsHiringRequestAttribute(): bool
    {
        return self::isHiringRequestName($this->name);
    }

    public function childCategory(): BelongsTo
    {
        return $this->belongsTo(ChildCategory::class);
    }


    public function mainCategory(): BelongsTo
    {
        return $this->belongsTo(TicketMainCategory::class, 'ticket_main_category_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(TicketAsset::class);
    }
}
