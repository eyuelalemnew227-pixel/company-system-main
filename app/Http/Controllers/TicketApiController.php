<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\FiscalMonth;
use App\Models\FiscalYear;
use App\Models\Ticket;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketApiController extends Controller
{
    private const RESOLVED_STATUSES = ['done', 'ticket_approved', 'closed'];
    private const OPEN_STATUSES = ['pending_approval', 'approved', 'not_started', 'in_progress', 'hold'];

    /**
     * List all tickets (or aggregated views) as JSON or CSV.
     * GET /api/tickets
     * GET /api/tickets.json
     * GET /api/reports/tickets
     * GET /api/reports/tickets.json
     */
    public function index(Request $request): JsonResponse|StreamedResponse
    {
        @ini_set('memory_limit', '512M');

        $filters = $this->resolveFilters($request);
        $level = $this->normalizeLevel((string) $request->input('level', 'tickets'));
        $format = strtolower((string) $request->query('format', 'json'));

        $fingerprint = $this->cacheFingerprint($filters);
        $cacheKey = "tickets_api_v1_{$fingerprint}_" . md5(json_encode($filters));

        $dataset = Cache::remember($cacheKey, 120, function () use ($filters) {
            return $this->buildDataset($filters);
        });

        $data = match ($level) {
            'summary' => $dataset['summary'],
            'department' => $dataset['department_summary'],
            'technician' => $dataset['technician_summary'],
            'manager' => $dataset['manager_summary'],
            'product_requests' => $dataset['product_requests'],
            'status_history' => $dataset['status_history'],
            'ratings' => $dataset['ratings'],
            default => $dataset['tickets'],
        };

        if ($format === 'csv') {
            return $this->streamCsv($level, $data);
        }

        if ($request->boolean('raw') || $request->boolean('flat')) {
            return response()->json($data);
        }

        $response = [
            'status' => 'success',
            'level' => $level,
            'count' => is_array($data) && array_is_list($data) ? count($data) : null,
            'filters' => $filters,
            'metrics' => $dataset['summary'],
            'data' => $data,
        ];

        if ($level === 'tickets') {
            $response['department_summary'] = $dataset['department_summary'];
        }

        return response()->json($response);
    }

    /**
     * Get a single ticket with full details, assignments, status history, ratings, and product requests.
     * GET /api/tickets/{id}
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $query = Ticket::query();
        if ($request->boolean('include_deleted')) {
            $query->withTrashed();
        }

        $ticket = $query->with([
            'department:id,name',
            'mainCategory:id,name',
            'subCategory:id,name',
            'asset:id,name,bar_code,article_code',
            'requestor:id,name,email,employee_id',
            'requestor.employee:id,employee_code',
            'requestorBranch:id,name',
            'requestorDepartment:id,name',
            'beneficiaryBranch:id,name',
            'beneficiaryDepartment:id,name',
            'fiscalYear:id,name',
            'fiscalMonth:id,name',
            'assignments.assignee:id,name,email,employee_id',
            'assignments.assignee.employee:id,employee_code',
            'assignments.assignedBy:id,name,email',
            'statusHistory.user:id,name,email',
            'ratings.user:id,name,email',
            'productRequests.product:id,product_name,product_code',
            'productRequests.sparePart:id,name,article_code',
        ])->find($id);

        if (!$ticket) {
            return response()->json([
                'status' => 'error',
                'message' => "Ticket #{$id} not found.",
            ], 404);
        }

        $row = $this->formatTicketRow($ticket);
        $row['assignments'] = $ticket->assignments->sortByDesc('id')->values()->map(fn($a) => [
            'id' => $a->id,
            'assigned_to_id' => $a->assigned_to,
            'assigned_to_name' => $a->assignee?->name,
            'assigned_to_employee_code' => $a->assignee?->employee?->employee_code,
            'assigned_by_id' => $a->assigned_by,
            'assigned_by_name' => $a->assignedBy?->name,
            'assigned_at' => $a->assigned_at?->toDateTimeString(),
            'unassigned_at' => $a->unassigned_at?->toDateTimeString(),
            'is_current' => (bool) $a->is_current,
        ])->all();

        $row['status_history'] = $ticket->statusHistory->sortBy('id')->values()->map(fn($h) => [
            'id' => $h->id,
            'old_status' => $h->old_status,
            'new_status' => $h->new_status,
            'reason' => $h->reason,
            'user_id' => $h->user_id,
            'user_name' => $h->user?->name,
            'changed_at' => $h->created_at?->toDateTimeString(),
        ])->all();

        $row['ratings'] = $ticket->ratings->sortByDesc('id')->values()->map(fn($r) => [
            'id' => $r->id,
            'user_id' => $r->user_id,
            'user_name' => $r->user?->name,
            'stars' => $r->stars,
            'comment' => $r->comment,
            'created_at' => $r->created_at?->toDateTimeString(),
        ])->all();

        $row['product_requests'] = $ticket->productRequests->values()->map(fn($p) => [
            'id' => $p->id,
            'item_type' => $p->spare_part_id ? 'spare_part' : 'product',
            'product_id' => $p->product_id,
            'spare_part_id' => $p->spare_part_id,
            'item_name' => $p->product?->product_name ?? $p->sparePart?->name ?? 'Unknown',
            'item_code' => $p->product?->product_code ?? $p->sparePart?->article_code,
            'quantity' => $p->quantity,
            'uom' => $p->uom,
        ])->all();

        return response()->json([
            'status' => 'success',
            'data' => $row,
        ]);
    }

    protected function resolveFilters(Request $request): array
    {
        $period = strtolower((string) $request->input('period', ''));
        $fiscalYearId = (string) $request->input('fiscal_year_id', $period === 'current' ? 'current' : 'all');
        $fiscalMonthId = (string) $request->input('fiscal_month_id', $period === 'current' ? 'current' : 'all');

        $startDate = (string) ($request->input('start_date', $request->input('date_from', '')) ?? '');
        $endDate = (string) ($request->input('end_date', $request->input('date_to', '')) ?? '');

        $now = Carbon::now();
        if ($fiscalMonthId === 'current') {
            $currentMonth = FiscalMonth::all()->first(fn($m) => $m->gregorian_start_date && $m->gregorian_end_date
                && $now->between(Carbon::parse($m->gregorian_start_date)->startOfDay(), Carbon::parse($m->gregorian_end_date)->endOfDay()));
            $fiscalMonthId = $currentMonth ? (string) $currentMonth->id : 'all';
        }
        if ($fiscalYearId === 'current') {
            $currentYear = FiscalYear::all()->first(fn($y) => $y->gregorian_start_date && $y->gregorian_end_date
                && $now->between(Carbon::parse($y->gregorian_start_date)->startOfDay(), Carbon::parse($y->gregorian_end_date)->endOfDay()));
            $fiscalYearId = $currentYear ? (string) $currentYear->id : 'all';
        }

        // If a fiscal month/year is provided without explicit Gregorian dates, resolve date range too
        // (covers tickets where fiscal_month_id / fiscal_year_id column wasn't set at creation).
        $dateMode = 'created_at';
        if ($startDate === '' && $endDate === '') {
            if ($fiscalMonthId !== '' && $fiscalMonthId !== 'all' && is_numeric($fiscalMonthId)) {
                $month = FiscalMonth::find((int) $fiscalMonthId);
                if ($month && $month->gregorian_start_date && $month->gregorian_end_date) {
                    $startDate = Carbon::parse($month->gregorian_start_date)->toDateString();
                    $endDate = Carbon::parse($month->gregorian_end_date)->toDateString();
                    $dateMode = 'fiscal_or_created';
                }
            } elseif ($fiscalYearId !== '' && $fiscalYearId !== 'all' && is_numeric($fiscalYearId)) {
                $year = FiscalYear::find((int) $fiscalYearId);
                if ($year && $year->gregorian_start_date && $year->gregorian_end_date) {
                    $startDate = Carbon::parse($year->gregorian_start_date)->toDateString();
                    $endDate = Carbon::parse($year->gregorian_end_date)->toDateString();
                    $dateMode = 'fiscal_or_created';
                }
            }
        }

        return [
            'status' => (string) $request->input('status', 'all'),
            'priority' => (string) $request->input('priority', 'all'),
            'severity' => (string) $request->input('severity', 'all'),
            'department_id' => (string) $request->input('department_id', 'all'),
            'reporting_department_id' => (string) $request->input('reporting_department_id', $request->input('requestor_department_id', 'all')),
            'branch_id' => (string) $request->input('branch_id', $request->input('requestor_branch_id', 'all')),
            'beneficiary_branch_id' => (string) $request->input('beneficiary_branch_id', 'all'),
            'main_category_id' => (string) $request->input('main_category_id', 'all'),
            'sub_category_id' => (string) $request->input('sub_category_id', 'all'),
            'assignee_id' => (string) $request->input('assignee_id', $request->input('assigned_to', 'all')),
            'fiscal_year_id' => $fiscalYearId,
            'fiscal_month_id' => $fiscalMonthId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'date_mode' => $dateMode,
            'search' => trim((string) $request->input('search', '')),
            'include_deleted' => $request->boolean('include_deleted'),
        ];
    }

    protected function normalizeLevel(string $level): string
    {
        return match (strtolower(trim($level))) {
            'summary', 'metrics', 'overview', 'kpi' => 'summary',
            'department', 'departments', 'dept' => 'department',
            'technician', 'technicians', 'tech', 'assignee', 'assignees' => 'technician',
            'manager', 'managers' => 'manager',
            'product_requests', 'product_request', 'products', 'items', 'spare_parts' => 'product_requests',
            'status_history', 'history', 'transitions', 'logs' => 'status_history',
            'ratings', 'rating', 'feedback' => 'ratings',
            default => 'tickets',
        };
    }

    protected function cacheFingerprint(array $filters): string
    {
        $table = DB::table('tickets');
        if (!$filters['include_deleted']) {
            $table->whereNull('deleted_at');
        }
        $stats = $table->selectRaw('COUNT(*) as cnt, MAX(updated_at) as max_u')->first();
        return md5(($stats->cnt ?? 0) . '|' . ($stats->max_u ?? ''));
    }

    protected function buildDataset(array $filters): array
    {
        $query = Ticket::query();
        if ($filters['include_deleted']) {
            $query->withTrashed();
        }

        if ($filters['date_mode'] === 'fiscal_or_created') {
            if ($filters['fiscal_month_id'] !== 'all' && is_numeric($filters['fiscal_month_id'])) {
                $fmId = (int) $filters['fiscal_month_id'];
                $start = Carbon::parse($filters['start_date'])->startOfDay();
                $end = Carbon::parse($filters['end_date'])->endOfDay();
                $query->where(function ($q) use ($fmId, $start, $end) {
                    $q->where('fiscal_month_id', $fmId)
                        ->orWhere(function ($inner) use ($start, $end) {
                            $inner->whereNull('fiscal_month_id')
                                ->whereBetween('created_at', [$start, $end]);
                        });
                });
            } elseif ($filters['fiscal_year_id'] !== 'all' && is_numeric($filters['fiscal_year_id'])) {
                $fyId = (int) $filters['fiscal_year_id'];
                $start = Carbon::parse($filters['start_date'])->startOfDay();
                $end = Carbon::parse($filters['end_date'])->endOfDay();
                $query->where(function ($q) use ($fyId, $start, $end) {
                    $q->where('fiscal_year_id', $fyId)
                        ->orWhere(function ($inner) use ($start, $end) {
                            $inner->whereNull('fiscal_year_id')
                                ->whereBetween('created_at', [$start, $end]);
                        });
                });
            }
        } else {
            if ($filters['start_date'] !== '' && $filters['end_date'] !== '') {
                try {
                    $query->whereBetween('created_at', [
                        Carbon::parse($filters['start_date'])->startOfDay(),
                        Carbon::parse($filters['end_date'])->endOfDay(),
                    ]);
                } catch (\Throwable $e) {
                }
            } elseif ($filters['start_date'] !== '') {
                try {
                    $query->where('created_at', '>=', Carbon::parse($filters['start_date'])->startOfDay());
                } catch (\Throwable $e) {
                }
            } elseif ($filters['end_date'] !== '') {
                try {
                    $query->where('created_at', '<=', Carbon::parse($filters['end_date'])->endOfDay());
                } catch (\Throwable $e) {
                }
            }
        }

        if ($filters['status'] !== '' && $filters['status'] !== 'all') {
            $statuses = array_filter(array_map('trim', explode(',', $filters['status'])));
            if (count($statuses) === 1) {
                $query->where('status', $statuses[0]);
            } elseif (!empty($statuses)) {
                $query->whereIn('status', $statuses);
            }
        }

        if ($filters['priority'] !== '' && $filters['priority'] !== 'all') {
            $query->where('priority', $filters['priority']);
        }

        if ($filters['severity'] !== '' && $filters['severity'] !== 'all') {
            $query->where('severity', $filters['severity']);
        }

        if ($filters['department_id'] !== '' && $filters['department_id'] !== 'all' && is_numeric($filters['department_id'])) {
            $query->where('department_id', (int) $filters['department_id']);
        }

        if ($filters['reporting_department_id'] !== '' && $filters['reporting_department_id'] !== 'all' && is_numeric($filters['reporting_department_id'])) {
            $query->where('requestor_department_id', (int) $filters['reporting_department_id']);
        }

        if ($filters['branch_id'] !== '' && $filters['branch_id'] !== 'all' && is_numeric($filters['branch_id'])) {
            $query->where('requestor_branch_id', (int) $filters['branch_id']);
        }

        if ($filters['beneficiary_branch_id'] !== '' && $filters['beneficiary_branch_id'] !== 'all' && is_numeric($filters['beneficiary_branch_id'])) {
            $query->where('beneficiary_branch_id', (int) $filters['beneficiary_branch_id']);
        }

        if ($filters['main_category_id'] !== '' && $filters['main_category_id'] !== 'all' && is_numeric($filters['main_category_id'])) {
            $query->where('ticket_main_category_id', (int) $filters['main_category_id']);
        }

        if ($filters['sub_category_id'] !== '' && $filters['sub_category_id'] !== 'all' && is_numeric($filters['sub_category_id'])) {
            $query->where('ticket_sub_category_id', (int) $filters['sub_category_id']);
        }

        if ($filters['assignee_id'] !== '' && $filters['assignee_id'] !== 'all' && is_numeric($filters['assignee_id'])) {
            $assigneeId = (int) $filters['assignee_id'];
            $query->whereHas('assignments', function ($q) use ($assigneeId) {
                $q->where('assigned_to', $assigneeId)->where('is_current', true);
            });
        }

        if ($filters['search'] !== '') {
            $term = $filters['search'];
            $query->where(function ($q) use ($term) {
                $q->where('id', 'like', "%{$term}%")
                    ->orWhere('title', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%")
                    ->orWhere('requestor_full_name', 'like', "%{$term}%");
            });
        }

        $tickets = $query->with([
            'department:id,name',
            'mainCategory:id,name',
            'subCategory:id,name',
            'asset:id,name,bar_code,article_code',
            'requestor:id,name,email,employee_id',
            'requestor.employee:id,employee_code',
            'requestorBranch:id,name',
            'requestorDepartment:id,name',
            'beneficiaryBranch:id,name',
            'beneficiaryDepartment:id,name',
            'fiscalYear:id,name',
            'fiscalMonth:id,name',
            'assignments.assignee:id,name,email,employee_id',
            'assignments.assignee.employee:id,employee_code',
            'assignments.assignedBy:id,name',
            'statusHistory.user:id,name',
            'ratings.user:id,name',
            'productRequests.product:id,product_name,product_code',
            'productRequests.sparePart:id,name,article_code',
        ])->latest('created_at')->get();

        $ticketRows = $tickets->map(fn(Ticket $t) => $this->formatTicketRow($t))->values()->all();

        $productRequests = [];
        $statusHistory = [];
        $ratings = [];

        foreach ($tickets as $t) {
            foreach ($t->productRequests as $p) {
                $productRequests[] = [
                    'id' => $p->id,
                    'ticket_id' => $t->id,
                    'ticket_status' => $t->status?->value,
                    'ticket_date' => $t->created_at?->toDateString(),
                    'department_name' => $t->department?->name,
                    'requestor_branch' => $t->requestorBranch?->name,
                    'beneficiary_branch' => $t->beneficiaryBranch?->name,
                    'sub_category' => $t->subCategory?->name,
                    'fiscal_year' => $t->fiscalYear?->name,
                    'fiscal_month' => $t->fiscalMonth?->name,
                    'item_type' => $p->spare_part_id ? 'spare_part' : 'product',
                    'product_id' => $p->product_id,
                    'spare_part_id' => $p->spare_part_id,
                    'item_name' => $p->product?->product_name ?? $p->sparePart?->name ?? 'Unknown',
                    'item_code' => $p->product?->product_code ?? $p->sparePart?->article_code,
                    'quantity' => $p->quantity,
                    'uom' => $p->uom,
                ];
            }

            foreach ($t->statusHistory->sortBy('id') as $h) {
                $statusHistory[] = [
                    'id' => $h->id,
                    'ticket_id' => $t->id,
                    'department_name' => $t->department?->name,
                    'old_status' => $h->old_status,
                    'new_status' => $h->new_status,
                    'reason' => $h->reason,
                    'user_id' => $h->user_id,
                    'user_name' => $h->user?->name,
                    'changed_at' => $h->created_at?->toDateTimeString(),
                ];
            }

            foreach ($t->ratings as $r) {
                $ratings[] = [
                    'id' => $r->id,
                    'ticket_id' => $t->id,
                    'ticket_title' => $t->title ?: ($t->mainCategory?->name ?? "Ticket #{$t->id}"),
                    'department_name' => $t->department?->name,
                    'branch_name' => $t->requestorBranch?->name,
                    'user_id' => $r->user_id,
                    'user_name' => $r->user?->name,
                    'stars' => $r->stars,
                    'comment' => $r->comment,
                    'created_at' => $r->created_at?->toDateTimeString(),
                ];
            }
        }

        $summary = $this->buildSummary($tickets, $ratings);
        $departmentSummary = $this->buildDepartmentSummary($tickets, $ratings);
        $technicianSummary = $this->buildTechnicianSummary($tickets);
        $managerSummary = $this->buildManagerSummary($tickets, $filters);

        return [
            'tickets' => $ticketRows,
            'summary' => $summary,
            'department_summary' => $departmentSummary,
            'technician_summary' => $technicianSummary,
            'manager_summary' => $managerSummary,
            'product_requests' => $productRequests,
            'status_history' => $statusHistory,
            'ratings' => $ratings,
        ];
    }

    protected function formatTicketRow(Ticket $t): array
    {
        $currentAssignment = $t->assignments->firstWhere('is_current', true)
            ?? $t->assignments->sortByDesc('id')->first();
        $lastStatusEntry = $t->statusHistory->sortByDesc('id')->first();
        $firstRating = $t->ratings->sortByDesc('id')->first();

        $statusValue = $t->status?->value ?? 'pending_approval';
        $isResolved = in_array($statusValue, self::RESOLVED_STATUSES, true);
        $resolvedAt = $t->closed_at ?? $t->done_at ?? ($isResolved ? $t->updated_at : null);

        $resolutionHours = null;
        if ($isResolved && $t->created_at && $resolvedAt) {
            $resolutionHours = round(Carbon::parse($t->created_at)->diffInMinutes(Carbon::parse($resolvedAt)) / 60.0, 2);
        }

        $lastStatusUpdatedAt = $lastStatusEntry?->created_at
            ?? $t->closed_at
            ?? $t->done_at
            ?? $t->in_progress_at
            ?? $t->assigned_at
            ?? $t->updated_at;

        return [
            'id' => $t->id,
            'title' => $t->title ?: ($t->mainCategory?->name ?? "Ticket #{$t->id}"),
            'description' => $t->description,
            'status' => $statusValue,
            'priority' => $t->priority?->value ?? 'medium',
            'severity' => $t->severity?->value,
            'department_id' => $t->department_id,
            'department_name' => $t->department?->name ?? '—',
            'reported_to' => $t->department?->name ?? '—',
            'reporting_department_id' => $t->requestor_department_id,
            'reporting_department' => $t->requestorDepartment?->name ?? '—',
            'main_category_id' => $t->ticket_main_category_id,
            'main_category' => $t->mainCategory?->name ?? '—',
            'sub_category_id' => $t->ticket_sub_category_id,
            'sub_category' => $t->subCategory?->name ?? '—',
            'asset_id' => $t->ticket_asset_id,
            'asset_name' => $t->asset?->name,
            'asset_barcode' => $t->asset?->bar_code,
            'asset_article_code' => $t->asset?->article_code,
            'requestor_user_id' => $t->user_id,
            'requestor_name' => $t->requestor_full_name ?: ($t->requestor?->name ?? '—'),
            'requestor_employee_code' => $t->requestor?->employee?->employee_code,
            'requestor_phone' => $t->requestor_phone,
            'requestor_branch_id' => $t->requestor_branch_id,
            'branch_name' => $t->requestorBranch?->name ?? '—',
            'beneficiary_branch_id' => $t->beneficiary_branch_id,
            'beneficiary_branch' => $t->beneficiaryBranch?->name,
            'beneficiary_department_id' => $t->beneficiary_department_id,
            'beneficiary_department' => $t->beneficiaryDepartment?->name,
            'parent_ticket_id' => $t->parent_ticket_id,
            'fiscal_year_id' => $t->fiscal_year_id,
            'fiscal_year' => $t->fiscalYear?->name,
            'fiscal_month_id' => $t->fiscal_month_id,
            'fiscal_month' => $t->fiscalMonth?->name,
            'assignee_id' => $currentAssignment?->assigned_to,
            'assignee_name' => $currentAssignment?->assignee?->name ?? 'Unassigned',
            'assignee_employee_code' => $currentAssignment?->assignee?->employee?->employee_code,
            'assigned_by_name' => $currentAssignment?->assignedBy?->name,
            'assigned_at' => ($currentAssignment?->assigned_at ?? $currentAssignment?->created_at ?? $t->assigned_at)?->toDateTimeString(),
            'reported_date' => $t->created_at?->toDateString(),
            'created_at' => $t->created_at?->toDateTimeString(),
            'in_progress_at' => $t->in_progress_at?->toDateTimeString(),
            'done_at' => $t->done_at?->toDateTimeString(),
            'closed_at' => $t->closed_at?->toDateTimeString(),
            'hold_at' => $t->hold_at?->toDateTimeString(),
            'escalation_at' => $t->escalation_at?->toDateTimeString(),
            'rejection_at' => $t->rejection_at?->toDateTimeString(),
            'resolved_at' => $resolvedAt?->toDateTimeString(),
            'resolution_hours' => $resolutionHours,
            'last_status_updated_at' => $lastStatusUpdatedAt?->toDateTimeString(),
            'last_status_updated_by' => $lastStatusEntry?->user?->name,
            'updated_at' => $t->updated_at?->toDateTimeString(),
            'deadline' => $t->deadline?->toDateString(),
            'preferred_deadline' => $t->preferred_deadline?->toDateString(),
            'hold_reason' => $t->hold_reason,
            'escalation_reason' => $t->escalation_reason,
            'rejection_reason' => $t->rejection_reason,
            'rating' => $firstRating?->stars,
            'rating_comment' => $firstRating?->comment,
            'product_requests_count' => $t->productRequests->count(),
            'has_image' => !empty($t->image_path),
            'image_url' => $t->image_url,
            'is_deleted' => $t->trashed(),
            'deleted_at' => $t->deleted_at?->toDateTimeString(),
        ];
    }

    protected function buildSummary(Collection $tickets, array $ratings): array
    {
        $total = $tickets->count();
        $resolved = $tickets->filter(fn(Ticket $t) => in_array($t->status?->value, self::RESOLVED_STATUSES, true));
        $openCount = $tickets->filter(fn(Ticket $t) => in_array($t->status?->value, self::OPEN_STATUSES, true))->count();
        $escalatedCount = $tickets->filter(fn(Ticket $t) => $t->status?->value === 'escalated')->count();
        $rejectedCount = $tickets->filter(fn(Ticket $t) => $t->status?->value === 'rejected')->count();

        $resolutionHours = $resolved->map(function (Ticket $t) {
            $resolvedAt = $t->closed_at ?? $t->done_at ?? $t->updated_at;
            return ($t->created_at && $resolvedAt)
                ? Carbon::parse($t->created_at)->diffInMinutes(Carbon::parse($resolvedAt)) / 60.0
                : null;
        })->filter(fn($v) => $v !== null);

        $byStatus = [];
        foreach (TicketStatus::cases() as $case) {
            $byStatus[$case->value] = $tickets->filter(fn(Ticket $t) => $t->status?->value === $case->value)->count();
        }

        $byPriority = [];
        foreach (['urgent', 'high', 'medium', 'low'] as $pri) {
            $byPriority[$pri] = $tickets->filter(fn(Ticket $t) => ($t->priority?->value ?? 'medium') === $pri)->count();
        }

        $stars = array_column($ratings, 'stars');

        return [
            'total_tickets' => $total,
            'resolved_tickets' => $resolved->count(),
            'open_tickets' => $openCount,
            'escalated_tickets' => $escalatedCount,
            'rejected_tickets' => $rejectedCount,
            'resolution_rate' => $total > 0 ? round(($resolved->count() / $total) * 100, 1) : 0.0,
            'avg_resolution_hours' => $resolutionHours->isNotEmpty() ? round($resolutionHours->avg(), 1) : 0.0,
            'avg_rating' => !empty($stars) ? round(array_sum($stars) / count($stars), 1) : 0.0,
            'ratings_count' => count($stars),
            'by_status' => $byStatus,
            'by_priority' => $byPriority,
        ];
    }

    protected function buildDepartmentSummary(Collection $tickets, array $ratings): array
    {
        $ratingsByTicket = [];
        foreach ($ratings as $r) {
            $ratingsByTicket[$r['ticket_id']][] = $r['stars'];
        }

        $groups = $tickets->groupBy(fn(Ticket $t) => (string) ($t->department_id ?? 0));
        $result = [];

        foreach ($groups as $deptIdKey => $group) {
            $first = $group->first();
            $total = $group->count();
            $resolved = $group->filter(fn(Ticket $t) => in_array($t->status?->value, self::RESOLVED_STATUSES, true));
            $open = $group->filter(fn(Ticket $t) => in_array($t->status?->value, self::OPEN_STATUSES, true))->count();
            $escalated = $group->filter(fn(Ticket $t) => $t->status?->value === 'escalated')->count();
            $rejected = $group->filter(fn(Ticket $t) => $t->status?->value === 'rejected')->count();

            $hours = $resolved->map(function (Ticket $t) {
                $resolvedAt = $t->closed_at ?? $t->done_at ?? $t->updated_at;
                return ($t->created_at && $resolvedAt)
                    ? Carbon::parse($t->created_at)->diffInMinutes(Carbon::parse($resolvedAt)) / 60.0
                    : null;
            })->filter(fn($v) => $v !== null);

            $deptStars = [];
            foreach ($group as $t) {
                foreach ($ratingsByTicket[$t->id] ?? [] as $s) {
                    $deptStars[] = $s;
                }
            }

            $result[] = [
                'department_id' => $first?->department_id,
                'department_name' => $first?->department?->name ?? 'Unassigned',
                'total_tickets' => $total,
                'resolved_tickets' => $resolved->count(),
                'open_tickets' => $open,
                'escalated_tickets' => $escalated,
                'rejected_tickets' => $rejected,
                'resolution_rate' => $total > 0 ? round(($resolved->count() / $total) * 100, 1) : 0.0,
                'avg_resolution_hours' => $hours->isNotEmpty() ? round($hours->avg(), 1) : 0.0,
                'avg_rating' => !empty($deptStars) ? round(array_sum($deptStars) / count($deptStars), 1) : 0.0,
            ];
        }

        usort($result, fn($a, $b) => $b['total_tickets'] <=> $a['total_tickets'] ?: strcmp($a['department_name'], $b['department_name']));
        return $result;
    }

    protected function buildTechnicianSummary(Collection $tickets): array
    {
        $map = [];

        foreach ($tickets as $t) {
            $isResolved = in_array($t->status?->value, self::RESOLVED_STATUSES, true);
            $resolvedAt = $t->closed_at ?? $t->done_at ?? ($isResolved ? $t->updated_at : null);
            $hours = ($isResolved && $t->created_at && $resolvedAt)
                ? Carbon::parse($t->created_at)->diffInMinutes(Carbon::parse($resolvedAt)) / 60.0
                : null;
            $stars = $t->ratings->pluck('stars')->all();

            $assignees = $t->assignments->pluck('assignee')->filter()->unique('id');
            foreach ($assignees as $user) {
                $uid = $user->id;
                if (!isset($map[$uid])) {
                    $map[$uid] = [
                        'id' => $uid,
                        'name' => $user->name,
                        'email' => $user->email,
                        'employee_code' => $user->employee?->employee_code,
                        'assigned_count' => 0,
                        'resolved_count' => 0,
                        'hours' => [],
                        'stars' => [],
                    ];
                }
                $map[$uid]['assigned_count']++;
                if ($isResolved) {
                    $map[$uid]['resolved_count']++;
                    if ($hours !== null) {
                        $map[$uid]['hours'][] = $hours;
                    }
                }
                foreach ($stars as $s) {
                    $map[$uid]['stars'][] = $s;
                }
            }
        }

        $result = [];
        foreach ($map as $item) {
            $result[] = [
                'id' => $item['id'],
                'name' => $item['name'],
                'email' => $item['email'],
                'employee_code' => $item['employee_code'],
                'assigned_count' => $item['assigned_count'],
                'resolved_count' => $item['resolved_count'],
                'completion_rate' => $item['assigned_count'] > 0 ? round(($item['resolved_count'] / $item['assigned_count']) * 100, 1) : 0.0,
                'avg_resolution_hours' => !empty($item['hours']) ? round(array_sum($item['hours']) / count($item['hours']), 1) : 0.0,
                'avg_rating' => !empty($item['stars']) ? round(array_sum($item['stars']) / count($item['stars']), 1) : 0.0,
            ];
        }

        usort($result, fn($a, $b) => $b['resolved_count'] <=> $a['resolved_count'] ?: $b['assigned_count'] <=> $a['assigned_count']);
        return $result;
    }

    protected function buildManagerSummary(Collection $tickets, array $filters): array
    {
        $managersQuery = DB::table('managers')
            ->join('employees', 'managers.employee_id', '=', 'employees.id')
            ->join('users', 'users.employee_id', '=', 'employees.id')
            ->join('departments', 'employees.department_id', '=', 'departments.id')
            ->select('users.id as user_id', 'users.name as manager_name', 'users.email', 'departments.id as dept_id', 'departments.name as dept_name');

        if ($filters['department_id'] !== '' && $filters['department_id'] !== 'all' && is_numeric($filters['department_id'])) {
            $managersQuery->where('departments.id', (int) $filters['department_id']);
        }

        $managers = $managersQuery->get();

        return $managers->map(function ($mgr) use ($tickets) {
            $deptTickets = $tickets->filter(fn(Ticket $t) => (int) $t->department_id === (int) $mgr->dept_id);
            $total = $deptTickets->count();
            $resolved = $deptTickets->filter(fn(Ticket $t) => in_array($t->status?->value, self::RESOLVED_STATUSES, true));
            $open = $deptTickets->filter(fn(Ticket $t) => in_array($t->status?->value, self::OPEN_STATUSES, true))->count();
            $escalated = $deptTickets->filter(fn(Ticket $t) => $t->status?->value === 'escalated')->count();

            $hours = $resolved->map(function (Ticket $t) {
                $resolvedAt = $t->closed_at ?? $t->done_at ?? $t->updated_at;
                return ($t->created_at && $resolvedAt)
                    ? Carbon::parse($t->created_at)->diffInMinutes(Carbon::parse($resolvedAt)) / 60.0
                    : null;
            })->filter(fn($v) => $v !== null);

            return [
                'user_id' => $mgr->user_id,
                'manager_name' => $mgr->manager_name,
                'email' => $mgr->email,
                'department_id' => $mgr->dept_id,
                'department_name' => $mgr->dept_name,
                'total_tickets' => $total,
                'resolved_tickets' => $resolved->count(),
                'open_tickets' => $open,
                'escalated_tickets' => $escalated,
                'avg_resolution_hours' => $hours->isNotEmpty() ? round($hours->avg(), 1) : 0.0,
                'resolution_rate' => $total > 0 ? round(($resolved->count() / $total) * 100, 1) : 0.0,
            ];
        })->sortByDesc('total_tickets')->values()->all();
    }

    protected function streamCsv(string $level, array $data): StreamedResponse
    {
        $filename = "tickets_{$level}_" . date('Y_m_d_His') . ".csv";
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $rows = array_is_list($data) ? $data : [$data];

        return response()->stream(function () use ($rows) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

            if (!empty($rows)) {
                fputcsv($file, array_keys($rows[0]));
                foreach ($rows as $row) {
                    $flat = array_map(function ($val) {
                        if (is_array($val) || is_object($val)) {
                            return json_encode($val, JSON_UNESCAPED_UNICODE);
                        }
                        if (is_bool($val)) {
                            return $val ? '1' : '0';
                        }
                        return $val;
                    }, $row);
                    fputcsv($file, $flat);
                }
            }

            fclose($file);
        }, 200, $headers);
    }
}
