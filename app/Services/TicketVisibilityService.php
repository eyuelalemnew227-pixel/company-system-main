<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class TicketVisibilityService
{
    private ?int $hrDepartmentId = null;

    private bool $hrDepartmentResolved = false;

    public function applyIndexScope(Builder $query, User $user): void
    {
        if ($this->hasGlobalAccess($user)) {
            return;
        }

        $hrDepartmentId = $this->hrDepartmentId();

        $query->where(function (Builder $outer) use ($user, $hrDepartmentId) {
            $outer->where(function (Builder $nonHr) use ($user, $hrDepartmentId) {
                if ($hrDepartmentId) {
                    $nonHr->where('department_id', '!=', $hrDepartmentId);
                }
                $this->applyDefaultVisibility($nonHr, $user);
            });

            if ($hrDepartmentId) {
                $outer->orWhere(function (Builder $hr) use ($user, $hrDepartmentId) {
                    $hr->where('department_id', $hrDepartmentId);
                    if (!$this->canViewAllHrTickets($user)) {
                        $this->applyHrTicketVisibility($hr, $user);
                    }
                });
            }
        });
    }

    public function canView(User $user, Ticket $ticket): bool
    {
        if ($this->hasGlobalAccess($user)) {
            return true;
        }

        if ($this->isHrTicket($ticket)) {
            return $this->canViewHrTicket($user, $ticket);
        }

        return $this->canViewDefault($user, $ticket);
    }

    public function hasGlobalAccess(User $user): bool
    {
        $userDeptId = $user->employee?->department_id ?? $user->department_id;

        return $user->can('ticket.view.all')
            || $user->hasRole('Super Admin')
            || $user->hasRole('Ticket Super Admin')
            || (!$userDeptId && ($user->can('ticket.close') || $user->can('ticket.approve')));
    }

    public function canViewAllHrTickets(User $user): bool
    {
        if ($this->hasGlobalAccess($user)) {
            return true;
        }

        $hrDepartmentId = $this->hrDepartmentId();
        $userDeptId = $user->employee?->department_id ?? $user->department_id;

        if ($hrDepartmentId && $userDeptId && (int) $userDeptId === $hrDepartmentId) {
            return true;
        }

        return $user->can('ticket.hiring.submit-for-other-branches');
    }

    private function canViewHrTicket(User $user, Ticket $ticket): bool
    {
        if ($this->canViewAllHrTickets($user)) {
            return true;
        }

        if ((int) $ticket->user_id === (int) $user->id) {
            return true;
        }

        if ($ticket->assignments()->where('assigned_to', $user->id)->exists()) {
            return true;
        }

        if ($this->userIsHeadOffice($user)) {
            $userDeptId = $user->employee?->department_id ?? $user->department_id;
            if (!$userDeptId) {
                return false;
            }

            return ($ticket->requestor_department_id && (int) $ticket->requestor_department_id === (int) $userDeptId)
                || ($ticket->beneficiary_department_id && (int) $ticket->beneficiary_department_id === (int) $userDeptId);
        }

        $userBranchId = $user->employee?->branch_id ?? $user->branch_id;
        if (!$userBranchId) {
            return false;
        }

        return ($ticket->requestor_branch_id && (int) $ticket->requestor_branch_id === (int) $userBranchId)
            || ($ticket->beneficiary_branch_id && (int) $ticket->beneficiary_branch_id === (int) $userBranchId);
    }

    private function canViewDefault(User $user, Ticket $ticket): bool
    {
        if ($user->isManagerOfDepartment($ticket->department_id)) {
            return true;
        }

        $userDeptId = $user->employee?->department_id ?? $user->department_id;
        $hasDeptOperationalPermission = $user->can('ticket.view.department')
            || $user->can('ticket.close')
            || $user->can('ticket.approve')
            || $user->can('ticket.reject')
            || $user->can('ticket.assign')
            || $user->can('ticket.status.update')
            || $user->can('ticket.done')
            || $user->can('ticket.escalate')
            || $user->can('ticket.pending')
            || $user->can('ticket.view.logs');

        if ($hasDeptOperationalPermission && $userDeptId && (int) $userDeptId === (int) $ticket->department_id) {
            return true;
        }

        if (!$userDeptId && ($user->can('ticket.close') || $user->can('ticket.approve'))) {
            return true;
        }

        if ((int) $ticket->user_id === (int) $user->id) {
            return true;
        }

        $userBranchId = $user->employee?->branch_id ?? $user->branch_id;
        if ($ticket->requestor_branch_id && $userBranchId && (int) $ticket->requestor_branch_id === (int) $userBranchId) {
            return true;
        }

        return $ticket->assignments()->where('assigned_to', $user->id)->exists();
    }

    private function applyDefaultVisibility(Builder $query, User $user): void
    {
        $userDeptId = $user->employee?->department_id ?? $user->department_id;
        $managedIds = $user->managedDepartmentIds();
        $userBranchId = $user->employee?->branch_id ?? $user->branch_id;
        $hasDeptAccess = $user->can('ticket.view.department')
            || $user->can('ticket.close')
            || $user->can('ticket.approve')
            || $user->can('ticket.reject')
            || $user->can('ticket.assign')
            || $user->can('ticket.status.update')
            || $user->can('ticket.done')
            || $user->can('ticket.escalate')
            || $user->can('ticket.pending')
            || $user->can('ticket.view.logs');

        $query->where(function (Builder $q) use ($user, $managedIds, $userBranchId, $userDeptId, $hasDeptAccess) {
            $q->where('user_id', $user->id)
                ->orWhereHas('assignments', function ($sq) use ($user) {
                    $sq->where('assigned_to', $user->id);
                })
                ->orWhereIn('department_id', $managedIds);

            if ($hasDeptAccess && $userDeptId) {
                $q->orWhere('department_id', $userDeptId);
            }

            if ($userBranchId) {
                $q->orWhere('requestor_branch_id', $userBranchId);
            }
        });
    }

    private function applyHrTicketVisibility(Builder $query, User $user): void
    {
        $query->where(function (Builder $q) use ($user) {
            $q->where('user_id', $user->id)
                ->orWhereHas('assignments', function ($sq) use ($user) {
                    $sq->where('assigned_to', $user->id);
                });

            if ($this->userIsHeadOffice($user)) {
                $userDeptId = $user->employee?->department_id ?? $user->department_id;
                if ($userDeptId) {
                    $q->orWhere('requestor_department_id', $userDeptId)
                        ->orWhere('beneficiary_department_id', $userDeptId);
                }
                return;
            }

            $userBranchId = $user->employee?->branch_id ?? $user->branch_id;
            if ($userBranchId) {
                $q->orWhere('requestor_branch_id', $userBranchId)
                    ->orWhere('beneficiary_branch_id', $userBranchId);
            }
        });
    }

    private function isHrTicket(Ticket $ticket): bool
    {
        $hrDepartmentId = $this->hrDepartmentId();

        return $hrDepartmentId && (int) $ticket->department_id === $hrDepartmentId;
    }

    private function hrDepartmentId(): ?int
    {
        if (!$this->hrDepartmentResolved) {
            $id = Department::query()->where('name', 'HR and Admin')->value('id');
            $this->hrDepartmentId = $id ? (int) $id : null;
            $this->hrDepartmentResolved = true;
        }

        return $this->hrDepartmentId;
    }

    private function userIsHeadOffice(User $user): bool
    {
        $user->loadMissing('employee.branch');
        $branch = $user->employee?->branch;

        if (!$branch) {
            $branchId = $user->employee?->branch_id ?? $user->branch_id;
            $branch = $branchId ? Branch::query()->find($branchId) : null;
        }

        return (bool) $branch?->isHeadOffice();
    }
}
