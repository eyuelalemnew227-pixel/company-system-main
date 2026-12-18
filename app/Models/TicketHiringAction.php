<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketHiringAction extends Model
{
    public const ACTIONS = [
        'Agency contacted',
        'Posted on LinkedIn',
        'Posted on Afriwork',
        'Posted on Ethiojobs',
        'Other',
    ];

    protected $fillable = [
        'ticket_id',
        'user_id',
        'action_taken',
        'other_detail',
        'remark',
        'expected_date',
    ];

    protected $casts = [
        'expected_date' => 'date',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
