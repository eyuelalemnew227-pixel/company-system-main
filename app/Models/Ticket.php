<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Enums\TicketSeverity;
use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ticket extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const HIRING_EXPERIENCE_OPTIONS = [
        '0-1 years (Entry Level)',
        '2-4 years (Mid Level)',
        '5-7 years (Senior)',
        '8+ years (Expert)',
    ];

    protected $fillable = [
        'user_id',
        'department_id',
        'ticket_main_category_id',
        'ticket_sub_category_id',
        'ticket_asset_id',
        'title',
        'description',
        'severity',
        'priority',
        'preferred_deadline',
        'experience',
        'requestor_full_name',
        'requestor_branch_id',
        'requestor_department_id',
        'requestor_phone',
        'beneficiary_branch_id',
        'beneficiary_department_id',
        'deadline',
        'status',
        'hold_reason',
        'escalation_reason',
        'rejection_reason',
        'assigned_at',
        'in_progress_at',
        'done_at',
        'closed_at',
        'hold_at',
        'escalation_at',
        'rejection_at',
        'parent_ticket_id',
        'fiscal_year_id',
        'fiscal_month_id',
        'image_path',
    ];

    protected $appends = ['image_url'];

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? \Illuminate\Support\Facades\Storage::url($this->image_path) : null;
    }

    protected $casts = [
        'preferred_deadline' => 'date',
        'deadline' => 'date',
        'assigned_at' => 'datetime',
        'in_progress_at' => 'datetime',
        'done_at' => 'datetime',
        'closed_at' => 'datetime',
        'hold_at' => 'datetime',
        'escalation_at' => 'datetime',
        'rejection_at' => 'datetime',
        'severity' => TicketSeverity::class,
        'priority' => TicketPriority::class,
        'status' => TicketStatus::class,
    ];

    public function requestor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function beneficiaryBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'beneficiary_branch_id');
    }

    public function beneficiaryDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'beneficiary_department_id');
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function fiscalMonth(): BelongsTo
    {
        return $this->belongsTo(FiscalMonth::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function requestorBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'requestor_branch_id');
    }

    public function requestorDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'requestor_department_id');
    }

    public function mainCategory(): BelongsTo
    {
        return $this->belongsTo(TicketMainCategory::class, 'ticket_main_category_id');
    }

    public function subCategory(): BelongsTo
    {
        return $this->belongsTo(TicketSubCategory::class, 'ticket_sub_category_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(TicketAsset::class, 'ticket_asset_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TicketAssignment::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(TicketStatusHistory::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(TicketActivityLog::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(TicketRating::class);
    }

    public function productRequests(): HasMany
    {
        return $this->hasMany(TicketProductRequest::class);
    }

    public function hiringActions(): HasMany
    {
        return $this->hasMany(TicketHiringAction::class)->latest();
    }

    public function telegramGroup(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TelegramGroup::class);
    }

    public function getAbilities(User $user): array
    {
        $currentAssignment = $this->assignments()->where('is_current', true)->first();
        // Use non-strict comparison for IDs to handle potential string/int mismatches in production
        $isAssignee = $currentAssignment && (string) $currentAssignment->assigned_to === (string) $user->id;

        $managerUserIds = app(\App\Services\TicketActionService::class)->departmentManagerUserIds($this->department_id);
        $isDepartmentManager = in_array((int) $user->id, $managerUserIds);
        $isSuperAdmin = $user->hasRole('Ticket Super Admin') || $user->hasRole('Super Admin');
        $hasManagerPower = $isDepartmentManager || $isSuperAdmin;

        $isClosedOrRejected = in_array($this->status, [TicketStatus::Rejected, TicketStatus::Closed]);
        $isPendingOrDone = in_array($this->status, [TicketStatus::PendingApproval, TicketStatus::Done]);

        $availableStatuses = app(\App\Services\TicketStatusService::class)->getAvailableStatusesForUser($user, $this);

        $canAssign = $user->can('assign', $this);
        $canClose = $this->status === TicketStatus::TicketApproved && ($hasManagerPower || $user->can('ticket.close'));
        $canApprove = $this->status === TicketStatus::PendingApproval && ($hasManagerPower || $user->can('ticket.approve'));
        $canReject = $this->status === TicketStatus::PendingApproval && ($hasManagerPower || $user->can('ticket.reject'));
        $canUpdateStatus = !empty($availableStatuses) && !$isClosedOrRejected;

        $isRequestor = (int) $this->user_id === (int) $user->id;

        $canApproveReject = (($canApprove || $canReject) && $this->status === TicketStatus::PendingApproval)
            || ($this->status === TicketStatus::Done && ($isRequestor || $isSuperAdmin));

        return [
            'canAssign' => $canAssign,
            'canClose' => $canClose,
            'canApprove' => $canApprove,
            'canReject' => $canReject,
            'canUpdateStatus' => $canUpdateStatus,
            'canApproveReject' => $canApproveReject,
            'isAssignee' => $isAssignee,
            'canRate' => $this->status === TicketStatus::TicketApproved
                && ($isRequestor || $user->can('ticket.rate'))
                && $this->ratings()->doesntExist(),
            'hasRated' => $this->ratings()->exists(),
            'isRequestor' => $isRequestor,
            'canDelete' => $user->can('ticket.delete') || $isSuperAdmin,
            'canUpdateAsset' => $user->can('updateAsset', $this),
            'canUpdateDeadline' => $user->can('updateDeadline', $this),
            'canUpdatePriority' => $user->can('updatePriority', $this),
            'canRequestSparePart' => (string) $this->department_id === '13706' && $this->status === TicketStatus::Hold && ($isAssignee || $hasManagerPower),
            'hasManagerPower' => $hasManagerPower,
        ];
    }
}
