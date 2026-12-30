<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Enums\TicketSeverity;
use App\Enums\TicketStatus;
use App\Http\Requests\TicketStatusRequest;
use App\Http\Requests\TicketStoreRequest;
use App\Http\Requests\TicketAssignRequest;
use App\Http\Requests\TicketRateRequest;
use App\Models\Department;
use App\Models\FiscalMonth;
use App\Models\FiscalYear;
use App\Models\Branch;
use App\Models\Position;
use App\Models\StoreBalance;
use App\Models\Ticket;
use App\Models\TicketAsset;
use App\Models\TicketHiringAction;
use App\Models\TicketSubCategory;
use App\Models\TicketMainCategory;
use App\Models\User;
use App\Services\TicketActionService;
use App\Services\TicketVisibilityService;
use App\Services\TelegramTicketNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TicketController extends Controller
{
    private const PURCHASE_DEPT_ID = 18068;
    private const PURCHASE_REQUEST_CAT_ID = 26;
    private const SPARE_PART_PURCHASE_REQUEST_CAT_ID = 27;

    public function __construct(
        private readonly TicketActionService $actionService,
        private readonly \App\Services\TicketStatusService $statusService,
        private readonly TicketVisibilityService $visibilityService
    ) {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Ticket::query()->with(['department', 'mainCategory', 'subCategory', 'asset', 'requestorBranch', 'assignments.assignee']);

        // 1. Authorization Scoping
        $this->visibilityService->applyIndexScope($query, $user);

        // 2. Filters & Search
        $query->when($request->search, function ($q, $search) {
            $q->where(function ($inner) use ($search) {
                $inner->where('id', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('requestor_full_name', 'like', "%{$search}%");
            });
        })
            ->when($request->status, fn($q, $v) => $q->where('status', $v))
            ->when($request->department_id, fn($q, $v) => $q->where('department_id', $v))
            ->when($request->severity, fn($q, $v) => $q->where('severity', $v))
            ->when($request->priority, fn($q, $v) => $q->where('priority', $v))
            ->when($request->main_category_id, fn($q, $v) => $q->where('ticket_main_category_id', $v))
            ->when($request->fiscal_year_id, fn($q, $v) => $q->where('fiscal_year_id', $v))
            ->when($request->fiscal_month_id, fn($q, $v) => $q->where('fiscal_month_id', $v))
            ->when($request->requestor_branch_id, fn($q, $v) => $q->where('requestor_branch_id', $v))
            ->when($request->assigned_to, function ($q, $v) {
                $q->whereHas('assignments', fn ($assignment) => $assignment->where('is_current', true)->where('assigned_to', $v));
            })
            ->when($request->start_date, fn($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->end_date, fn($q, $v) => $q->whereDate('created_at', '<=', $v));

        $tickets = $query
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $tickets->getCollection()->transform(function ($t) use ($user) {
            $t->allowed_statuses = $this->getAvailableStatusesForUser($user, $t);
            $t->can_assign = $this->canUserAssignTicket($user, $t);
            return $t;
        });

        // 3. Filter Options for UI
        return Inertia::render('tickets/index', [
            'tickets' => $tickets,
            'filters' => $request->only(['search', 'status', 'department_id', 'severity', 'main_category_id', 'fiscal_year_id', 'fiscal_month_id', 'requestor_branch_id', 'assigned_to', 'start_date', 'end_date']),
            'can_create' => $user->can('ticket.create'),
            'options' => [
                'statuses' => array_column(TicketStatus::cases(), 'value'),
                'severities' => array_column(TicketSeverity::cases(), 'value'),
                'priorities' => array_column(TicketPriority::cases(), 'value'),
                'departments' => Department::select('id', 'name')->orderBy('name')->get(),
                'categories' => TicketMainCategory::select('id', 'name')->orderBy('name')->get(),
                'fiscalYears' => FiscalYear::all(['id', 'name']),
                'fiscalMonths' => FiscalMonth::all(['id', 'name', 'fiscal_year_id']),
                'branches' => \App\Models\Branch::select('id', 'name')->orderBy('name')->get(),
                'assignableUsers' => User::where('users.is_active', true)
                    ->whereHas('employee', fn ($q) => $q->where('status', 'active'))
                    ->select('users.id', 'users.name', 'users.email', 'employees.department_id')
                    ->leftJoin('employees', 'users.employee_id', '=', 'employees.id')
                    ->orderBy('users.name')
                    ->get()
                    ->map(fn($u) => [
                        'id' => $u->id,
                        'name' => $u->name,
                        'email' => $u->email,
                        'department_id' => $u->department_id,
                    ]),
            ]
        ]);
    }

    public function export(Request $request)
    {
        $user = $request->user();
        $query = \App\Models\Ticket::query()->with([
            'department',
            'mainCategory',
            'subCategory',
            'asset',
            'requestorBranch',
            'beneficiaryBranch',
            'fiscalYear',
            'fiscalMonth',
            'productRequests.product',
            'productRequests.sparePart'
        ]);

        // 1. Authorization Scoping
        if ($user->can('ticket.view.all')) {
            // Full global access
        } else {
            $managedIds = $user->managedDepartmentIds();
            $query->where(function ($q) use ($user, $managedIds) {
                $q->where('user_id', $user->id)
                    ->orWhereHas('assignments', function ($sq) use ($user) {
                        $sq->where('assigned_to', $user->id);
                    })
                    ->orWhereIn('department_id', $managedIds);
            });
        }

        // 2. Filters & Search
        $query->when($request->search, function ($q, $search) {
            $q->where(function ($inner) use ($search) {
                $inner->where('id', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('requestor_full_name', 'like', "%{$search}%");
            });
        })
            ->when($request->status, fn($q, $v) => $q->where('status', $v))
            ->when($request->department_id, fn($q, $v) => $q->where('department_id', $v))
            ->when($request->severity, fn($q, $v) => $q->where('severity', $v))
            ->when($request->priority, fn($q, $v) => $q->where('priority', $v))
            ->when($request->main_category_id, fn($q, $v) => $q->where('ticket_main_category_id', $v))
            ->when($request->fiscal_year_id, fn($q, $v) => $q->where('fiscal_year_id', $v))
            ->when($request->fiscal_month_id, fn($q, $v) => $q->where('fiscal_month_id', $v))
            ->when($request->requestor_branch_id, fn($q, $v) => $q->where('requestor_branch_id', $v))
            ->when($request->assigned_to, function ($q, $v) {
                $q->whereHas('assignments', fn ($assignment) => $assignment->where('is_current', true)->where('assigned_to', $v));
            })
            ->when($request->start_date, fn($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->end_date, fn($q, $v) => $q->whereDate('created_at', '<=', $v));

        $tickets = $query->latest()->get();

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="tickets-export-' . date('Y-m-d-His') . '.csv"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ];

        return response()->stream(function () use ($tickets, $request) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM for Excel

            // If the filter is explicitly set to Purchase Department (18068)
            $isPurchaseDept = $request->department_id == self::PURCHASE_DEPT_ID;

            if ($isPurchaseDept) {
                fputcsv($out, [
                    'Ticket ID',
                    'Fiscal Year',
                    'Fiscal Month',
                    'Requestor Branch',
                    'Beneficiary Branch',
                    'Child Category',
                    'Product / Spare Part',
                    'Product Code',
                    'Quantity',
                    'UOM',
                    'Ticket Date',
                    'Status',
                ]);

                foreach ($tickets as $ticket) {
                    if ($ticket->productRequests->isEmpty()) {
                        continue;
                    }
                    foreach ($ticket->productRequests as $req) {
                        $productName = $req->product ? $req->product->product_name : ($req->sparePart ? $req->sparePart->name : 'Unknown');
                        $productCode = $req->product ? $req->product->product_code : ($req->sparePart ? $req->sparePart->article_code : '');

                        fputcsv($out, [
                            $ticket->id,
                            $ticket->fiscalYear?->name ?? '-',
                            $ticket->fiscalMonth?->name ?? '-',
                            $ticket->requestorBranch?->name ?? '-',
                            $ticket->beneficiaryBranch?->name ?? '-',
                            $ticket->subCategory?->name ?? '-',
                            $productName,
                            $productCode,
                            $req->quantity,
                            $req->uom,
                            $ticket->created_at->format('Y-m-d H:i:s'),
                            $ticket->status->value ?? '-',
                        ]);
                    }
                }
            } else {
                fputcsv($out, [
                    'ID',
                    'Fiscal Year',
                    'Fiscal Month',
                    'Title',
                    'Department',
                    'Main Category',
                    'Sub Category',
                    'Requestor Branch',
                    'Status',
                    'Priority',
                    'Date Created'
                ]);

                foreach ($tickets as $ticket) {
                    fputcsv($out, [
                        $ticket->id,
                        $ticket->fiscalYear?->name ?? '-',
                        $ticket->fiscalMonth?->name ?? '-',
                        $ticket->title,
                        $ticket->department?->name ?? '-',
                        $ticket->mainCategory?->name ?? '-',
                        $ticket->subCategory?->name ?? '-',
                        $ticket->requestorBranch?->name ?? '-',
                        $ticket->status->value ?? '-',
                        $ticket->priority->value ?? '-',
                        $ticket->created_at->format('Y-m-d H:i:s'),
                    ]);
                }
            }
            fclose($out);
        }, 200, $headers);
    }

    public function create(Request $request)
    {
        $parentTicketId = $request->integer('parent_ticket_id');

        if ($parentTicketId) {
            $parentTicket = Ticket::findOrFail($parentTicketId);
            // Allow access if the user can view the parent ticket (covers Managers and Assignees)
            $this->authorize('view', $parentTicket);
        } else {
            $this->authorize('create', Ticket::class);
        }

        $isSparePartRequest = $request->boolean('spare_part_request');
        $purchaseRequestCatId = $isSparePartRequest ? self::SPARE_PART_PURCHASE_REQUEST_CAT_ID : self::PURCHASE_REQUEST_CAT_ID;

        // Synchronize ChildCategories for Purchase Request category if it exists
        if (TicketMainCategory::where('id', self::PURCHASE_REQUEST_CAT_ID)->exists()) {
            $childCategories = \App\Models\ChildCategory::where('status', 'Active')->get();
            foreach ($childCategories as $cc) {
                TicketSubCategory::updateOrCreate([
                    'ticket_main_category_id' => self::PURCHASE_REQUEST_CAT_ID,
                    'name' => $cc->child_name, // Match by name to satisfy unique constraint
                ], [
                    'child_category_id' => $cc->id,
                    'is_active' => true,
                ]);
            }
        }

        // Synchronize Spare Part Categories as TicketSubCategories for Spare Part Mode
        $spareCats = \App\Models\SparePartCategory::all();
        $sparePartSubCategories = [];
        foreach ($spareCats as $sc) {
            $sub = TicketSubCategory::updateOrCreate([
                'ticket_main_category_id' => self::SPARE_PART_PURCHASE_REQUEST_CAT_ID,
                'name' => $sc->name, // Match by name to satisfy unique constraint
            ], [
                'spare_part_category_id' => $sc->id,
                'is_active' => true,
            ]);
            $sparePartSubCategories[] = [
                'id' => $sub->id,
                'name' => $sub->name,
                'spare_part_category_id' => $sc->id,
            ];
        }

        $spareParts = \App\Models\SparePart::with('category:id,name')->orderBy('name')->get(['id', 'name', 'article_code', 'description', 'spare_part_category_id']);

        $user = auth()->user();
        $userDeptIds = array_filter([
            $user->department_id,
            $user->employee?->department_id,
        ]);
        $managedDeptIds = $user->managedDepartmentIds() ?? [];
        $excludedDeptIds = array_unique(array_merge($userDeptIds, $managedDeptIds));

        $departmentsQuery = Department::where('is_active_on_ticketing', true);
        $isTechOrManager = $user->hasAnyRole(['Ticket Technician', 'Technician', 'Ticket Manager', 'Department Manager', 'IT Technician', 'Support Technician'])
            || !empty($managedDeptIds)
            || $user->can('ticket.assign')
            || $user->can('ticket.status.update')
            || $user->can('ticket.view.department');

        if ($isTechOrManager && !empty($excludedDeptIds)) {
            $departmentsQuery->whereNotIn('id', $excludedDeptIds);
        }

        return Inertia::render('tickets/create', [
            'departments' => $departmentsQuery->orderBy('name')->get(),
            'mainCategories' => TicketMainCategory::where('is_active', true)
                ->with(['subCategories' => fn($q) => $q->where('is_active', true)])
                ->orderBy('name')->get(),
            'subCategories' => TicketSubCategory::where('is_active', true)->orderBy('name')->get(),
            'assets' => TicketAsset::where('is_active', true)->orderBy('name')->get(),
            'severities' => array_column(TicketSeverity::cases(), 'value'),
            'products' => \App\Models\Product::where('status', 'Active')->where('is_purchasable', true)->orderBy('product_name')->get(['id', 'product_name', 'product_code', 'child_category_id']),
            'purchaseRequestCatId' => $purchaseRequestCatId,
            'purchaseDeptId' => self::PURCHASE_DEPT_ID,
            // Spare part request props
            'isSparePartRequest' => $isSparePartRequest,
            'parentTicketId' => $request->integer('parent_ticket_id') ?: null,
            'sparePartCategories' => $sparePartSubCategories,
            'spareParts' => $spareParts,
            // Beneficiary selection
            'branches' => Branch::orderBy('name')->get(['id', 'name', 'branch_code'])->map(fn (Branch $branch) => [
                'id' => $branch->id,
                'name' => $branch->name,
                'is_head_office' => $branch->isHeadOffice(),
            ])->values(),
            'canSubmitHiringForOtherBranches' => (bool) $user->can('ticket.hiring.submit-for-other-branches'),
            'positions' => Position::query()->get(['id', 'title'])
                ->map(fn (Position $position) => [
                    'id' => $position->id,
                    'name' => trim((string) $position->title),
                ])
                ->sortBy(fn (array $position) => mb_strtolower($position['name']), SORT_NATURAL)
                ->values(),
            'allDepartments' => Department::orderBy('name')->get(['id', 'name']),
            // Fiscal Year/Month selection (Purchase Request only)
            'fiscalYears' => FiscalYear::all(['id', 'name']),
            'fiscalMonths' => FiscalMonth::all(['id', 'name', 'fiscal_year_id']),
            'hiringExperienceOptions' => Ticket::HIRING_EXPERIENCE_OPTIONS,
        ]);
    }

    public function store(TicketStoreRequest $request)
    {
        $user = $request->user();
        $employee = $user->employee;

        $validated = $request->validated();

        // Enforce that Technicians and Department Managers cannot submit tickets to their own department
        $userDeptIds = array_filter([
            $user->department_id,
            $user->employee?->department_id,
        ]);
        $managedDeptIds = $user->managedDepartmentIds() ?? [];
        $excludedDeptIds = array_unique(array_merge($userDeptIds, $managedDeptIds));

        $isTechOrManager = $user->hasAnyRole(['Ticket Technician', 'Technician', 'Ticket Manager', 'Department Manager', 'IT Technician', 'Support Technician'])
            || !empty($managedDeptIds)
            || $user->can('ticket.assign')
            || $user->can('ticket.status.update')
            || $user->can('ticket.view.department');

        if ($isTechOrManager && in_array((int) $validated['department_id'], array_map('intval', $excludedDeptIds), true)) {
            return redirect()->back()->withErrors([
                'department_id' => 'Technicians and Department Managers cannot submit support tickets to their own department.'
            ]);
        }

        // Ensure cascading consistency
        $this->assertTaxonomyConsistency(
            $validated['department_id'],
            $validated['ticket_main_category_id'],
            $validated['ticket_sub_category_id'],
            $validated['ticket_asset_id'] ?? null
        );

        $title = $request->input('title');
        $sub = TicketSubCategory::find($validated['ticket_sub_category_id']);
        $isHiringRequest = $sub && TicketSubCategory::isHiringRequestName($sub->name);
        if ($isHiringRequest) {
            $title = Position::query()->whereKey($validated['position_id'] ?? null)->value('title') ?: $title;

            if (! $employee?->branch_id || ! $employee?->department_id) {
                return redirect()->back()->withErrors([
                    'beneficiary_branch_id' => 'Your account is missing a branch or department, so this hiring request cannot be submitted.',
                ]);
            }

            if ($user->can('ticket.hiring.submit-for-other-branches')) {
                $selectedBranch = Branch::query()->find($validated['beneficiary_branch_id'] ?? null);
                if (! $selectedBranch?->isHeadOffice()) {
                    $validated['beneficiary_department_id'] = null;
                }
            } else {
                $validated['beneficiary_branch_id'] = $employee->branch_id;
                $validated['beneficiary_department_id'] = $employee->department_id;
            }
        }
        if (!$title) {
            $asset = ($validated['ticket_asset_id'] ?? null) ? TicketAsset::find($validated['ticket_asset_id']) : null;
            $title = $asset?->name ?: ($sub?->name ?: 'Ticket');
        }

        // Ensure description is never null (DB column is NOT NULL)
        if (empty($validated['description'])) {
            $validated['description'] = '';
        }

        // Severity is not collected for hiring requests or purchase categories, but the column is required.
        if ($isHiringRequest || $validated['ticket_main_category_id'] == self::PURCHASE_REQUEST_CAT_ID || $validated['ticket_main_category_id'] == self::SPARE_PART_PURCHASE_REQUEST_CAT_ID) {
            if (empty($validated['severity'])) {
                $validated['severity'] = \App\Enums\TicketSeverity::NoImpact->value;
            }
        }

        if ($request->hasFile('image')) {
            $validated['image_path'] = $request->file('image')->store('tickets/images', 'public');
        }

        return DB::transaction(function () use ($validated, $user, $employee, $title, $request) {
            $ticket = Ticket::create([
                ...collect($validated)->except(['products', 'is_spare_part_request', 'image', 'position_id'])->toArray(),
                'user_id' => $user->id,
                'title' => $title,
                'status' => TicketStatus::PendingApproval,
                'requestor_full_name' => $employee ? ($employee->first_name . ' ' . $employee->last_name) : $user->name,
                'requestor_branch_id' => $employee?->branch_id,
                'requestor_department_id' => $employee?->department_id,
                'requestor_phone' => $employee?->phone,
            ]);

            // Save product requests if present
            if (!empty($validated['products'])) {
                $isSparePart = $validated['is_spare_part_request'] ?? false;
                foreach ($validated['products'] as $product) {
                    if (($product['quantity'] ?? 0) > 0) {
                        $ticket->productRequests()->create([
                            $isSparePart ? 'spare_part_id' : 'product_id' => $product['product_id'],
                            'quantity' => $product['quantity'],
                            'uom' => $product['uom'] ?? null,
                        ]);
                    }
                }
            }

            $this->actionService->logStatusHistory($ticket, $user, null, TicketStatus::PendingApproval->value, null);
            $this->actionService->logActivity($ticket, $user, 'created', null, TicketStatus::PendingApproval->value, null);
            $this->actionService->notifyCreated($ticket);

            return redirect()->route('tickets.show', $ticket)
                ->with('message', 'Ticket submitted and pending approval.')
                ->with('just_created', true);
        });
    }

    public function show(Request $request, Ticket $ticket)
    {
        $this->authorize('view', $ticket);

        $ticket->load([
            'department',
            'requestorBranch',
            'requestorDepartment',
            'beneficiaryBranch',
            'beneficiaryDepartment',
            'mainCategory',
            'subCategory',
            'asset',
            'assignments.assignee',
            'statusHistory.user',
            'activityLogs.user',
            'ratings',
            'productRequests.product.childCategory',
            'productRequests.sparePart.category',
            'fiscalYear:id,name',
            'fiscalMonth:id,name,fiscal_year_id',
            'telegramGroup',
            'hiringActions.user:id,name',
        ]);
        $currentAssignment = $ticket->assignments()->where('is_current', true)->with('assignee')->first();
        $staffOptions = User::where('users.is_active', true)
            ->whereHas('employee', fn ($sq) => $sq->where('status', 'active'))
            ->where(function ($q) use ($ticket) {
                $q->whereHas('employee', fn($sq) => $sq->where('department_id', $ticket->department_id)->where('status', 'active'))
                  ->orWhereHas('roles', fn($sq) => $sq->whereIn('name', ['Super Admin', 'Ticket Super Admin', 'IT Staff', 'Staff', 'Technician']));
            })
            ->select('users.id', 'users.name', 'users.email')
            ->orderBy('users.name')
            ->get();

        if ($staffOptions->isEmpty()) {
            $staffOptions = User::where('users.is_active', true)
                ->whereHas('employee', fn ($q) => $q->where('status', 'active'))
                ->select('id', 'name', 'email')
                ->orderBy('name')
                ->get();
        }

        $user = $request->user();
        $managerUserIds = $this->actionService->departmentManagerUserIds($ticket->department_id);
        $isManager = in_array($user->id, $managerUserIds);
        $isAssignee = $currentAssignment && $currentAssignment->assigned_to === $user->id;
        $hiringActionsLocked = in_array($ticket->status, [TicketStatus::TicketApproved, TicketStatus::Closed], true);

        // Also allow super admin or users with specific permission to be seen as managers for workflow
        $hasManagerPower = $isManager || $user->hasRole('Ticket Super Admin');

        // Filter statuses based on allowed transitions from the current state
        $allowedTransitions = $this->statusService->getAllowedTransitions($ticket->status);

        // Staff can only set these statuses; managers get all
        $staffOnlyStatuses = [
            TicketStatus::InProgress->value,
            TicketStatus::Hold->value,
            TicketStatus::Escalated->value,
            TicketStatus::Done->value,
        ];

        // Base available statuses are the ones allowed by the transition matrix
        // (Managers previously saw everything, but per request, they should only see allowed transitions too)
        $availableStatuses = ($hasManagerPower || $user->can('ticket.view.all'))
            ? $allowedTransitions
            : array_intersect($allowedTransitions, $staffOnlyStatuses);

        // Assets available for this ticket's department + sub-category (for staff asset update)
        $assetOptions = TicketAsset::where('department_id', $ticket->department_id)
            ->where('ticket_sub_category_id', $ticket->ticket_sub_category_id)
            ->orderBy('name')
            ->get(['id', 'name', 'bar_code', 'article_code']);

        return Inertia::render('tickets/show', [
            'ticket' => $ticket,
            'currentAssignment' => $currentAssignment,
            'staffOptions' => $staffOptions,
            'statuses' => $this->getAvailableStatusesForUser($user, $ticket),
            'priorityOptions' => array_column(TicketPriority::cases(), 'value'),
            'assetOptions' => $assetOptions,
            'abilities' => array_merge($ticket->getAbilities($user), [
                'canAssign' => $this->canUserAssignTicket($user, $ticket),
                'canManageTelegram' => $user->can('view telecom management')
                    || $user->hasRole('Super Admin')
                    || $isManager
                    || $isAssignee,
                'canRecordHiringAction' => !$hiringActionsLocked && (
                    $isAssignee
                    || $isManager
                    || $user->hasRole('Super Admin')
                    || $user->hasRole('Ticket Super Admin')
                    || $user->can('ticket.status.update')
                    || $user->can('ticket.assign')
                    || $user->can('ticket.done')
                ),
            ]),
        ]);
    }

    public function storeHiringAction(Request $request, Ticket $ticket)
    {
        $this->authorize('view', $ticket);

        $ticket->loadMissing('subCategory');
        if (!TicketSubCategory::isHiringRequestName($ticket->subCategory?->name)) {
            abort(404);
        }

        $user = $request->user();
        $isAssignee = $ticket->assignments()->where('is_current', true)->where('assigned_to', $user->id)->exists();
        $isManager = $user->isManagerOfDepartment($ticket->department_id);
        $canRecord = $isAssignee
            || $isManager
            || $user->hasRole('Super Admin')
            || $user->hasRole('Ticket Super Admin')
            || $user->can('ticket.status.update')
            || $user->can('ticket.assign')
            || $user->can('ticket.done');

        if (!$canRecord) {
            abort(403);
        }

        if (in_array($ticket->status, [TicketStatus::TicketApproved, TicketStatus::Closed], true)) {
            abort(403, 'Actions cannot be added after the ticket is approved or closed.');
        }

        $validated = $request->validate([
            'action_taken' => ['required', 'string', Rule::in(TicketHiringAction::ACTIONS)],
            'other_detail' => ['required_if:action_taken,Other', 'nullable', 'string', 'max:200'],
            'remark' => ['nullable', 'string'],
            'expected_date' => ['nullable', 'date'],
        ]);

        $ticket->hiringActions()->create([
            'user_id' => $user->id,
            'action_taken' => $validated['action_taken'],
            'other_detail' => $validated['action_taken'] === 'Other' ? ($validated['other_detail'] ?? null) : null,
            'remark' => $validated['remark'] ?? null,
            'expected_date' => $validated['expected_date'] ?? null,
        ]);

        return redirect()->route('tickets.show', $ticket);
    }

    public function getAvailableStatusesForUser(User $user, Ticket $ticket): array
    {
        return $this->statusService->getAvailableStatusesForUser($user, $ticket);
    }

    public function canUserAssignTicket(User $user, Ticket $ticket): bool
    {
        $managerUserIds = $this->actionService->departmentManagerUserIds($ticket->department_id);
        $isManager = in_array((int) $user->id, $managerUserIds)
            || $user->hasRole('Ticket Super Admin')
            || $user->hasRole('Super Admin')
            || $user->can('ticket.assign');

        $isClosedOrRejected = in_array($ticket->status->value, ['closed', 'rejected']);

        return $isManager && !$isClosedOrRejected;
    }

    public function downloadProductsPdf(Ticket $ticket)
    {
        $ticket->load(['productRequests.product.childCategory', 'productRequests.sparePart.category', 'department', 'subCategory', 'mainCategory', 'requestorBranch', 'beneficiaryBranch', 'beneficiaryDepartment', 'fiscalYear:id,name', 'fiscalMonth:id,name,fiscal_year_id']);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.requested-products', compact('ticket'));

        $filename = 'requested-products-ticket-' . $ticket->id . '.pdf';

        return $pdf->download($filename);
    }

    public function destroy(Ticket $ticket)
    {
        $this->authorize('delete', $ticket);
        $ticket->delete();

        return redirect()->route('tickets.index')->with('message', 'Ticket deleted successfully.');
    }

    public function updateStatus(TicketStatusRequest $request, Ticket $ticket)
    {
        $this->authorize('updateStatus', $ticket);

        $to = TicketStatus::from($request->input('status'));
        $user = $request->user();

        $allowedStatuses = $this->getAvailableStatusesForUser($user, $ticket);
        if (!in_array($to->value, $allowedStatuses)) {
            return back()->withErrors(['status' => 'You are not authorized to update to this status.']);
        }

        $reason = $request->input('reason');
        $this->actionService->setStatus($ticket, $to, $user, $reason, [], $to === TicketStatus::Done ? 'done' : 'status_changed');

        return back()->with('message', "Status updated to " . str_replace('_', ' ', $to->value));
    }

    public function assign(TicketAssignRequest $request, Ticket $ticket)
    {
        $this->authorize('assign', $ticket);
        $assignee = User::with('employee')->findOrFail($request->validated('assigned_to'));
        if (!$this->isActiveEmployeeUser($assignee)) {
            return back()->withErrors(['assigned_to' => 'Only active employees can be assigned.']);
        }
        $this->actionService->assign($ticket, $assignee, $request->user());

        return back()->with('message', 'Ticket assigned successfully');
    }

    public function approveCompletion(Request $request, Ticket $ticket)
    {
        $this->authorize('approveCompletion', $ticket);

        if (!in_array($ticket->status, [TicketStatus::Done, TicketStatus::PendingApproval, TicketStatus::TicketApproved], true)) {
            return back()->withErrors(['status' => 'Ticket is not in a status that can be approved.']);
        }

        $user = $request->user();
        $canClose = $user->isManagerOfDepartment($ticket->department_id)
            || $user->hasRole('Ticket Super Admin')
            || $user->hasRole('Super Admin')
            || $user->can('ticket.close');

        if ($ticket->status === TicketStatus::PendingApproval) {
            $nextStatus = TicketStatus::Approved;
            $action = 'approved';
            $msg = 'Ticket approved and moved to queue.';
        } elseif ($ticket->status === TicketStatus::Done) {
            if ($canClose) {
                $nextStatus = TicketStatus::Closed;
                $action = 'closed';
                $msg = 'Ticket officially closed.';
            } else {
                $nextStatus = TicketStatus::TicketApproved;
                $action = 'ticket_approved';
                $msg = 'Ticket completion approved by Branch.';
            }
        } else {
            $nextStatus = TicketStatus::Closed;
            $action = 'closed';
            $msg = 'Approved ticket officially closed.';
        }

        $this->actionService->setStatus(
            $ticket,
            $nextStatus,
            $user,
            null,
            [],
            $action
        );

        return back()->with('message', $msg);
    }

    public function rejectCompletion(Request $request, Ticket $ticket)
    {
        $this->authorize('rejectCompletion', $ticket);

        if (!in_array($ticket->status, [TicketStatus::Done, TicketStatus::PendingApproval, TicketStatus::TicketApproved], true)) {
            return back()->withErrors(['status' => 'Ticket is not in a status that can be rejected.']);
        }

        $reason = $request->validate(['reason' => 'required|string|max:500'])['reason'];

        $ticket->rejection_reason = $reason;
        $ticket->save();

        $nextStatus = $ticket->status === TicketStatus::PendingApproval
            ? TicketStatus::Rejected
            : TicketStatus::InProgress;

        $this->actionService->setStatus($ticket, $nextStatus, $request->user(), $reason, [], 'rejected');

        $msg = $nextStatus === TicketStatus::Rejected
            ? 'Ticket request rejected.'
            : 'Rejection submitted; ticket reopened.';

        return back()->with('message', $msg);
    }

    public function rate(TicketRateRequest $request, Ticket $ticket)
    {
        $this->authorize('rate', $ticket);

        if (!in_array($ticket->status, [TicketStatus::Done, TicketStatus::TicketApproved, TicketStatus::Closed], true)) {
            return back()->withErrors(['status' => 'Rating allowed only when ticket is completed or approved.']);
        }

        $data = $request->validated();

        $ticket->ratings()->create([
            'user_id' => $request->user()->id,
            'branch_id' => $ticket->requestor_branch_id,
            'stars' => $data['stars'],
            'comment' => $data['comment'] ?? null,
        ]);

        if ($ticket->status === TicketStatus::Done) {
            $this->actionService->setStatus(
                $ticket,
                TicketStatus::TicketApproved,
                $request->user(),
                'Approved and rated by requester.'
            );
        } else {
            $this->actionService->logActivity($ticket, $request->user(), 'rated', $ticket->status->value, $ticket->status->value, null, ['stars' => $data['stars']]);
        }

        try {
            app(\App\Services\TelegramTicketNotificationService::class)->notifyApprovedAndRated(
                $ticket,
                $request->user(),
                (int) $data['stars'],
                $data['comment'] ?? null
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Telegram rate notification error: " . $e->getMessage());
        }

        return back()->with('message', 'Thank you! Rating submitted successfully.');
    }

    public function updateAsset(Request $request, Ticket $ticket)
    {
        $this->authorize('updateAsset', $ticket);

        $validated = $request->validate([
            'ticket_asset_id' => [
                'nullable',
                'integer',
                function ($attribute, $value, $fail) use ($ticket) {
                    if ($value === null)
                        return;
                    $valid = TicketAsset::where('id', $value)
                        ->where('department_id', $ticket->department_id)
                        ->where('ticket_sub_category_id', $ticket->ticket_sub_category_id)
                        ->exists();
                    if (!$valid) {
                        $fail('The selected asset is not valid for this ticket.');
                    }
                },
            ],
        ]);

        $oldAssetId = $ticket->ticket_asset_id;
        $ticket->ticket_asset_id = $validated['ticket_asset_id'];
        $ticket->save();

        $this->actionService->logActivity(
            $ticket,
            $request->user(),
            'asset_updated',
            $ticket->status->value,
            $ticket->status->value,
            null,
            ['old_asset_id' => $oldAssetId, 'new_asset_id' => $validated['ticket_asset_id']]
        );

        return back()->with('message', 'Asset updated successfully.');
    }

    private function assertTaxonomyConsistency(int $departmentId, int $mainId, int $subId, ?int $assetId): void
    {
        $main = TicketMainCategory::where('id', $mainId)->where('department_id', $departmentId)->first();
        $sub = TicketSubCategory::where('id', $subId)->where('ticket_main_category_id', $mainId)->first();
        if (!$main || !$sub) {
            abort(422, 'Invalid category selection for department.');
        }

        if ($assetId) {
            $valid = TicketAsset::where('id', $assetId)
                ->where(function ($q) use ($departmentId, $subId) {
                    $q->where('department_id', $departmentId)
                        ->where(function ($inner) use ($subId) {
                            $inner->whereNull('ticket_sub_category_id')->orWhere('ticket_sub_category_id', $subId);
                        });
                })
                ->exists();
            if (!$valid) {
                abort(422, 'Invalid asset selection for department/sub-category.');
            }
        }
    }

    public function updateDeadline(Request $request, Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('updateDeadline', $ticket);

        $validated = $request->validate([
            'deadline' => ['nullable', 'date'],
        ]);

        $oldDeadline = $ticket->deadline instanceof \Carbon\Carbon ? $ticket->deadline->toDateString() : ($ticket->deadline ? \Carbon\Carbon::parse($ticket->deadline)->toDateString() : null);
        $ticket->deadline = $validated['deadline'];
        $ticket->save();

        $this->actionService->logActivity(
            $ticket,
            $request->user(),
            'deadline_updated',
            $ticket->status->value,
            $ticket->status->value,
            null,
            ['old_deadline' => $oldDeadline, 'new_deadline' => $ticket->deadline instanceof \Carbon\Carbon ? $ticket->deadline->toDateString() : ($ticket->deadline ? \Carbon\Carbon::parse($ticket->deadline)->toDateString() : null)]
        );

        return back()->with('message', 'Deadline updated successfully.');
    }

    public function updatePriority(Request $request, Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('updatePriority', $ticket);

        $validated = $request->validate([
            'priority' => ['required', Rule::enum(TicketPriority::class)],
        ]);

        $oldPriority = $ticket->priority->value;
        $ticket->priority = $validated['priority'];
        $ticket->save();

        $this->actionService->logActivity(
            $ticket,
            $request->user(),
            'priority_updated',
            $ticket->status->value,
            $ticket->status->value,
            null,
            ['old_priority' => $oldPriority, 'new_priority' => $ticket->priority->value]
        );

        return back()->with('message', 'Priority updated successfully.');
    }

    public function getStoreBalance(Request $request): \Illuminate\Http\JsonResponse
    {
        $branchId = $request->integer('branch_id');

        if (!$branchId) {
            return response()->json(['items' => [], 'branch_name' => null]);
        }

        $branch = Branch::find($branchId);
        if (!$branch) {
            return response()->json(['items' => [], 'branch_name' => null], 404);
        }

        try {
            // StoreBalance points directly to the synced DB view
            $items = StoreBalance::forBranch($branchId);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Could not load balance data: ' . $e->getMessage()], 500);
        }

        return response()->json([
            'branch_name' => $branch->name,
            'items' => $items,
        ]);
    }

    public function quickUpdate(Request $request, Ticket $ticket): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string'],
            'assigned_to' => ['nullable'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $actor = $request->user();
        $comment = trim($validated['comment'] ?? '');

        $canAssign = $this->canUserAssignTicket($actor, $ticket);

        $isAssigningStaff = !empty($validated['assigned_to']) && $validated['assigned_to'] !== 'unassigned';

        // 1. Update status if changed (unless assigning staff which handles moving status to NotStarted)
        if (!empty($validated['status']) && $validated['status'] !== $ticket->status->value) {
            $toStatus = TicketStatus::from($validated['status']);
            if (!($isAssigningStaff && $toStatus === TicketStatus::NotStarted)) {
                $allowedStatuses = $this->getAvailableStatusesForUser($actor, $ticket);
                if (!in_array($toStatus->value, $allowedStatuses)) {
                    return back()->withErrors(['status' => 'You are not authorized to update to this status.']);
                }
                $this->statusService->assertCanTransition($ticket, $toStatus, $comment ?: null);
                $this->actionService->setStatus($ticket, $toStatus, $actor, $comment ?: null);
            }
        }

        // 2. Update assignment if provided and changed
        if ($isAssigningStaff) {
            $assigneeId = (int) $validated['assigned_to'];
            $currentAssigneeId = (int) ($ticket->assignments()->where('is_current', true)->first()?->assigned_to ?? 0);

            if ($assigneeId > 0 && $assigneeId !== $currentAssigneeId) {
                if (!$canAssign) {
                    return back()->withErrors(['assigned_to' => 'Only Department Managers can assign or reassign staff members.']);
                }
                $this->authorize('assign', $ticket);
                $assignee = User::with('employee')->findOrFail($assigneeId);
                if (!$this->isActiveEmployeeUser($assignee)) {
                    return back()->withErrors(['assigned_to' => 'Only active employees can be assigned.']);
                }
                $this->actionService->assign($ticket, $assignee, $actor);
            }
        }

        // 3. Log comment if provided (when status was not changed)
        if (!empty($comment) && (empty($validated['status']) || $validated['status'] === $ticket->status->value)) {
            $this->actionService->logActivity($ticket, $actor, 'commented', $ticket->status->value, $ticket->status->value, $comment);
        }

        return back()->with('message', 'Case updated successfully.');
    }

    public function sendChatComment(Request $request, Ticket $ticket)
    {
        $request->validate([
            'message' => 'required|string|max:2000',
        ]);

        $actor = auth()->user();
        $message = trim($request->input('message'));

        $this->actionService->logActivity(
            $ticket,
            $actor,
            'chat_comment',
            $ticket->status->value,
            $ticket->status->value,
            $message
        );

        // Send Web In-App Notifications
        $branchIds = array_filter(array_unique([
            $ticket->requestor_branch_id,
            $ticket->beneficiary_branch_id,
            $ticket->requestor?->employee?->branch_id,
        ]));
        $branchUserIds = !empty($branchIds)
            ? User::whereHas('employee', fn($q) => $q->whereIn('branch_id', $branchIds))->pluck('id')->all()
            : [];
        $recipients = array_unique(array_merge(
            array_filter([$ticket->user_id]),
            $branchUserIds,
            $ticket->assignments()->where('is_current', true)->pluck('assigned_to')->all(),
            $this->actionService->departmentManagerUserIds($ticket->department_id)
        ));
        $recipients = array_values(array_filter($recipients, fn($id) => (int) $id !== (int) $actor->id));

        if (!empty($recipients)) {
            $this->actionService->notifyUsers(
                $ticket,
                $recipients,
                'ticket.chat',
                "New Discussion Message on Ticket #{$ticket->id}",
                "{$actor->name}: " . mb_strimwidth($message, 0, 150, '...')
            );
        }

        // Send Telegram Bot Notifications
        try {
            app(TelegramTicketNotificationService::class)->notifyTicketChatMessage($ticket, $actor, $message);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Telegram notifyTicketChatMessage error: " . $e->getMessage());
        }

        return back()->with('message', 'Discussion message sent successfully.');
    }

    public function approveAndRate(Request $request, Ticket $ticket)
    {
        $this->authorize('rate', $ticket);

        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:1000',
        ]);

        $actor = auth()->user();

        \App\Models\TicketRating::create([
            'ticket_id' => $ticket->id,
            'user_id' => $actor->id,
            'branch_id' => $ticket->requestor_branch_id,
            'stars' => (int) $request->input('rating'),
            'comment' => $request->input('comment'),
        ]);

        $this->actionService->setStatus(
            $ticket,
            \App\Enums\TicketStatus::TicketApproved,
            $actor,
            'Approved and rated by requester.'
        );

        return back()->with('message', 'Thank you! Ticket completion approved and rated successfully.');
    }

    private function isActiveEmployeeUser(User $user): bool
    {
        $user->loadMissing('employee');

        return (bool) $user->is_active
            && $user->employee
            && strtolower((string) $user->employee->status) === 'active';
    }
}
