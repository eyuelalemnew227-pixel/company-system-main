<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Validation\ValidationException;

class TicketStatusService
{
    /**
     * Map of allowed transitions.
     */
    private array $matrix = [
        TicketStatus::PendingApproval->value => [
            TicketStatus::Approved->value,
            TicketStatus::NotStarted->value,
            TicketStatus::InProgress->value,
            TicketStatus::Hold->value,
            TicketStatus::Escalated->value,
            TicketStatus::Done->value,
            TicketStatus::Rejected->value,
            TicketStatus::Closed->value,
        ],
        TicketStatus::Approved->value => [
            TicketStatus::NotStarted->value,
            TicketStatus::InProgress->value,
            TicketStatus::Hold->value,
            TicketStatus::Escalated->value,
            TicketStatus::Done->value,
            TicketStatus::Rejected->value,
            TicketStatus::Closed->value,
        ],
        TicketStatus::NotStarted->value => [
            TicketStatus::InProgress->value,
            TicketStatus::Hold->value,
            TicketStatus::Escalated->value,
            TicketStatus::Done->value,
            TicketStatus::Rejected->value,
            TicketStatus::Closed->value,
        ],
        TicketStatus::InProgress->value => [
            TicketStatus::Hold->value,
            TicketStatus::Escalated->value,
            TicketStatus::Done->value,
            TicketStatus::Rejected->value,
            TicketStatus::Closed->value,
        ],
        TicketStatus::Hold->value => [
            TicketStatus::InProgress->value,
            TicketStatus::Escalated->value,
            TicketStatus::Done->value,
            TicketStatus::Rejected->value,
            TicketStatus::Closed->value,
        ],
        TicketStatus::Escalated->value => [
            TicketStatus::NotStarted->value,
            TicketStatus::InProgress->value,
            TicketStatus::Hold->value,
            TicketStatus::Done->value,
            TicketStatus::Rejected->value,
            TicketStatus::Closed->value,
        ],
        TicketStatus::Done->value => [
            TicketStatus::TicketApproved->value,
            TicketStatus::Closed->value,
            TicketStatus::InProgress->value,
            TicketStatus::Rejected->value,
        ],
        TicketStatus::TicketApproved->value => [
            TicketStatus::Closed->value,
        ],
    ];

    private array $reasonRequired = [
        TicketStatus::Rejected->value,
        TicketStatus::Hold->value,
        TicketStatus::Escalated->value,
    ];

    /**
     * Ensure a transition is permitted; throws ValidationException when invalid.
     */
    public function assertCanTransition(Ticket $ticket, TicketStatus $to, ?string $reason = null): void
    {
        $from = $ticket->status->value;

        if (!isset($this->matrix[$from]) || !in_array($to->value, $this->matrix[$from], true)) {
            throw ValidationException::withMessages([
                'status' => "Transition from {$from} to {$to->value} is not allowed.",
            ]);
        }

        if (in_array($to->value, $this->reasonRequired, true) && empty(trim($reason ?? ''))) {
            throw ValidationException::withMessages([
                'reason' => "A reason is required when setting status to {$to->value}.",
            ]);
        }
    }

    /**
     * Get list of statuses allowed from the current state.
     */
    public function getAllowedTransitions(TicketStatus $currentStatus): array
    {
        return $this->matrix[$currentStatus->value] ?? [];
    }

    /**
     * Get list of statuses available to a specific user for a ticket based on the step-by-step workflow.
     */
    public function getAvailableStatusesForUser(\App\Models\User $user, Ticket $ticket): array
    {
        $statusVal = is_object($ticket->status) ? $ticket->status->value : (string) $ticket->status;

        if (in_array($statusVal, [TicketStatus::Closed->value, TicketStatus::Rejected->value], true)) {
            return [];
        }

        $isSuperAdmin = $user->hasRole('Super Admin') || $user->hasRole('Ticket Super Admin');
        $isManager = $user->isManagerOfDepartment($ticket->department_id);
        $isAssignee = $ticket->assignments()->where('is_current', true)->where('assigned_to', $user->id)->exists();
        $isRequestor = (int) $ticket->user_id === (int) $user->id
            || ($ticket->requestor_branch_id && $user->employee?->branch_id && (int) $ticket->requestor_branch_id === (int) $user->employee->branch_id);

        $available = match ($statusVal) {
            // Step 1: Manager can only Approve or Reject (no dropdown, no assign yet)
            TicketStatus::PendingApproval->value => ($isManager || $isSuperAdmin || $user->can('ticket.approve') || $user->can('ticket.reject'))
                ? [TicketStatus::Approved->value, TicketStatus::Rejected->value]
                : [],

            // Step 2: Approved -> Manager assigns staff via the Assign dropdown (no status buttons)
            TicketStatus::Approved->value => [],

            // Step 3: Assigned -> Only the assigned staff (or Super Admin) can click In Progress
            TicketStatus::NotStarted->value => ($isAssignee || $isSuperAdmin)
                ? [TicketStatus::InProgress->value]
                : [],

            // Step 4: In Progress -> Only the assigned staff (or Super Admin) can mark Done, Hold, or Escalate
            TicketStatus::InProgress->value => ($isAssignee || $isSuperAdmin)
                ? [TicketStatus::Done->value, TicketStatus::Hold->value, TicketStatus::Escalated->value]
                : [],

            // Step 4b: On Hold -> Assigned staff (or Super Admin) can resume In Progress, mark Done, or Escalate
            TicketStatus::Hold->value => ($isAssignee || $isSuperAdmin)
                ? [TicketStatus::InProgress->value, TicketStatus::Done->value, TicketStatus::Escalated->value]
                : [],

            // Step 4c: Escalated -> Assigned staff or manager assigns another employee via the Assign dropdown
            TicketStatus::Escalated->value => [],

            // Step 5: Done -> ONLY the Branch Manager / Requestor can rate & close (or reject back to In Progress)
            TicketStatus::Done->value => $isRequestor
                ? [TicketStatus::Closed->value, TicketStatus::InProgress->value]
                : [],

            // Step 6: Branch Approved -> Manager (or closer / Super Admin) closes the ticket
            TicketStatus::TicketApproved->value => ($isManager || $isSuperAdmin || $user->can('ticket.close'))
                ? [TicketStatus::Closed->value]
                : [],

            default => [],
        };

        $allowedTransitions = $this->getAllowedTransitions($ticket->status);

        return array_values(array_intersect($available, $allowedTransitions));
    }
}
