<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketVisibilityService;

class TicketPolicy
{
    public function view(User $user, Ticket $ticket): bool
    {
        return app(TicketVisibilityService::class)->canView($user, $ticket);
    }

    public function create(User $user): bool
    {
        return $user->can('ticket.create')
            || $user->can('ticket.view.own')
            || $user->can('ticket.view.department')
            || $user->can('ticket.view.all');
    }

    public function updateStatus(User $user, Ticket $ticket): bool
    {
        $statusVal = $ticket->status?->value;
        if (in_array($statusVal, ['closed', 'rejected'], true)) {
            return false;
        }

        $allowed = app(\App\Services\TicketStatusService::class)->getAvailableStatusesForUser($user, $ticket);
        return !empty($allowed);
    }

    public function assign(User $user, Ticket $ticket): bool
    {
        $statusVal = $ticket->status?->value;
        if (in_array($statusVal, ['closed', 'rejected', 'pending_approval'], true)) {
            return false;
        }

        $isSuperAdmin = $user->hasRole('Ticket Super Admin') || $user->hasRole('Super Admin');
        if ($isSuperAdmin) {
            return true;
        }

        $isManager = $this->isDepartmentManager($user, $ticket->department_id);
        $isAssignee = $ticket->assignments()->where('is_current', true)->where('assigned_to', $user->id)->exists();

        if ($statusVal === 'approved') {
            return $isManager || $user->can('ticket.assign');
        }

        if ($statusVal === 'escalated') {
            return $isAssignee || $isManager || $user->can('ticket.assign');
        }

        return false;
    }

    public function approveCompletion(User $user, Ticket $ticket): bool
    {
        $statusVal = $ticket->status?->value;
        $isSuperAdmin = $user->hasRole('Ticket Super Admin') || $user->hasRole('Super Admin');
        $isManager = $this->isDepartmentManager($user, $ticket->department_id);
        $isRequestor = (int) $ticket->user_id === (int) $user->id
            || ($ticket->requestor_branch_id && $user->employee?->branch_id && (int) $ticket->requestor_branch_id === (int) $user->employee->branch_id);

        if ($statusVal === 'pending_approval') {
            return $isManager || $isSuperAdmin || $user->can('ticket.approve');
        }

        if ($statusVal === 'done') {
            return $isRequestor;
        }

        if ($statusVal === 'ticket_approved') {
            return $isManager || $isSuperAdmin || $user->can('ticket.close');
        }

        return false;
    }

    public function rejectCompletion(User $user, Ticket $ticket): bool
    {
        $statusVal = $ticket->status?->value;
        $isSuperAdmin = $user->hasRole('Ticket Super Admin') || $user->hasRole('Super Admin');
        $isManager = $this->isDepartmentManager($user, $ticket->department_id);
        $isRequestor = (int) $ticket->user_id === (int) $user->id
            || ($ticket->requestor_branch_id && $user->employee?->branch_id && (int) $ticket->requestor_branch_id === (int) $user->employee->branch_id);

        if ($statusVal === 'pending_approval') {
            return $isManager || $isSuperAdmin || $user->can('ticket.reject');
        }

        if ($statusVal === 'done') {
            return $isRequestor;
        }

        return false;
    }

    private function isDepartmentManager(User $user, int $departmentId): bool
    {
        return $user->isManagerOfDepartment($departmentId);
    }

    public function updateAsset(User $user, Ticket $ticket): bool
    {
        if (in_array($ticket->status?->value, ['closed', 'rejected'], true)) {
            return false;
        }

        if (
            $user->can('ticket.status.update')
            || $user->can('ticket.assign')
            || $user->can('ticket.view.all')
            || $this->isDepartmentManager($user, $ticket->department_id)
            || $user->hasRole('Ticket Super Admin')
            || $user->hasRole('Super Admin')
        ) {
            return true;
        }

        if (in_array($ticket->status?->value, ['done', 'ticket_approved'], true)) {
            return false;
        }

        return $ticket->assignments()->where('is_current', true)->where('assigned_to', $user->id)->exists();
    }

    public function rate(User $user, Ticket $ticket): bool
    {
        if (in_array($ticket->status?->value, ['done', 'ticket_approved', 'closed'], true)) {
            return (int) $ticket->user_id === (int) $user->id
                || ($ticket->requestor_branch_id && $user->employee?->branch_id && (int) $ticket->requestor_branch_id === (int) $user->employee->branch_id);
        }
        return false;
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        return $user->can('ticket.delete') || $user->hasRole('Super Admin') || $user->hasRole('Ticket Super Admin');
    }

    public function updateDeadline(User $user, Ticket $ticket): bool
    {
        return $user->can('ticket.assign')
            || $user->can('ticket.view.all')
            || $this->isDepartmentManager($user, $ticket->department_id)
            || $user->hasRole('Ticket Super Admin')
            || $user->hasRole('Super Admin');
    }

    public function updatePriority(User $user, Ticket $ticket): bool
    {
        return $user->can('ticket.assign')
            || $user->can('ticket.view.all')
            || $this->isDepartmentManager($user, $ticket->department_id)
            || $user->hasRole('Ticket Super Admin')
            || $user->hasRole('Super Admin');
    }
}
