<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\{
    DepartmentController,
    QuestionController,
    EvaluationTypeController,
    EvaluatorGroupController,
    EvaluatesGroupController,
    EvaluationController,
    EvaluationPeriodController,
    FiscalYearController,
    FiscalMonthController,
    QuestionGroupController,
    MyEvaluationController,
    ManagerController,
    OtherEvaluableController,
    PermissionController,
    RoleController,
    UserController,
    EmployeeDirectoryController,
    BranchController,
    PositionController,
    EmployeeController,
    RejectedEvaluationsController,
    EvaluatorCompletionController,
    SyncController,
    SmsBalanceController,
    PreOrderDashboardController,
    HolidayController,
    EvaluationCategoryController,
    ExternalLinkController,
    ExternalLinkSectionController,
    SparePartCategoryController,
    SparePartController,
    PreOrderTargetController,
    WeeklyBudgetController,
    MemoController,
    MemoTemplateController,
    MemoSettingController,
    TelecomDashboardController,
    TelecomPhoneNumberController,
    TelecomBroadbandController,
    TelecomProviderController,
    TelegramGroupController,
    FormController

};

Route::get('/', fn() => Inertia::render('welcome'))->name('home');

// Offline fallback page for PWA
Route::get('/offline', fn() => Inertia::render('offline'))->name('offline');

// Public Telegram MiniApp Route
Route::get('/pre-orders/miniapp', fn() => view('miniapp'))->name('pre-orders.miniapp');

// Direct Memo PDF stream route
Route::get('memos/{memo}/pdf', [\App\Http\Controllers\MemoController::class, 'pdf'])->name('memos.pdf');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', fn() => Inertia::render('dashboard'))->name('dashboard');

    // Offline Sync API Endpoints
    Route::post('sync/inventory-counts', [SyncController::class, 'syncInventoryCount'])->name('sync.inventory-counts');
    Route::post('sync/evaluations', [SyncController::class, 'syncEvaluation'])->name('sync.evaluations');
    Route::get('sync/pending-count', [SyncController::class, 'getPendingCount'])->name('sync.pending-count');

    // Permissions
    Route::resource('permissions', PermissionController::class)->except(['show', 'create', 'edit'])
        ->middleware([
            'can:view permissions',
            'can:create permissions',
            'can:update permissions',
            'can:delete permissions'
        ]);

    // Roles Matrix - Must be placed before resource route to avoid route parameter collision
    Route::get('roles/matrix', [RoleController::class, 'matrix'])->name('roles.matrix');
    Route::post('roles/matrix/toggle', [RoleController::class, 'toggleMatrixPermission'])->name('roles.matrix.toggle');

    // Roles
    Route::resource('roles', RoleController::class)->except(['show']);

    // Users Export - Must be before resource route to avoid conflict
    Route::get('users/export', [UserController::class, 'export'])->name('users.export');
    Route::patch('users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');

    // Users
    Route::resource('users', UserController::class)->except(['show']);

    // Departments
    Route::resource('departments', DepartmentController::class)->except(['show']);

    // Employees Export - Must be before resource route to avoid conflict
    Route::get('employees/export', [EmployeeController::class, 'export'])->name('employees.export');

    // Branches, Positions, Employees
    Route::resources([
        'branches' => BranchController::class,
        'positions' => PositionController::class,
        'departments' => DepartmentController::class,
        'employees' => EmployeeController::class,
        'holidays' => HolidayController::class,
    ]);

    // Employee Directory (read-only)
    Route::get('directory', [EmployeeDirectoryController::class, 'index'])
        ->name('employee-directory.index')
        ->middleware('permission:view employee directory');

    // Managers
    Route::resource('managers', ManagerController::class)->except(['show']);

    // Evaluation Types
    Route::resource('evaluation-types', EvaluationTypeController::class)->except(['show']);

    // Question Groups
    Route::resource('question-groups', QuestionGroupController::class)->except(['show']);

    // Questions
    Route::resource('questions', QuestionController::class)->except(['show']);

    // Evaluator Groups
    Route::resource('evaluator-groups', EvaluatorGroupController::class)->except(['show']);

    // Evaluates Groups
    Route::resource('evaluates-groups', EvaluatesGroupController::class)->except(['show']);

    // Other Evaluables
    Route::resource('other-evaluables', OtherEvaluableController::class)->except(['show']);

    // Evaluations
    Route::resource('evaluations', EvaluationController::class)->except(['show']);


    // Fiscal Years
    Route::resource('fiscal-years', FiscalYearController::class)->except(['show']);

    // Fiscal Months
    Route::resource('fiscal-months', FiscalMonthController::class)->except(['show']);

    // Evaluation Periods
    Route::resource('evaluation-periods', EvaluationPeriodController::class)
        ->except(['show'])
        ->middlewareFor(['index'], 'permission:view evaluation periods')
        ->middlewareFor(['create', 'store'], 'permission:create evaluation periods')
        ->middlewareFor(['edit', 'update'], 'permission:update evaluation periods')
        ->middlewareFor(['destroy'], 'permission:delete evaluation periods');

    // Evaluation Categories
    Route::resource('evaluation-categories', EvaluationCategoryController::class)->except(['show']);

    // New position-based Evaluation module (parallel to Performance Evaluation)
    Route::prefix('evaluation')->name('evaluation.')->group(function () {
        Route::middleware('permission:view evaluation structure|manage evaluation structure')->group(function () {
            Route::get('structure', [\App\Http\Controllers\Eval\EvalStructureController::class, 'index'])->name('structure.index');
            Route::get('structure/positions/{eval_position}', [\App\Http\Controllers\Eval\EvalStructureController::class, 'showPosition'])->name('structure.positions.show');
        });
        Route::middleware('permission:manage evaluation structure')->group(function () {
            Route::post('structure/units', [\App\Http\Controllers\Eval\EvalStructureController::class, 'storeUnit'])->name('structure.units.store');
            Route::put('structure/units/{eval_unit}', [\App\Http\Controllers\Eval\EvalStructureController::class, 'updateUnit'])->name('structure.units.update');
            Route::delete('structure/units/{eval_unit}', [\App\Http\Controllers\Eval\EvalStructureController::class, 'destroyUnit'])->name('structure.units.destroy');
            Route::post('structure/positions', [\App\Http\Controllers\Eval\EvalStructureController::class, 'storePosition'])->name('structure.positions.store');
            Route::put('structure/positions/{eval_position}', [\App\Http\Controllers\Eval\EvalStructureController::class, 'updatePosition'])->name('structure.positions.update');
            Route::delete('structure/positions/{eval_position}', [\App\Http\Controllers\Eval\EvalStructureController::class, 'destroyPosition'])->name('structure.positions.destroy');
            Route::post('structure/positions/{eval_position}/insert-above', [\App\Http\Controllers\Eval\EvalStructureController::class, 'insertBetween'])->name('structure.positions.insert-above');
            Route::put('structure/positions/{eval_position}/question-groups', [\App\Http\Controllers\Eval\EvalStructureController::class, 'syncQuestionGroups'])->name('structure.positions.question-groups');
        });

        Route::middleware('permission:view evaluation questions|manage evaluation questions')->group(function () {
            Route::get('questions', [\App\Http\Controllers\Eval\EvalQuestionController::class, 'index'])->name('questions.index');
        });
        Route::middleware('permission:manage evaluation questions')->group(function () {
            Route::get('questions/create', [\App\Http\Controllers\Eval\EvalQuestionController::class, 'create'])->name('questions.create');
            Route::post('questions', [\App\Http\Controllers\Eval\EvalQuestionController::class, 'store'])->name('questions.store');
            Route::get('questions/{eval_question}/edit', [\App\Http\Controllers\Eval\EvalQuestionController::class, 'edit'])->name('questions.edit');
            Route::put('questions/{eval_question}', [\App\Http\Controllers\Eval\EvalQuestionController::class, 'update'])->name('questions.update');
            Route::delete('questions/{eval_question}', [\App\Http\Controllers\Eval\EvalQuestionController::class, 'destroy'])->name('questions.destroy');
        });

        Route::middleware('permission:view evaluation question groups|manage evaluation question groups')->group(function () {
            Route::get('question-groups', [\App\Http\Controllers\Eval\EvalQuestionGroupController::class, 'index'])->name('question-groups.index');
        });
        Route::middleware('permission:manage evaluation question groups')->group(function () {
            Route::get('question-groups/create', [\App\Http\Controllers\Eval\EvalQuestionGroupController::class, 'create'])->name('question-groups.create');
            Route::post('question-groups', [\App\Http\Controllers\Eval\EvalQuestionGroupController::class, 'store'])->name('question-groups.store');
            Route::get('question-groups/{eval_question_group}/edit', [\App\Http\Controllers\Eval\EvalQuestionGroupController::class, 'edit'])->name('question-groups.edit');
            Route::put('question-groups/{eval_question_group}', [\App\Http\Controllers\Eval\EvalQuestionGroupController::class, 'update'])->name('question-groups.update');
            Route::delete('question-groups/{eval_question_group}', [\App\Http\Controllers\Eval\EvalQuestionGroupController::class, 'destroy'])->name('question-groups.destroy');
        });

        Route::middleware('permission:view evaluation assignments|manage evaluation assignments')->group(function () {
            Route::get('assignments', [\App\Http\Controllers\Eval\EvalAssignmentController::class, 'index'])->name('assignments.index');
        });
        Route::middleware('permission:manage evaluation assignments')->group(function () {
            Route::get('assignments/create', [\App\Http\Controllers\Eval\EvalAssignmentController::class, 'create'])->name('assignments.create');
            Route::post('assignments', [\App\Http\Controllers\Eval\EvalAssignmentController::class, 'store'])->name('assignments.store');
            Route::post('assignments/{eval_position_assignment}/end', [\App\Http\Controllers\Eval\EvalAssignmentController::class, 'end'])->name('assignments.end');
        });

        Route::middleware('permission:fill evaluations')->group(function () {
            Route::get('fill', [\App\Http\Controllers\Eval\EvalFillController::class, 'index'])->name('fill.index');
            Route::get('fill/history', [\App\Http\Controllers\Eval\EvalFillController::class, 'history'])->name('fill.history');
            Route::get('fill/history/{eval_response}', [\App\Http\Controllers\Eval\EvalFillController::class, 'showHistory'])->name('fill.history.show');
            Route::get('fill/history/{eval_response}/edit', [\App\Http\Controllers\Eval\EvalFillController::class, 'editHistory'])->name('fill.history.edit');
            Route::put('fill/history/{eval_response}', [\App\Http\Controllers\Eval\EvalFillController::class, 'updateHistory'])->name('fill.history.update');
            Route::delete('fill/history/{eval_response}', [\App\Http\Controllers\Eval\EvalFillController::class, 'destroyHistory'])->name('fill.history.destroy');
            Route::get('fill/{eval_period}/{eval_question_group}/unit/{eval_unit}', [\App\Http\Controllers\Eval\EvalFillController::class, 'showUnit'])
                ->name('fill.unit.show');
            Route::post('fill/{eval_period}/{eval_question_group}/unit/{eval_unit}', [\App\Http\Controllers\Eval\EvalFillController::class, 'storeUnit'])
                ->name('fill.unit.store');
            Route::get('fill/{eval_period}/{eval_question_group}/{evaluatee_assignment}', [\App\Http\Controllers\Eval\EvalFillController::class, 'show'])
                ->whereNumber('evaluatee_assignment')
                ->name('fill.show');
            Route::post('fill/{eval_period}/{eval_question_group}/{evaluatee_assignment}', [\App\Http\Controllers\Eval\EvalFillController::class, 'store'])
                ->whereNumber('evaluatee_assignment')
                ->name('fill.store');
        });

        Route::middleware('permission:view evaluation results')->group(function () {
            Route::get('results', [\App\Http\Controllers\Eval\EvalResultController::class, 'index'])->name('results.index');
            Route::get('results/{eval_response}', [\App\Http\Controllers\Eval\EvalResultController::class, 'show'])->name('results.show');
            Route::post('results/{eval_response}/accept', [\App\Http\Controllers\Eval\EvalResultController::class, 'accept'])->name('results.accept');
            Route::post('results/{eval_response}/reject', [\App\Http\Controllers\Eval\EvalResultController::class, 'reject'])->name('results.reject');
        });

        Route::middleware('permission:view rejected evaluation reviews')->group(function () {
            Route::get('rejected', [\App\Http\Controllers\Eval\EvalRejectedController::class, 'index'])->name('rejected.index');
            Route::get('rejected/{eval_response}', [\App\Http\Controllers\Eval\EvalRejectedController::class, 'show'])->name('rejected.show');
            Route::post('rejected/{eval_response}/approve', [\App\Http\Controllers\Eval\EvalRejectedController::class, 'approve'])->name('rejected.approve');
            Route::delete('rejected/{eval_response}', [\App\Http\Controllers\Eval\EvalRejectedController::class, 'cancel'])->name('rejected.cancel');
        });

        Route::middleware('permission:view evaluation records')->group(function () {
            Route::get('records', [\App\Http\Controllers\Eval\EvalRecordController::class, 'index'])->name('records.index');
            Route::get('records/{eval_response}', [\App\Http\Controllers\Eval\EvalRecordController::class, 'show'])->name('records.show');
        });
        Route::middleware('permission:update evaluation records')->group(function () {
            Route::get('records/{eval_response}/edit', [\App\Http\Controllers\Eval\EvalRecordController::class, 'edit'])->name('records.edit');
            Route::put('records/{eval_response}', [\App\Http\Controllers\Eval\EvalRecordController::class, 'update'])->name('records.update');
        });
        Route::middleware('permission:delete evaluation records')->group(function () {
            Route::delete('records/{eval_response}', [\App\Http\Controllers\Eval\EvalRecordController::class, 'destroy'])->name('records.destroy');
        });
        Route::middleware('permission:view deleted evaluations')->group(function () {
            Route::get('deleted', [\App\Http\Controllers\Eval\EvalDeletedRecordController::class, 'index'])->name('records.deleted');
        });
        Route::middleware('permission:restore deleted evaluations')->group(function () {
            Route::post('deleted/{eval_deleted_response}/restore', [\App\Http\Controllers\Eval\EvalDeletedRecordController::class, 'restore'])->name('records.deleted.restore');
        });

        Route::middleware('permission:view evaluation completion')->group(function () {
            Route::get('completion', [\App\Http\Controllers\Eval\EvalCompletionController::class, 'index'])->name('completion.index');
        });

        Route::middleware('permission:view evaluation reports')->group(function () {
            Route::get('reports', [\App\Http\Controllers\Eval\EvalReportController::class, 'index'])->name('reports.index');
            Route::get('employee-evaluations', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'index'])->name('employee-evaluations.index');
            Route::get('employee-evaluations/head-office', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'headOffice'])->name('employee-evaluations.head-office');
            Route::get('employee-evaluations/head-office/details', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'headOfficeDetails'])->name('employee-evaluations.head-office.details');
            Route::get('employee-evaluations/head-office/export', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'headOfficeExport'])->name('employee-evaluations.head-office.export');
            Route::get('employee-evaluations/branch-managers', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'branchManagers'])->name('employee-evaluations.branch-managers');
            Route::get('employee-evaluations/branch-managers/details', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'branchManagerDetails'])->name('employee-evaluations.branch-managers.details');
            Route::get('employee-evaluations/branch-managers/export', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'branchManagersExport'])->name('employee-evaluations.branch-managers.export');
            Route::get('employee-evaluations/champions', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'champions'])->name('employee-evaluations.champions');
            Route::get('employee-evaluations/champions/details', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'championsDetails'])->name('employee-evaluations.champions.details');
            Route::get('employee-evaluations/champions/export', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'championsExport'])->name('employee-evaluations.champions.export');
            Route::get('employee-evaluations/consolidated', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'consolidated'])->name('employee-evaluations.consolidated');
            Route::get('employee-evaluations/consolidated/details', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'consolidatedDetails'])->name('employee-evaluations.consolidated.details');
            Route::get('employee-evaluations/consolidated/export', [\App\Http\Controllers\Eval\EvalEmployeeEvaluationController::class, 'consolidatedExport'])->name('employee-evaluations.consolidated.export');
        });
    });

    // Child Categories
    Route::middleware('permission:view child categories')->group(function () {
        Route::resource('child-categories', \App\Http\Controllers\ChildCategoryController::class)->except(['show']);
    });

    // Products
    Route::middleware('permission:view products')->group(function () {
        Route::patch('products/{product}/toggle-purchasable', [\App\Http\Controllers\ProductController::class, 'togglePurchasable'])->name('products.toggle-purchasable');
        Route::resource('products', \App\Http\Controllers\ProductController::class)->except(['show']);
    });

    // Inventory Periods
    Route::middleware('permission:view inventory periods')->group(function () {
        Route::resource('inventory-periods', \App\Http\Controllers\InventoryPeriodController::class)->except(['show']);
    });

    // Forms Builder - Fill Forms
    Route::middleware('auth')->group(function () {
        Route::get('available-forms', [FormController::class, 'available'])->name('forms.available');
        Route::get('fill-forms/{form}', [\App\Http\Controllers\FillFormController::class, 'show'])->name('forms.fill');
        Route::post('fill-forms/{form}', [\App\Http\Controllers\FillFormController::class, 'store'])->name('forms.fill.store');
        Route::get('submissions/{submission}', [\App\Http\Controllers\FormSubmissionAdminController::class, 'show'])->name('forms.submissions.show');
        Route::get('forms/submissions/{submission}', [\App\Http\Controllers\FormSubmissionAdminController::class, 'show']);
    });

    // Forms Builder - My Submissions (Dedicated permission: view my form submissions)
    Route::middleware(['auth', 'permission:view my form submissions'])->group(function () {
        Route::get('my-submissions', [\App\Http\Controllers\FormSubmissionAdminController::class, 'my_submissions'])->name('forms.submissions.my');
        Route::get('my-submissions/{submission}', [\App\Http\Controllers\FormSubmissionAdminController::class, 'show'])->name('forms.submissions.my_show');
    });

    // Registered before the forms resource so "evaluation-results" / "qa-similarity" are not captured as a form id.
    // Form-category checklist permissions scope Evaluation Results (assigned via roles in the UI).
    Route::middleware(['auth', 'permission:' . \App\Services\Forms\InspectorChecklistChampionAccess::evaluationResultsPermissionPipe()])->group(function () {
        Route::get('forms/evaluation-results', [\App\Http\Controllers\FormSubmissionAdminController::class, 'evaluation_results'])
            ->name('forms.evaluation-results');
        Route::get('forms/evaluation-results/eligible-modules', [\App\Http\Controllers\FormSubmissionAdminController::class, 'evaluation_result_eligible_modules'])
            ->name('forms.evaluation-results.eligible-modules');
        Route::put('forms/evaluation-results/override', [\App\Http\Controllers\FormSubmissionAdminController::class, 'update_evaluation_result_override'])
            ->name('forms.evaluation-results.override');
        Route::redirect('forms/post-assessment-results', '/forms/evaluation-results');
    });

    Route::middleware(['auth', 'permission:submit form as qa manager'])->group(function () {
        Route::get('forms/qa-similarity', [\App\Http\Controllers\QaSubmissionSimilarityController::class, 'index'])
            ->name('forms.qa-similarity');
        Route::get('forms/qa-similarity/{qaSubmission}/{inspectorSubmission}', [\App\Http\Controllers\QaSubmissionSimilarityController::class, 'show'])
            ->whereNumber(['qaSubmission', 'inspectorSubmission'])
            ->name('forms.qa-similarity.show');
    });

    // Forms Builder - Management (Controller-level ACL handled)
    Route::middleware(['auth', 'permission:view forms'])->group(function () {
        Route::resource('forms', FormController::class)->except(['destroy']);
        Route::get('/forms/{form}/versions', [FormController::class, 'versions'])->name('forms.versions');
        Route::get('/forms/{form}/permissions', [\App\Http\Controllers\FormPermissionController::class, 'index'])->name('forms.permissions');
        Route::post('/forms/{form}/permissions', [\App\Http\Controllers\FormPermissionController::class, 'update'])->name('forms.permissions.update');
    });

    // KPI Library Management
    Route::middleware('auth')->group(function () {
        Route::get('kpi-libraries', [\App\Http\Controllers\KpiLibraryController::class, 'index'])
            ->name('kpi-libraries.index')
            ->middleware('permission:view kpi libraries');
        Route::post('kpi-libraries', [\App\Http\Controllers\KpiLibraryController::class, 'store'])
            ->name('kpi-libraries.store')
            ->middleware('permission:create kpi libraries');
        Route::post('kpi-libraries/quick-role', [\App\Http\Controllers\KpiLibraryController::class, 'quickRole'])
            ->name('kpi-libraries.quick-role')
            ->middleware('permission:create kpi libraries');
        Route::post('kpi-libraries/quick-kpi', [\App\Http\Controllers\KpiLibraryController::class, 'quickKpi'])
            ->name('kpi-libraries.quick-kpi')
            ->middleware('permission:create kpi libraries');
        Route::match(['put', 'patch'], 'kpi-libraries/{kpi_library}', [\App\Http\Controllers\KpiLibraryController::class, 'update'])
            ->name('kpi-libraries.update')
            ->middleware('permission:update kpi libraries');
        Route::delete('kpi-libraries/{kpi_library}', [\App\Http\Controllers\KpiLibraryController::class, 'destroy'])
            ->name('kpi-libraries.destroy')
            ->middleware('permission:delete kpi libraries');

        // Aliases so /kpi-library or /forms/kpi-libraries never 404
        Route::redirect('kpi-library', '/kpi-libraries');
        Route::redirect('forms/kpi-libraries', '/kpi-libraries');
        Route::redirect('forms/kpi-library', '/kpi-libraries');
    });

    Route::middleware('permission:create forms')->group(function () {
        Route::post('forms/import', [FormController::class, 'import'])->name('forms.import');
        Route::post('forms/{form}/import', [FormController::class, 'importVersion'])->name('forms.import.version');
    });

    Route::middleware(['auth', 'permission:export form submissions'])->group(function () {
        Route::get('/forms/{form}/export', [FormController::class, 'export'])->name('forms.export');
    });

    Route::middleware('permission:delete forms')->group(function () {
        Route::delete('/forms/{form}', [FormController::class, 'destroy'])->name('forms.destroy');
    });

    // Global Submissions Viewer (Controller-level ACL handled)
    // Operation Champions use "view inspector checklist submissions" (scoped to their checklist forms).
    Route::middleware(['auth', 'permission:view form submissions|view inspector checklist submissions'])->group(function () {
        Route::get('submissions', [\App\Http\Controllers\FormSubmissionAdminController::class, 'all_index'])->name('forms.submissions.index');
        Route::get('submissions/form/{form}', [\App\Http\Controllers\FormSubmissionAdminController::class, 'form_submissions'])->name('forms.submissions.by_form');
        Route::get('submissions/form/{form}/tracking', [\App\Http\Controllers\FormSubmissionAdminController::class, 'form_tracking'])->name('forms.submissions.tracking');
        Route::get('/submissions/{id}/edit', [\App\Http\Controllers\FormSubmissionAdminController::class, 'edit'])->name('submissions.edit');
        Route::put('/submissions/{id}', [\App\Http\Controllers\FormSubmissionAdminController::class, 'update'])->name('submissions.update');
        Route::patch('/submissions/{id}/status', [\App\Http\Controllers\FormSubmissionAdminController::class, 'update_status'])->name('submissions.update_status');
    });

    Route::middleware('auth')->group(function () {
        Route::get('submissions/form/{form}/export', [\App\Http\Controllers\FormSubmissionAdminController::class, 'export_csv'])->name('forms.submissions.export');
        Route::get('submissions/form/{form}/export-detail', [\App\Http\Controllers\FormSubmissionAdminController::class, 'export_detail'])->name('forms.submissions.export_detail');
    });

    Route::middleware('permission:delete form submissions')->group(function () {
        Route::delete('/submissions/{id}', [\App\Http\Controllers\FormSubmissionAdminController::class, 'destroy'])->name('submissions.destroy');
    });

    // Expense Budget Periods
    Route::resource('expense-budget-periods', \App\Http\Controllers\ExpenseBudgetPeriodController::class)->except(['show']);

    // Weekly Budget Periods
    Route::get('weekly-budget-periods', [\App\Http\Controllers\WeeklyBudgetPeriodController::class, 'index'])->name('weekly-budget-periods.index');
    Route::post('weekly-budget-periods', [\App\Http\Controllers\WeeklyBudgetPeriodController::class, 'store'])->name('weekly-budget-periods.store');


    // Inventory Counts
    Route::middleware('permission:view inventory counts')->group(function () {
        Route::post('inventory-counts/auto-save', [\App\Http\Controllers\InventoryCountController::class, 'autoSave'])->name('inventory-counts.auto-save');
        Route::get('inventory-counts/previous', [\App\Http\Controllers\InventoryCountController::class, 'getPreviousCounts'])->name('inventory-counts.previous');
        Route::post('inventory-counts/bulk', [\App\Http\Controllers\InventoryCountController::class, 'bulkStore'])->name('inventory-counts.bulk');
        Route::put('inventory-counts/{inventoryCount}/approve', [\App\Http\Controllers\InventoryCountController::class, 'approve'])->name('inventory-counts.approve');
        Route::put('inventory-counts/{inventoryCount}/unapprove', [\App\Http\Controllers\InventoryCountController::class, 'unapprove'])->name('inventory-counts.unapprove');
        Route::post('inventory-counts/bulk-approve', [\App\Http\Controllers\InventoryCountController::class, 'bulkApprove'])->name('inventory-counts.bulk-approve');
        Route::post('inventory-counts/bulk-unapprove', [\App\Http\Controllers\InventoryCountController::class, 'bulkUnapprove'])->name('inventory-counts.bulk-unapprove');
        Route::resource('inventory-counts', \App\Http\Controllers\InventoryCountController::class)->except(['show']);
    });

    // Inventory Completion Tracking
    Route::middleware('permission:view inventory completion tracking')->group(function () {
        Route::get('inventory-completion-tracking', [\App\Http\Controllers\InventoryCompletionTrackingController::class, 'index'])->name('inventory-completion-tracking.index');
        Route::get('inventory-completion-tracking/{branch}/{period}/missing-categories', [\App\Http\Controllers\InventoryCompletionTrackingController::class, 'getMissingChildCategories'])->name('inventory-completion-tracking.missing-categories');
    });

    // Purchase Inspection Module
    Route::middleware('permission:view purchase inspections')->group(function () {
        Route::get('purchase-inspections/api-items', [\App\Http\Controllers\PurchaseInspectionController::class, 'apiItems'])->name('purchase-inspections.api-items');
        Route::get('purchase-inspections/{purchase_inspection}/export', [\App\Http\Controllers\PurchaseInspectionController::class, 'export'])->name('purchase-inspections.export');
        Route::post('purchase-inspections/{purchase_inspection}/submit', [\App\Http\Controllers\PurchaseInspectionController::class, 'submit'])->name('purchase-inspections.submit');
        Route::post('purchase-inspections/{purchase_inspection}/approve', [\App\Http\Controllers\PurchaseInspectionController::class, 'approve'])->name('purchase-inspections.approve');
        Route::post('purchase-inspections/{purchase_inspection}/reject', [\App\Http\Controllers\PurchaseInspectionController::class, 'reject'])->name('purchase-inspections.reject');
        Route::resource('purchase-inspections', \App\Http\Controllers\PurchaseInspectionController::class);
    });




    // My Evaluation
    Route::get('my-evaluation', [MyEvaluationController::class, 'index'])->name('my-evaluation.index');
    // Place static and specific routes BEFORE dynamic {evaluation}
    Route::get('my-evaluation/history', [MyEvaluationController::class, 'history'])->name('my-evaluation.history');
    Route::get('my-evaluation/response/{evaluationResponse}/view', [MyEvaluationController::class, 'showResponse'])->name('my-evaluation.response.view');
    Route::get('my-evaluation/response/{evaluationResponse}/edit', [MyEvaluationController::class, 'editResponse'])->name('my-evaluation.response.edit');
    Route::put('my-evaluation/response/{evaluationResponse}', [MyEvaluationController::class, 'updateResponse'])->name('my-evaluation.response.update');
    Route::delete('my-evaluation/response/{evaluationResponse}', [MyEvaluationController::class, 'destroyResponse'])->name('my-evaluation.response.destroy');
    // Constrain evaluation to numeric IDs
    Route::get('my-evaluation/{evaluation}', [MyEvaluationController::class, 'show'])->whereNumber('evaluation')->name('my-evaluation.show');
    Route::post('my-evaluation/{evaluation}', [MyEvaluationController::class, 'store'])->whereNumber('evaluation')->name('my-evaluation.store');

    // My Evaluation Results (for employees to view their received evaluations)
    Route::get('my-results', [\App\Http\Controllers\MyEvaluationResultsController::class, 'index'])->name('my-results.index');
    Route::get('my-results/{evaluationResponse}', [\App\Http\Controllers\MyEvaluationResultsController::class, 'show'])->name('my-results.show');
    Route::post('my-results/{evaluationResponse}/accept', [\App\Http\Controllers\MyEvaluationResultsController::class, 'accept'])->name('my-results.accept');
    Route::post('my-results/{evaluationResponse}/reject', [\App\Http\Controllers\MyEvaluationResultsController::class, 'reject'])->name('my-results.reject');

    // Rejected Evaluations (for authorized users to manage rejected evaluations)
    Route::get('rejected-evaluations', [RejectedEvaluationsController::class, 'index'])->name('rejected-evaluations.index');
    Route::post('rejected-evaluations/{evaluationResponse}/approve', [RejectedEvaluationsController::class, 'approve'])->name('rejected-evaluations.approve');
    Route::delete('rejected-evaluations/{evaluationResponse}', [RejectedEvaluationsController::class, 'cancel'])->name('rejected-evaluations.cancel');

    // Evaluator Completion Tracking
    Route::get('evaluator-completion', [EvaluatorCompletionController::class, 'index'])->name('evaluator-completion.index');

    // Internal Memorandum
    Route::post('memos/{memo}/sign-cc', [MemoController::class, 'signCc'])->name('memos.sign-cc');
    Route::post('memos/{memo}/send-telegram', [MemoController::class, 'sendTelegram'])->name('memos.send-telegram');
    Route::resource('memos', MemoController::class);
    Route::resource('memo-templates', MemoTemplateController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('memo-settings', [MemoSettingController::class, 'index'])->name('memo-settings.index');
    Route::post('memo-settings', [MemoSettingController::class, 'update'])->name('memo-settings.update');
    Route::post('user/signature', [MemoController::class, 'updateUserSignature'])->name('user.signature.update');



    // Evaluation summary report (permission-gated)
    Route::middleware('permission:view evaluation summary')->group(function () {
        Route::get('reports/evaluation-summary', [\App\Http\Controllers\EvaluationReportController::class, 'summary'])->name('reports.evaluation-summary');
        Route::get('reports/evaluation-summary/details', [\App\Http\Controllers\EvaluationReportController::class, 'details'])->name('reports.evaluation-summary.details');
        Route::get('reports/evaluation-summary/export', [\App\Http\Controllers\EvaluationReportController::class, 'export'])->name('reports.evaluation-summary.export');
    });

    // Evaluation Records Management
    Route::middleware('permission:view evaluation records')->group(function () {
        Route::resource('evaluation-records', \App\Http\Controllers\EvaluationResponseController::class)
            ->only(['index', 'edit', 'update', 'destroy'])
            ->names([
                'index' => 'evaluation-records.index',
                'edit' => 'evaluation-records.edit',
                'update' => 'evaluation-records.update',
                'destroy' => 'evaluation-records.destroy',
            ]);
    });

    // Finance View for Weekly Budgets
    Route::middleware('permission:view finance budgets')->group(function () {
        Route::get('budget/weekly-budget/finance/export', [WeeklyBudgetController::class, 'exportFinance'])->name('weekly-budget.finance.export');
        Route::get('budget/weekly-budget/finance', [WeeklyBudgetController::class, 'financeView'])->name('weekly-budget.finance');
        Route::post('budget/weekly-budget/finance/send-to-ceo', [WeeklyBudgetController::class, 'sendToCeo'])->name('weekly-budget.finance.send-to-ceo');
    });

    Route::middleware('permission:manage finance budgets')->group(function () {
        Route::patch('budget/weekly-budget/{weeklyBudget}/finance-status', [WeeklyBudgetController::class, 'updateFinance'])->name('weekly-budget.update-finance');
        Route::patch('budget/weekly-budget/finance/bulk', [WeeklyBudgetController::class, 'bulkUpdateFinance'])->name('weekly-budget.bulk-update-finance');
        Route::post('budget/weekly-budget/finance/override-paid', [WeeklyBudgetController::class, 'overridePaid'])->name('weekly-budget.override-paid');
    });

    // Department View for Weekly Budgets
    Route::middleware('permission:view department budgets')->group(function () {
        Route::get('budget/weekly-budget/department/export', [WeeklyBudgetController::class, 'exportDepartment'])->name('weekly-budget.department.export');
        Route::get('budget/weekly-budget/department', [WeeklyBudgetController::class, 'departmentView'])->name('weekly-budget.department');
        Route::patch('budget/weekly-budget/{weeklyBudget}/department-status', [WeeklyBudgetController::class, 'updateDepartment'])->name('weekly-budget.update-department');
        Route::delete('budget/weekly-budget/{weeklyBudget}/department-delete', [WeeklyBudgetController::class, 'departmentDelete'])->name('weekly-budget.department-delete');
    });

    Route::middleware('permission:manage department budgets')->group(function () {
        Route::patch('budget/weekly-budget/department/bulk', [WeeklyBudgetController::class, 'bulkUpdateDepartment'])->name('weekly-budget.bulk-update-department');
    });

    // CEO View for Weekly Budgets
    Route::middleware('permission:view ceo budgets')->group(function () {
        Route::get('budget/weekly-budget/ceo/export', [WeeklyBudgetController::class, 'exportCeo'])->name('weekly-budget.ceo.export');
        Route::get('budget/weekly-budget/ceo', [WeeklyBudgetController::class, 'ceoView'])->name('weekly-budget.ceo');
    });



    Route::middleware('permission:manage ceo budgets')->group(function () {
        Route::patch('budget/weekly-budget/{weeklyBudget}/ceo-status', [WeeklyBudgetController::class, 'updateCeo'])->name('weekly-budget.update-ceo');
        Route::patch('budget/weekly-budget/ceo/bulk', [WeeklyBudgetController::class, 'bulkUpdateCeo'])->name('weekly-budget.bulk-update-ceo');
    });
    // Weekly Budget (existing)
    Route::middleware('permission:view weekly budgets')->group(function () {
        Route::get('budget/weekly-budget/export', [WeeklyBudgetController::class, 'exportIndex'])->name('weekly-budget.index.export');
        Route::get('budget/weekly-budget', [WeeklyBudgetController::class, 'index'])->name('weekly-budget.index');
        Route::get('budget/weekly-budget/{weeklyBudget}/activity-logs', [WeeklyBudgetController::class, 'activityLogs'])->name('weekly-budget.activity-logs');
    });

    Route::middleware('permission:view weekly budget summary')->group(function () {
        Route::get('budget/weekly-budget/analytics', [WeeklyBudgetController::class, 'analytics'])->name('weekly-budget.analytics');
    });

    Route::middleware('permission:manage weekly budgets')->group(function () {
        Route::get('budget/weekly-budget/create', [WeeklyBudgetController::class, 'create'])->name('weekly-budget.create');
        Route::post('budget/weekly-budget', [WeeklyBudgetController::class, 'store'])->name('weekly-budget.store');
        Route::put('budget/weekly-budget/{weeklyBudget}', [WeeklyBudgetController::class, 'update'])->name('weekly-budget.update');
        Route::delete('budget/weekly-budget/{weeklyBudget}', [WeeklyBudgetController::class, 'destroy'])->name('weekly-budget.destroy');
    });
    // Weekly Budget Notifications (for bell UI)
    Route::get('weekly-budget-notifications', [\App\Http\Controllers\WeeklyBudgetNotificationController::class, 'index'])
        ->name('weekly-budget-notifications.index');
    Route::post('weekly-budget-notifications/mark-read/{notification?}', [\App\Http\Controllers\WeeklyBudgetNotificationController::class, 'markRead'])
        ->name('weekly-budget-notifications.mark-read');
    Route::delete('weekly-budget-notifications', [\App\Http\Controllers\WeeklyBudgetNotificationController::class, 'clear'])
        ->name('weekly-budget-notifications.clear');

    // External Links Management
    Route::middleware('permission:manage external links')->group(function () {
        Route::get('external-links', [ExternalLinkController::class, 'index'])->name('external-links.index');
        Route::post('external-links', [ExternalLinkController::class, 'store'])->name('external-links.store');
        Route::put('external-links/{external_link}', [ExternalLinkController::class, 'update'])->name('external-links.update');
        Route::delete('external-links/{external_link}', [ExternalLinkController::class, 'destroy'])->name('external-links.destroy');

        Route::post('external-link-sections', [ExternalLinkSectionController::class, 'store'])->name('external-link-sections.store');
        Route::put('external-link-sections/{external_link_section}', [ExternalLinkSectionController::class, 'update'])->name('external-link-sections.update');
        Route::delete('external-link-sections/{external_link_section}', [ExternalLinkSectionController::class, 'destroy'])->name('external-link-sections.destroy');
    });

    // Deleted Evaluations (Audit Trail)
    Route::middleware('permission:view deleted evaluations')->group(function () {
        Route::get('deleted-evaluations', [\App\Http\Controllers\DeletedEvaluationsController::class, 'index'])
            ->name('deleted-evaluations.index');
        Route::post('deleted-evaluations/{deleted_evaluation}/restore', [\App\Http\Controllers\DeletedEvaluationsController::class, 'restore'])
            ->name('deleted-evaluations.restore')
            ->middleware('permission:restore deleted evaluations');
    });

    // Consolidated Tabs Intercept Route
    Route::get('reports/employee-evaluations', function () {
        $user = auth()->user();
        if ($user->can('view evaluation summary'))
            return redirect()->route('reports.evaluation-summary');
        if ($user->can('view branch manager evaluation summary'))
            return redirect()->route('reports.branch-manager-evaluation-summary');
        if ($user->can('view champions evaluation summary'))
            return redirect()->route('reports.champions-evaluation-summary');
        if ($user->can('view regional production maintenance evaluation summary'))
            return redirect()->route('reports.regional-production-maintenance-summary');
        abort(403);
    })->name('reports.employee-evaluations.index');

    // Branch Manager Evaluation summary report (permission-gated)
    Route::middleware('permission:view branch manager evaluation summary')->group(function () {
        Route::get('reports/branch-manager-evaluation-summary', [\App\Http\Controllers\BranchManagerEvaluationSummaryController::class, 'summary'])->name('reports.branch-manager-evaluation-summary');
        Route::get('reports/branch-manager-evaluation-summary/details', [\App\Http\Controllers\BranchManagerEvaluationSummaryController::class, 'details'])->name('reports.branch-manager-evaluation-summary.details');
        Route::get('reports/branch-manager-evaluation-summary/export', [\App\Http\Controllers\BranchManagerEvaluationSummaryController::class, 'export'])->name('reports.branch-manager-evaluation-summary.export');
    });

    // Champions Evaluation summary report
    Route::middleware('permission:view champions evaluation summary')->group(function () {
        Route::get('reports/champions-evaluation-summary', [\App\Http\Controllers\ChampionsEvaluationSummaryController::class, 'summary'])->name('reports.champions-evaluation-summary');
        Route::get('reports/champions-evaluation-summary/export', [\App\Http\Controllers\ChampionsEvaluationSummaryController::class, 'export'])->name('reports.champions-evaluation-summary.export');
        Route::get('reports/champions-evaluation-summary/details', [\App\Http\Controllers\ChampionsEvaluationSummaryController::class, 'details'])->name('reports.champions-evaluation-summary.details');
    });

    // Regional, Production & Maintenance Evaluation summary report
    Route::middleware('permission:view regional production maintenance evaluation summary')->group(function () {
        Route::get('reports/regional-production-maintenance-summary', [\App\Http\Controllers\ConsolidatedEvaluationSummaryController::class, 'summary'])->name('reports.regional-production-maintenance-summary');
        Route::get('reports/regional-production-maintenance-summary/export', [\App\Http\Controllers\ConsolidatedEvaluationSummaryController::class, 'export'])->name('reports.regional-production-maintenance-summary.export');
        Route::get('reports/regional-production-maintenance-summary/details', [\App\Http\Controllers\ConsolidatedEvaluationSummaryController::class, 'details'])->name('reports.regional-production-maintenance-summary.details');
    });

    // Inventory Count summary report (permission-gated)
    Route::middleware('permission:view inventory count summary')->group(function () {
        Route::get('reports/inventory-count-summary', [\App\Http\Controllers\InventoryCountSummaryController::class, 'summary'])->name('reports.inventory-count-summary');
        Route::get('reports/inventory-count-summary/export', [\App\Http\Controllers\InventoryCountSummaryController::class, 'export'])->name('reports.inventory-count-summary.export');
    });

    // Checklist Summary report
    Route::get('reports/checklist-summary', [\App\Http\Controllers\ChecklistSummaryReportController::class, 'index'])->name('reports.checklist-summary');
    Route::get('reports/checklist-summary/export', [\App\Http\Controllers\ChecklistSummaryReportController::class, 'export'])->name('reports.checklist-summary.export');

    // Shoppers Summary report (permission-gated)
    Route::middleware('permission:view shoppers summary')->group(function () {
        Route::get('reports/shoppers-summary', [\App\Http\Controllers\ShoppersSummaryReportController::class, 'index'])->name('reports.shoppers-summary');
        Route::get('reports/shoppers-summary/export', [\App\Http\Controllers\ShoppersSummaryReportController::class, 'export'])->name('reports.shoppers-summary.export');
        Route::get('reports/shoppers-summary/export-branches', [\App\Http\Controllers\ShoppersSummaryReportController::class, 'exportBranches'])->name('reports.shoppers-summary.export-branches');
    });

    // Pre-Orders
    Route::middleware('permission:view pre-orders')->group(function () {
        // Pre-order Dashboard
        Route::get('/pre-orders/dashboard', [PreOrderDashboardController::class, 'index'])->name('pre-orders.dashboard');

        // Customer Feedback
        Route::get('pre-orders/feedback', [\App\Http\Controllers\PreOrderFeedbackController::class, 'index'])->name('pre-orders.feedback.index');
        Route::get('pre-orders/feedback/export', [\App\Http\Controllers\PreOrderFeedbackController::class, 'export'])->name('pre-orders.feedback.export');
        Route::delete('pre-orders/feedback/{feedback}', [\App\Http\Controllers\PreOrderFeedbackController::class, 'destroy'])->name('pre-orders.feedback.destroy');

        // Pre-Order Customers
        Route::get('pre-orders/customers', [\App\Http\Controllers\PreOrderCustomerController::class, 'index'])->name('pre-orders.customers.index');
        Route::get('pre-orders/customers/export', [\App\Http\Controllers\PreOrderCustomerController::class, 'export'])->name('pre-orders.customers.export');
        Route::get('pre-orders/customers/{phone}/orders', [\App\Http\Controllers\PreOrderCustomerController::class, 'orders'])->name('pre-orders.customers.orders');

        // Broadcast Announcements
        Route::get('pre-orders/broadcasts', [\App\Http\Controllers\PreOrderBroadcastController::class, 'index'])->name('pre-orders.broadcasts.index');
        Route::post('pre-orders/broadcasts', [\App\Http\Controllers\PreOrderBroadcastController::class, 'store'])->name('pre-orders.broadcasts.store');

        Route::get('pre-orders/export', [\App\Http\Controllers\PreOrderController::class, 'export'])->name('pre-orders.export')->middleware('permission:view all pre-orders');
        Route::post('pre-orders/{preOrder}/update-status', [\App\Http\Controllers\PreOrderController::class, 'updateStatus'])->name('pre-orders.update-status')->middleware('permission:update pre-order status|update all pre-order status|mark pre-order as paid|cancel pre-orders');
        Route::post('pre-orders/send-bulk-sms-reminders', [\App\Http\Controllers\PreOrderController::class, 'sendBulkSmsReminders'])->name('pre-orders.send-bulk-sms-reminders')->middleware('permission:send bulk sms reminders');
        Route::post('pre-orders/bulk-cancel', [\App\Http\Controllers\PreOrderController::class, 'bulkCancel'])->name('pre-orders.bulk-cancel')->middleware('permission:cancel pre-orders');
        Route::get('pre-orders/sms-templates', [\App\Http\Controllers\SmsTemplateController::class, 'index'])->name('pre-orders.sms-templates.index');
        Route::put('pre-orders/sms-templates/{smsTemplate}', [\App\Http\Controllers\SmsTemplateController::class, 'update'])->name('pre-orders.sms-templates.update');

        Route::middleware('permission:manage pre-order payment settings')->group(function () {
            Route::post('pre-order-payment-settings/admin-chat-id', [\App\Http\Controllers\PreOrderPaymentSettingController::class, 'updateAdminChatId'])->name('pre-order-payment-settings.admin-chat-id');
            Route::resource('pre-order-payment-settings', \App\Http\Controllers\PreOrderPaymentSettingController::class)->only(['index', 'store', 'update']);
        });

        // Pre-Order Targets (KPI Tracking)
        Route::middleware('permission:manage pre-order targets')->group(function () {
            Route::get('pre-order-targets', [PreOrderTargetController::class, 'index'])->name('pre-order-targets.index');
            Route::post('pre-order-targets', [PreOrderTargetController::class, 'store'])->name('pre-order-targets.store');
            Route::put('pre-order-targets/{preOrderTarget}', [PreOrderTargetController::class, 'update'])->name('pre-order-targets.update');
            Route::delete('pre-order-targets/{preOrderTarget}', [PreOrderTargetController::class, 'destroy'])->name('pre-order-targets.destroy');
        });

        // Cost Management
        Route::middleware('permission:manage pre-order costs')->prefix('pre-orders/costs')->group(function () {
            Route::get('categories', [\App\Http\Controllers\PreOrderCostCategoryController::class, 'index'])->name('pre-order-costs.categories.index');
            Route::post('categories', [\App\Http\Controllers\PreOrderCostCategoryController::class, 'store'])->name('pre-order-costs.categories.store');
            Route::put('categories/{preOrderCostCategory}', [\App\Http\Controllers\PreOrderCostCategoryController::class, 'update'])->name('pre-order-costs.categories.update');
            Route::delete('categories/{preOrderCostCategory}/delete', [\App\Http\Controllers\PreOrderCostCategoryController::class, 'destroy'])->name('pre-order-costs.categories.destroy');

            Route::get('/', [\App\Http\Controllers\PreOrderCostController::class, 'index'])->name('pre-order-costs.index');
            Route::post('/', [\App\Http\Controllers\PreOrderCostController::class, 'store'])->name('pre-order-costs.store');
            Route::put('{preOrderCost}', [\App\Http\Controllers\PreOrderCostController::class, 'update'])->name('pre-order-costs.update');
            Route::delete('{preOrderCost}/delete', [\App\Http\Controllers\PreOrderCostController::class, 'destroy'])->name('pre-order-costs.destroy');
            Route::post('bulk-update-products', [\App\Http\Controllers\PreOrderCostController::class, 'bulkUpdateProductCosts'])->name('pre-order-costs.bulk-update-products');
            Route::get('active-products', [\App\Http\Controllers\PreOrderCostController::class, 'getActiveProducts'])->name('pre-order-costs.active-products');
        });

        Route::resource('pre-orders', \App\Http\Controllers\PreOrderController::class);
    });

    // My Branch Orders
    Route::middleware('permission:view my branch orders')->group(function () {
        Route::get('my-branch-orders', [\App\Http\Controllers\MyBranchOrdersController::class, 'index'])->name('my-branch-orders.index');
        Route::get('my-branch-orders/export', [\App\Http\Controllers\MyBranchOrdersController::class, 'export'])->name('my-branch-orders.export');
        Route::post('my-branch-orders/{order}/collect', [\App\Http\Controllers\MyBranchOrdersController::class, 'collect'])->name('my-branch-orders.collect')->middleware('permission:collect branch orders');
        Route::post('my-branch-orders/{order}/uncollect', [\App\Http\Controllers\MyBranchOrdersController::class, 'uncollect'])->name('my-branch-orders.uncollect')->middleware('permission:collect branch orders');
    });

    // SMS Balance & Management
    Route::middleware('permission:view sms balance')->group(function () {
        Route::get('sms-balance', [SmsBalanceController::class, 'index'])->name('sms-balance.index');
        Route::get('sms-balance/api', [SmsBalanceController::class, 'getBalance'])->name('sms-balance.api');
    });

    // SMS Settings Management (Activate/Deactivate)
    Route::middleware('permission:manage sms settings')->group(function () {
        Route::post('sms-balance/activate', [SmsBalanceController::class, 'activate'])->name('sms-balance.activate');
        Route::post('sms-balance/deactivate', [SmsBalanceController::class, 'deactivate'])->name('sms-balance.deactivate');
    });

    // Tickets Reports
    Route::get('tickets/reports', [\App\Http\Controllers\TicketReportController::class, 'index'])
        ->name('tickets.reports')
        ->middleware('permission:ticket.report.view');
    Route::post('tickets/reports/send-telegram', [\App\Http\Controllers\TicketReportController::class, 'sendTelegramReport'])
        ->name('tickets.reports.send-telegram')
        ->middleware('permission:ticket.report.view');

    // Tickets
    Route::get('tickets', [\App\Http\Controllers\TicketController::class, 'index'])
        ->name('tickets.index')
        ->middleware('permission:ticket.view.all|ticket.view.department|ticket.view.own|ticket.create|ticket.close|ticket.approve|ticket.reject|ticket.assign|ticket.status.update|ticket.done|ticket.escalate|ticket.pending|ticket.rate|ticket.delete|ticket.view.logs');
    Route::get('tickets/store-balance', [\App\Http\Controllers\TicketController::class, 'getStoreBalance'])
        ->name('tickets.store-balance');
    Route::get('tickets/export', [\App\Http\Controllers\TicketController::class, 'export'])
        ->name('tickets.export')
        ->middleware('permission:ticket.view.all|ticket.view.department|ticket.view.own|ticket.close|ticket.approve|ticket.report.view');
    Route::get('tickets/create', [\App\Http\Controllers\TicketController::class, 'create'])
        ->name('tickets.create')
        ->middleware('permission:ticket.create|ticket.view.own|ticket.view.department|ticket.view.all');
    Route::post('tickets', [\App\Http\Controllers\TicketController::class, 'store'])
        ->name('tickets.store')
        ->middleware('permission:ticket.create|ticket.view.own|ticket.view.department|ticket.view.all');
    Route::post('tickets/{ticket}/hiring-actions', [\App\Http\Controllers\TicketController::class, 'storeHiringAction'])
        ->name('tickets.hiring-actions.store')
        ->middleware('permission:ticket.view.all|ticket.view.department|ticket.view.own|ticket.close|ticket.approve|ticket.reject|ticket.assign|ticket.status.update|ticket.done|ticket.escalate|ticket.pending|ticket.view.logs');
    Route::get('tickets/{ticket}', [\App\Http\Controllers\TicketController::class, 'show'])
        ->name('tickets.show')
        ->middleware('permission:ticket.view.all|ticket.view.department|ticket.view.own|ticket.close|ticket.approve|ticket.reject|ticket.assign|ticket.status.update|ticket.done|ticket.escalate|ticket.pending|ticket.rate|ticket.delete|ticket.view.logs');
    Route::post('tickets/{ticket}/quick-update', [\App\Http\Controllers\TicketController::class, 'quickUpdate'])
        ->name('tickets.quick-update')
        ->middleware('permission:ticket.status.update|ticket.assign|ticket.view.all|ticket.view.department|ticket.close|ticket.approve|ticket.reject|ticket.done|ticket.escalate|ticket.pending');
    Route::get('tickets/{ticket}/download-products', [\App\Http\Controllers\TicketController::class, 'downloadProductsPdf'])
        ->name('tickets.download-products')
        ->middleware('permission:ticket.view.all|ticket.view.department|ticket.view.own|ticket.close|ticket.approve|ticket.assign|ticket.status.update|ticket.done');
    Route::post('tickets/{ticket}/status', [\App\Http\Controllers\TicketController::class, 'updateStatus'])
        ->name('tickets.status')
        ->middleware('permission:ticket.status.update|ticket.approve|ticket.reject|ticket.done|ticket.pending|ticket.escalate|ticket.close');
    Route::post('tickets/{ticket}/assign', [\App\Http\Controllers\TicketController::class, 'assign'])
        ->name('tickets.assign')
        ->middleware('permission:ticket.assign|ticket.escalate|ticket.status.update|ticket.done|ticket.view.department|ticket.view.all');
    Route::post('tickets/{ticket}/approve-completion', [\App\Http\Controllers\TicketController::class, 'approveCompletion'])
        ->name('tickets.approve-completion')
        ->middleware('permission:ticket.approve|ticket.close|ticket.status.update|ticket.view.own|ticket.view.department|ticket.view.all');
    Route::post('tickets/{ticket}/reject-completion', [\App\Http\Controllers\TicketController::class, 'rejectCompletion'])
        ->name('tickets.reject-completion')
        ->middleware('permission:ticket.reject|ticket.status.update|ticket.view.own|ticket.view.department|ticket.view.all');
    Route::post('tickets/{ticket}/rate', [\App\Http\Controllers\TicketController::class, 'rate'])
        ->name('tickets.rate')
        ->middleware('permission:ticket.rate|ticket.view.own|ticket.view.department|ticket.view.all');
    Route::post('tickets/{ticket}/chat', [\App\Http\Controllers\TicketController::class, 'sendChatComment'])
        ->name('tickets.chat')
        ->middleware('permission:ticket.view.own|ticket.view.department|ticket.view.all|ticket.close|ticket.approve|ticket.reject|ticket.assign|ticket.status.update|ticket.done');
    Route::post('tickets/{ticket}/approve-rate', [\App\Http\Controllers\TicketController::class, 'approveAndRate'])
        ->name('tickets.approve-rate')
        ->middleware('permission:ticket.view.own|ticket.view.department|ticket.view.all|ticket.close|ticket.approve');
    Route::post('tickets/{ticket}/asset', [\App\Http\Controllers\TicketController::class, 'updateAsset'])
        ->name('tickets.update-asset')
        ->middleware('permission:ticket.status.update|ticket.assign|ticket.view.all');
    Route::post('tickets/{ticket}/deadline', [\App\Http\Controllers\TicketController::class, 'updateDeadline'])
        ->name('tickets.update-deadline')
        ->middleware('permission:ticket.assign|ticket.view.all');
    Route::post('tickets/{ticket}/priority', [\App\Http\Controllers\TicketController::class, 'updatePriority'])
        ->name('tickets.update-priority')
        ->middleware('permission:ticket.assign|ticket.view.all');
    Route::delete('tickets/{ticket}', [\App\Http\Controllers\TicketController::class, 'destroy'])
        ->name('tickets.destroy')
        ->middleware('permission:ticket.delete');

    // Ticket notifications (for bell UI)
    Route::get('ticket-notifications', [\App\Http\Controllers\TicketNotificationController::class, 'index'])
        ->name('ticket-notifications.index');
    Route::post('ticket-notifications/mark-read/{notification?}', [\App\Http\Controllers\TicketNotificationController::class, 'markRead'])
        ->name('ticket-notifications.mark-read');
    Route::delete('ticket-notifications', [\App\Http\Controllers\TicketNotificationController::class, 'clear'])
        ->name('ticket-notifications.clear');

    // Ticket taxonomy management
    Route::middleware('permission:ticket.manage.taxonomy')->group(function () {
        Route::get('ticket-settings', function () {
            return redirect()->route('ticket-settings.main-categories');
        })->name('ticket-settings.index');

        Route::get('ticket-settings/main-categories', [\App\Http\Controllers\TicketSettingsController::class, 'mainCategories'])->name('ticket-settings.main-categories');
        Route::get('ticket-settings/sub-categories', [\App\Http\Controllers\TicketSettingsController::class, 'subCategories'])->name('ticket-settings.sub-categories');
        Route::get('ticket-settings/assets', [\App\Http\Controllers\TicketSettingsController::class, 'assets'])->name('ticket-settings.assets');

        Route::patch('ticket-sub-categories/{ticketSubCategory}/toggle-status', [\App\Http\Controllers\TicketSubCategoryController::class, 'toggleStatus'])->name('ticket-sub-categories.toggle-status');

        Route::resource('ticket-main-categories', \App\Http\Controllers\TicketMainCategoryController::class)->except(['show']);
        Route::resource('ticket-sub-categories', \App\Http\Controllers\TicketSubCategoryController::class)->except(['show']);
        Route::resource('ticket-assets', \App\Http\Controllers\TicketAssetController::class)->except(['show']);
    });

    // Spare Part Management
    Route::resource('spare-part-categories', SparePartCategoryController::class)->except(['show']);
    Route::resource('spare-parts', SparePartController::class)->except(['show']);

    // Broadcast Announcements
    Route::get('broadcast-announcements', [\App\Http\Controllers\TelegramConfigController::class, 'broadcastPage'])->name('broadcast-announcements.index');
    Route::post('broadcast-announcements', [\App\Http\Controllers\TelegramConfigController::class, 'broadcastAnnouncement'])->name('broadcast-announcements.send');

    // Telegram Configuration Management
    Route::get('telegram-config', [\App\Http\Controllers\TelegramConfigController::class, 'index'])->name('telegram-config.index');
    Route::post('telegram-config/settings', [\App\Http\Controllers\TelegramConfigController::class, 'updateSettings'])->name('telegram-config.update-settings');
    Route::post('telegram-config/set-webhook', [\App\Http\Controllers\TelegramConfigController::class, 'setWebhook'])->name('telegram-config.set-webhook');
    Route::post('telegram-config/remove-webhook', [\App\Http\Controllers\TelegramConfigController::class, 'removeWebhook'])->name('telegram-config.remove-webhook');
    Route::post('telegram-config/test-message', [\App\Http\Controllers\TelegramConfigController::class, 'sendTestMessage'])->name('telegram-config.test-message');
    Route::put('telegram-config/users/{user}', [\App\Http\Controllers\TelegramConfigController::class, 'updateUserChatId'])->name('telegram-config.update-user');
    Route::put('telegram-config/branches/{branch}', [\App\Http\Controllers\TelegramConfigController::class, 'updateBranchChatId'])->name('telegram-config.update-branch');
    Route::post('telegram-config/broadcast', [\App\Http\Controllers\TelegramConfigController::class, 'broadcastAnnouncement'])->name('telegram-config.broadcast');

    // Dynamic Bot Credentials Management
    Route::post('telegram-config/bots', [\App\Http\Controllers\TelegramConfigController::class, 'storeBot'])->name('telegram-config.bots.store');
    Route::put('telegram-config/bots/{bot}', [\App\Http\Controllers\TelegramConfigController::class, 'updateBot'])->name('telegram-config.bots.update');
    Route::delete('telegram-config/bots/{bot}', [\App\Http\Controllers\TelegramConfigController::class, 'destroyBot'])->name('telegram-config.bots.destroy');
    Route::post('telegram-config/bots/{bot}/set-webhook', [\App\Http\Controllers\TelegramConfigController::class, 'setBotWebhook'])->name('telegram-config.bots.set-webhook');
    Route::post('telegram-config/bots/{bot}/remove-webhook', [\App\Http\Controllers\TelegramConfigController::class, 'removeBotWebhook'])->name('telegram-config.bots.remove-webhook');

    // Kaldis Branch Communication Platform Management
    Route::get('kaldis-communication', [\App\Http\Controllers\KaldisCommunicationController::class, 'index'])->name('kaldis-communication.index');
    Route::post('kaldis-communication/config', [\App\Http\Controllers\KaldisCommunicationController::class, 'updateConfig'])->name('kaldis-communication.update-config');
    Route::post('kaldis-communication/bindings', [\App\Http\Controllers\KaldisCommunicationController::class, 'storeBinding'])->name('kaldis-communication.store-binding');
    Route::put('kaldis-communication/bindings', [\App\Http\Controllers\KaldisCommunicationController::class, 'updateBinding'])->name('kaldis-communication.update-binding');
    Route::delete('kaldis-communication/bindings', [\App\Http\Controllers\KaldisCommunicationController::class, 'deleteBinding'])->name('kaldis-communication.delete-binding');
    Route::post('kaldis-communication/users', [\App\Http\Controllers\KaldisCommunicationController::class, 'storeUser'])->name('kaldis-communication.store-user');
    Route::put('kaldis-communication/users', [\App\Http\Controllers\KaldisCommunicationController::class, 'updateUser'])->name('kaldis-communication.update-user');
    Route::delete('kaldis-communication/users/{telegramUserId}', [\App\Http\Controllers\KaldisCommunicationController::class, 'deleteUser'])->name('kaldis-communication.delete-user');
    Route::post('kaldis-communication/sync-members', [\App\Http\Controllers\KaldisCommunicationController::class, 'syncMembersFromTelegram'])->name('kaldis-communication.sync-members');
    Route::post('kaldis-communication/standardize-names', [\App\Http\Controllers\KaldisCommunicationController::class, 'standardizeRosterNames'])->name('kaldis-communication.standardize-names');
    Route::post('kaldis-communication/fetch-member', [\App\Http\Controllers\KaldisCommunicationController::class, 'fetchTelegramMember'])->name('kaldis-communication.fetch-member');
    Route::put('kaldis-communication/status/{referenceNo}', [\App\Http\Controllers\KaldisCommunicationController::class, 'updateStatus'])->name('kaldis-communication.update-status');
    Route::post('kaldis-communication/sync-topics', [\App\Http\Controllers\KaldisCommunicationController::class, 'syncTopics'])->name('kaldis-communication.sync-topics');
    Route::post('kaldis-communication/bulk-delete-bindings', [\App\Http\Controllers\KaldisCommunicationController::class, 'bulkDeleteBindings'])->name('kaldis-communication.bulk-delete-bindings');
    Route::post('kaldis-communication/moderation/settings', [\App\Http\Controllers\KaldisCommunicationController::class, 'updateModerationSettings'])->name('kaldis-communication.moderation.settings');
    Route::post('kaldis-communication/moderation/member', [\App\Http\Controllers\KaldisCommunicationController::class, 'moderateMember'])->name('kaldis-communication.moderation.member');
    Route::post('kaldis-communication/moderation/broadcast', [\App\Http\Controllers\KaldisCommunicationController::class, 'broadcastChannel'])->name('kaldis-communication.moderation.broadcast');

    Route::post('kaldis-communication/set-webhook', [\App\Http\Controllers\KaldisCommunicationController::class, 'registerWebhook'])->name('kaldis-communication.set-webhook');
    Route::post('kaldis-communication/generate-invite-link', [\App\Http\Controllers\KaldisCommunicationController::class, 'generateInviteLink'])->name('kaldis-communication.generate-invite-link');
    Route::post('kaldis-communication/purge-unlisted', [\App\Http\Controllers\KaldisCommunicationController::class, 'purgeUnlistedBindings'])->name('kaldis-communication.purge-unlisted');
    Route::post('kaldis-communication/standard-topics', [\App\Http\Controllers\KaldisCommunicationController::class, 'storeStandardTopicPreset'])->name('kaldis-communication.store-standard-topic');
    Route::post('kaldis-communication/standard-topics/update', [\App\Http\Controllers\KaldisCommunicationController::class, 'updateStandardTopicPreset'])->name('kaldis-communication.update-standard-topic');
    Route::put('kaldis-communication/standard-topics', [\App\Http\Controllers\KaldisCommunicationController::class, 'updateStandardTopicPreset']);
    Route::post('kaldis-communication/standard-topics/delete', [\App\Http\Controllers\KaldisCommunicationController::class, 'deleteStandardTopicPreset'])->name('kaldis-communication.delete-standard-topic');
    Route::delete('kaldis-communication/standard-topics', [\App\Http\Controllers\KaldisCommunicationController::class, 'deleteStandardTopicPreset']);
    Route::get('kaldis-communication/standard-topics', fn() => redirect()->route('kaldis-communication.index'));
    Route::get('kaldis-communication/standard-topics/update', fn() => redirect()->route('kaldis-communication.index'));
    Route::get('kaldis-communication/standard-topics/delete', fn() => redirect()->route('kaldis-communication.index'));

    // Telecom Management
    Route::middleware(['permission:view telecom management'])->prefix('telecom')->group(function () {
        Route::get('dashboard', [TelecomDashboardController::class, 'index'])->name('telecom.dashboard');

        Route::get('phone-numbers/export', [TelecomPhoneNumberController::class, 'export'])->name('telecom.phone-numbers.export');
        Route::post('phone-numbers/{phoneNumber}/transfer', [TelecomPhoneNumberController::class, 'transfer'])->name('telecom.phone-numbers.transfer');
        Route::resource('phone-numbers', TelecomPhoneNumberController::class)->names([
            'index' => 'telecom.phone-numbers.index',
            'create' => 'telecom.phone-numbers.create',
            'store' => 'telecom.phone-numbers.store',
            'edit' => 'telecom.phone-numbers.edit',
            'update' => 'telecom.phone-numbers.update',
            'destroy' => 'telecom.phone-numbers.destroy',
        ]);

        Route::get('broadbands/export', [TelecomBroadbandController::class, 'export'])->name('telecom.broadbands.export');
        Route::post('broadbands/{broadband}/transfer', [TelecomBroadbandController::class, 'transfer'])->name('telecom.broadbands.transfer');
        Route::resource('broadbands', TelecomBroadbandController::class)->names([
            'index' => 'telecom.broadbands.index',
            'create' => 'telecom.broadbands.create',
            'store' => 'telecom.broadbands.store',
            'edit' => 'telecom.broadbands.edit',
            'update' => 'telecom.broadbands.update',
            'destroy' => 'telecom.broadbands.destroy',
        ]);

        Route::resource('providers', TelecomProviderController::class)->only(['index', 'store', 'update', 'destroy'])->names([
            'index' => 'telecom.providers.index',
            'store' => 'telecom.providers.store',
            'update' => 'telecom.providers.update',
            'destroy' => 'telecom.providers.destroy',
        ]);

        // Telegram Groups Management
        Route::post('telegram-groups/{telegramGroup}/generate-link', [TelegramGroupController::class, 'generateLink'])
            ->name('telecom.telegram-groups.generate-link');
        Route::resource('telegram-groups', TelegramGroupController::class)->names([
            'index'   => 'telecom.telegram-groups.index',
            'create'  => 'telecom.telegram-groups.create',
            'store'   => 'telecom.telegram-groups.store',
            'show'    => 'telecom.telegram-groups.show',
            'edit'    => 'telecom.telegram-groups.edit',
            'update'  => 'telecom.telegram-groups.update',
            'destroy' => 'telecom.telegram-groups.destroy',
        ]);
    });

    // Training Management System
    Route::prefix('training')->name('training.')->middleware(['permission:training.online.view|training.agendas.view|training.agendas.create|training.master_schedule.view|training.master_schedule.create|training.evaluations.manage|training.settings.manage|training.td_kpi.questions.view|training.td_kpi.questions.create|training.td_kpi.questions.update|training.td_kpi.questions.delete|training.td_kpi.assignments.view|training.td_kpi.assignments.view_own|training.td_kpi.assignments.create|training.td_kpi.assignments.edit|training.td_kpi.assignments.delete|training.td_kpi.training_types.view|training.td_kpi.training_types.create|training.td_kpi.training_types.update|training.td_kpi.training_types.delete|training.recurring_modules.view|training.recurring_modules.create|training.recurring_modules.update|training.recurring_modules.delete|training.td_kpi.assessments.view|training.td_kpi.assessments.create|training.td_kpi.assessments.update|training.td_kpi.assessments.delete|training.requests.view|training.requests.create|training.td_kpi.proposed_date_requests.review'])->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\Training\TrainingDashboardController::class, 'index'])->name('dashboard');

        // Courses & Lessons
        Route::get('/courses', [\App\Http\Controllers\Training\CourseController::class, 'index'])->name('courses.index');
        Route::get('/courses/create', [\App\Http\Controllers\Training\CourseController::class, 'create'])->name('courses.create');
        Route::post('/courses', [\App\Http\Controllers\Training\CourseController::class, 'store'])->name('courses.store');
        Route::get('/courses/{course}', [\App\Http\Controllers\Training\CourseController::class, 'show'])->name('courses.show');
        Route::get('/courses/{course}/edit', [\App\Http\Controllers\Training\CourseController::class, 'edit'])->name('courses.edit');
        Route::put('/courses/{course}', [\App\Http\Controllers\Training\CourseController::class, 'update'])->name('courses.update');
        Route::delete('/courses/{course}', [\App\Http\Controllers\Training\CourseController::class, 'destroy'])->name('courses.destroy');
        Route::post('/courses/{course}/enroll', [\App\Http\Controllers\Training\CourseController::class, 'enroll'])->name('courses.enroll');
        Route::post('/courses/{course}/lessons', [\App\Http\Controllers\Training\LessonController::class, 'store'])->name('courses.lessons.store');

        Route::get('/lessons/{lesson}', [\App\Http\Controllers\Training\LessonController::class, 'show'])->name('lessons.show');
        Route::post('/lessons/{lesson}/complete', [\App\Http\Controllers\Training\LessonController::class, 'complete'])->name('lessons.complete');

        // My Learning Hub
        Route::get('/my-learning', [\App\Http\Controllers\Training\MyLearningController::class, 'index'])->name('my-learning.index');

        // Question Bank & Quizzes
        Route::get('/question-banks', [\App\Http\Controllers\Training\QuestionBankController::class, 'index'])->name('question-banks.index');
        Route::post('/question-banks', [\App\Http\Controllers\Training\QuestionBankController::class, 'store'])->name('question-banks.store');
        Route::put('/question-banks/{questionBank}', [\App\Http\Controllers\Training\QuestionBankController::class, 'update'])->name('question-banks.update');
        Route::delete('/question-banks/{questionBank}', [\App\Http\Controllers\Training\QuestionBankController::class, 'destroy'])->name('question-banks.destroy');

        Route::get('/quizzes', [\App\Http\Controllers\Training\QuizController::class, 'index'])->name('quizzes.index');
        Route::post('/quizzes', [\App\Http\Controllers\Training\QuizController::class, 'store'])->name('quizzes.store');
        Route::get('/quizzes/{quiz}/take', [\App\Http\Controllers\Training\QuizController::class, 'take'])->name('quizzes.take');
        Route::post('/quizzes/{quiz}/submit', [\App\Http\Controllers\Training\QuizController::class, 'submit'])->name('quizzes.submit');

        Route::get('/ai-quiz', [\App\Http\Controllers\Training\AiQuizController::class, 'index'])->name('ai-quiz.index');
        Route::post('/ai-quiz/generate', [\App\Http\Controllers\Training\AiQuizController::class, 'generate'])->name('ai-quiz.generate');

        // Certificates & Verification
        Route::get('/certificates', [\App\Http\Controllers\Training\CertificateController::class, 'index'])->name('certificates.index');
        Route::post('/certificates/{certificate}/revoke', [\App\Http\Controllers\Training\CertificateController::class, 'revoke'])->name('certificates.revoke');
        Route::get('/certificates/verify', [\App\Http\Controllers\Training\CertificateController::class, 'verifyPage'])->name('certificates.verify');

        // Leaderboard & Gamification
        Route::get('/leaderboard', [\App\Http\Controllers\Training\GamificationController::class, 'leaderboard'])->name('leaderboard.index');
        Route::get('/badges', [\App\Http\Controllers\Training\GamificationController::class, 'badges'])->name('badges.index');
        Route::post('/badges', [\App\Http\Controllers\Training\GamificationController::class, 'storeBadge'])->name('badges.store');

        // Compliance & SOP Documents
        Route::get('/sop', [\App\Http\Controllers\Training\SopController::class, 'index'])->name('sop.index');
        Route::post('/sop', [\App\Http\Controllers\Training\SopController::class, 'store'])->name('sop.store');
        Route::get('/sop/{sop}', [\App\Http\Controllers\Training\SopController::class, 'show'])->name('sop.show');
        Route::post('/sop/{sop}/acknowledge', [\App\Http\Controllers\Training\SopController::class, 'acknowledge'])->name('sop.acknowledge');
        Route::delete('/sop/{sop}', [\App\Http\Controllers\Training\SopController::class, 'destroy'])->name('sop.destroy');

        // Agendas & Structured Training Proposals
        Route::get('/agendas', [\App\Http\Controllers\Training\TrainingStructuredScheduleController::class, 'agendasIndex'])->middleware('permission:training.agendas.view|training.agendas.create')->name('agendas.index');
        Route::get('/agendas/create', [\App\Http\Controllers\Training\TrainingStructuredScheduleController::class, 'createAgenda'])->middleware('permission:training.agendas.create')->name('agendas.create');
        Route::post('/agendas', [\App\Http\Controllers\Training\TrainingStructuredScheduleController::class, 'storeAgenda'])->middleware('permission:training.agendas.create')->name('agendas.store');
        Route::get('/agendas/{agenda}', [\App\Http\Controllers\Training\TrainingStructuredScheduleController::class, 'showAgenda'])->middleware('permission:training.agendas.view|training.agendas.create')->name('agendas.show');

        // Master Schedules & Timetable
        Route::get('/schedules', [\App\Http\Controllers\Training\TrainingStructuredScheduleController::class, 'schedulesIndex'])->middleware('permission:training.master_schedule.view|training.master_schedule.create')->name('schedules.index');
        Route::get('/schedules/create', [\App\Http\Controllers\Training\TrainingStructuredScheduleController::class, 'createSchedule'])->middleware('permission:training.master_schedule.create')->name('schedules.create');
        Route::post('/schedules', [\App\Http\Controllers\Training\TrainingStructuredScheduleController::class, 'storeSchedule'])->middleware('permission:training.master_schedule.create')->name('schedules.store');
        Route::post('/schedules/{schedule}/publish', [\App\Http\Controllers\Training\TrainingStructuredScheduleController::class, 'publishSchedule'])->middleware('permission:training.master_schedule.create')->name('schedules.publish');
        Route::post('/schedules/items/{item}/approve', [\App\Http\Controllers\Training\TrainingStructuredScheduleController::class, 'approveScheduleItem'])->middleware('permission:training.master_schedule.create')->name('schedules.items.approve');

        // Attendance Management (Branch Managers & Trainers)
        Route::get('/attendance', [\App\Http\Controllers\Training\TrainingAttendanceController::class, 'index'])->middleware('permission:training.attendance.view|training.attendance.create|training.attendance.manage')->name('attendance.index');
        Route::post('/attendance', [\App\Http\Controllers\Training\TrainingAttendanceController::class, 'store'])->middleware('permission:training.attendance.create|training.attendance.manage')->name('attendance.store');
        Route::post('/attendance/toggle', [\App\Http\Controllers\Training\TrainingAttendanceController::class, 'toggleAttendance'])->middleware('permission:training.attendance.create|training.attendance.manage')->name('attendance.toggle');
        Route::patch('/attendance/{attendance}/status', [\App\Http\Controllers\Training\TrainingAttendanceController::class, 'updateStatus'])->middleware('permission:training.attendance.create|training.attendance.manage')->name('attendance.update-status');

        // Feedback Questionnaires (11 Amharic Questions)
        Route::get('/feedback', [\App\Http\Controllers\Training\TrainingFeedbackController::class, 'index'])->middleware('permission:training.feedback.view|training.feedback.view_own|training.feedback.manage')->name('feedback.index');
        Route::get('/feedback/create', [\App\Http\Controllers\Training\TrainingFeedbackController::class, 'create'])->middleware('permission:training.feedback.create|training.feedback.manage')->name('feedback.create');
        Route::post('/feedback', [\App\Http\Controllers\Training\TrainingFeedbackController::class, 'store'])->middleware('permission:training.feedback.create|training.feedback.manage')->name('feedback.store');

        // Training Settings & Questionnaire Customization
        Route::get('/settings', [\App\Http\Controllers\Training\TrainingSettingsController::class, 'index'])->middleware('permission:training.settings.manage')->name('settings.index');
        Route::post('/settings', [\App\Http\Controllers\Training\TrainingSettingsController::class, 'update'])->middleware('permission:training.settings.manage')->name('settings.update');

        Route::post('/agendas/{event}/check-in', [\App\Http\Controllers\Training\AgendaController::class, 'checkIn'])->name('agendas.check-in');

        // Forums & Community
        Route::get('/forums', [\App\Http\Controllers\Training\ForumController::class, 'index'])->name('forums.index');
        Route::post('/forums', [\App\Http\Controllers\Training\ForumController::class, 'storeForum'])->name('forums.store');
        Route::get('/forums/thread/{thread}', [\App\Http\Controllers\Training\ForumController::class, 'showThread'])->name('forums.thread');
        Route::post('/forums/{forum}/threads', [\App\Http\Controllers\Training\ForumController::class, 'storeThread'])->name('forums.threads.store');
        Route::post('/forums/thread/{thread}/reply', [\App\Http\Controllers\Training\ForumController::class, 'reply'])->name('forums.reply');
        Route::post('/forums/thread/{thread}/posts/{post}/solution', [\App\Http\Controllers\Training\ForumController::class, 'markSolution'])->name('forums.mark-solution');

        // Reports
        Route::get('/reports', [\App\Http\Controllers\Training\ReportController::class, 'index'])->middleware('permission:training.reports.view|training.reports.export|training.online.reports.view')->name('reports.index');

        Route::get('requests', [\App\Http\Controllers\Training\TrainingRequestController::class, 'index'])
            ->middleware('permission:training.requests.view')
            ->name('requests.index');
        Route::get('requests/create', [\App\Http\Controllers\Training\TrainingRequestController::class, 'create'])
            ->middleware('permission:training.requests.create')
            ->name('requests.create');
        Route::post('requests', [\App\Http\Controllers\Training\TrainingRequestController::class, 'store'])
            ->middleware('permission:training.requests.create')
            ->name('requests.store');
        Route::put('requests/{trainingRequest}/verdict', [\App\Http\Controllers\Training\TrainingRequestController::class, 'verdict'])
            ->middleware('permission:training.requests.view')
            ->name('requests.verdict');

        // TD KPI Questions
        Route::prefix('td-kpi')->name('td-kpi.')->group(function () {
            Route::get('questions', [\App\Http\Controllers\Training\TdKpiQuestionController::class, 'index'])
                ->middleware('permission:training.td_kpi.questions.view')
                ->name('questions.index');
            Route::get('questions/create', [\App\Http\Controllers\Training\TdKpiQuestionController::class, 'create'])
                ->middleware('permission:training.td_kpi.questions.create')
                ->name('questions.create');
            Route::post('questions', [\App\Http\Controllers\Training\TdKpiQuestionController::class, 'store'])
                ->middleware('permission:training.td_kpi.questions.create')
                ->name('questions.store');
            Route::get('questions/{tdKpiQuestion}/edit', [\App\Http\Controllers\Training\TdKpiQuestionController::class, 'edit'])
                ->middleware('permission:training.td_kpi.questions.update')
                ->name('questions.edit');
            Route::put('questions/{tdKpiQuestion}', [\App\Http\Controllers\Training\TdKpiQuestionController::class, 'update'])
                ->middleware('permission:training.td_kpi.questions.update')
                ->name('questions.update');
            Route::delete('questions/{tdKpiQuestion}', [\App\Http\Controllers\Training\TdKpiQuestionController::class, 'destroy'])
                ->middleware('permission:training.td_kpi.questions.delete')
                ->name('questions.destroy');

            Route::get('assignments', [\App\Http\Controllers\Training\TdKpiAssignmentController::class, 'index'])
                ->middleware('permission:training.td_kpi.assignments.view|training.td_kpi.assignments.view_own')
                ->name('assignments.index');
            Route::put('assignments/upsert', [\App\Http\Controllers\Training\TdKpiAssignmentController::class, 'upsert'])
                ->middleware('permission:training.td_kpi.assignments.edit')
                ->name('assignments.upsert');
            Route::put('assignments/bulk-status', [\App\Http\Controllers\Training\TdKpiAssignmentController::class, 'bulkStatus'])
                ->middleware('permission:training.td_kpi.assignments.edit')
                ->name('assignments.bulk-status');
            Route::post('assignments/proposed-date-requests', [\App\Http\Controllers\Training\ProposedDatetimeChangeRequestController::class, 'store'])
                ->middleware('permission:training.td_kpi.assignments.edit')
                ->name('proposed-date-requests.store');

            Route::get('proposed-date-requests', [\App\Http\Controllers\Training\ProposedDatetimeChangeRequestController::class, 'index'])
                ->middleware('permission:training.td_kpi.proposed_date_requests.review')
                ->name('proposed-date-requests.index');
            Route::post('proposed-date-requests/{proposedDatetimeChangeRequest}/accept', [\App\Http\Controllers\Training\ProposedDatetimeChangeRequestController::class, 'accept'])
                ->middleware('permission:training.td_kpi.proposed_date_requests.review')
                ->name('proposed-date-requests.accept');
            Route::post('proposed-date-requests/{proposedDatetimeChangeRequest}/reject', [\App\Http\Controllers\Training\ProposedDatetimeChangeRequestController::class, 'reject'])
                ->middleware('permission:training.td_kpi.proposed_date_requests.review')
                ->name('proposed-date-requests.reject');
            Route::get('assignments/{assignment}/take', [\App\Http\Controllers\Training\TdKpiAssignmentController::class, 'take'])
                ->middleware('permission:training.td_kpi.assignments.view|training.td_kpi.assignments.view_own')
                ->name('assignments.take');
            Route::post('assignments/{assignment}/submit', [\App\Http\Controllers\Training\TdKpiAssignmentController::class, 'submit'])
                ->middleware('permission:training.td_kpi.assignments.view|training.td_kpi.assignments.view_own')
                ->name('assignments.submit');

            Route::get('training-types', [\App\Http\Controllers\Training\TrainingTypeController::class, 'index'])
                ->middleware('permission:training.td_kpi.training_types.view')
                ->name('training-types.index');
            Route::get('training-types/create', [\App\Http\Controllers\Training\TrainingTypeController::class, 'create'])
                ->middleware('permission:training.td_kpi.training_types.create')
                ->name('training-types.create');
            Route::post('training-types', [\App\Http\Controllers\Training\TrainingTypeController::class, 'store'])
                ->middleware('permission:training.td_kpi.training_types.create')
                ->name('training-types.store');
            Route::get('training-types/{trainingType}/edit', [\App\Http\Controllers\Training\TrainingTypeController::class, 'edit'])
                ->middleware('permission:training.td_kpi.training_types.update')
                ->name('training-types.edit');
            Route::put('training-types/{trainingType}', [\App\Http\Controllers\Training\TrainingTypeController::class, 'update'])
                ->middleware('permission:training.td_kpi.training_types.update')
                ->name('training-types.update');
            Route::delete('training-types/{trainingType}', [\App\Http\Controllers\Training\TrainingTypeController::class, 'destroy'])
                ->middleware('permission:training.td_kpi.training_types.delete')
                ->name('training-types.destroy');

            Route::get('recurring-modules', [\App\Http\Controllers\Training\RecurringTrainingModuleController::class, 'index'])
                ->middleware('permission:training.recurring_modules.view')
                ->name('recurring-modules.index');
            Route::get('recurring-modules/create', [\App\Http\Controllers\Training\RecurringTrainingModuleController::class, 'create'])
                ->middleware('permission:training.recurring_modules.create')
                ->name('recurring-modules.create');
            Route::post('recurring-modules', [\App\Http\Controllers\Training\RecurringTrainingModuleController::class, 'store'])
                ->middleware('permission:training.recurring_modules.create')
                ->name('recurring-modules.store');
            Route::get('recurring-modules/{recurringTrainingModule}/edit', [\App\Http\Controllers\Training\RecurringTrainingModuleController::class, 'edit'])
                ->middleware('permission:training.recurring_modules.update')
                ->name('recurring-modules.edit');
            Route::put('recurring-modules/{recurringTrainingModule}', [\App\Http\Controllers\Training\RecurringTrainingModuleController::class, 'update'])
                ->middleware('permission:training.recurring_modules.update')
                ->name('recurring-modules.update');
            Route::delete('recurring-modules/{recurringTrainingModule}', [\App\Http\Controllers\Training\RecurringTrainingModuleController::class, 'destroy'])
                ->middleware('permission:training.recurring_modules.delete')
                ->name('recurring-modules.destroy');

            Route::get('assessments', [\App\Http\Controllers\Training\TdKpiAssessmentController::class, 'index'])
                ->middleware('permission:training.td_kpi.assessments.view')
                ->name('assessments.index');
            Route::get('assessments/create', [\App\Http\Controllers\Training\TdKpiAssessmentController::class, 'create'])
                ->middleware('permission:training.td_kpi.assessments.create')
                ->name('assessments.create');
            Route::post('assessments', [\App\Http\Controllers\Training\TdKpiAssessmentController::class, 'store'])
                ->middleware('permission:training.td_kpi.assessments.create')
                ->name('assessments.store');
            Route::get('assessments/{assessment}/edit', [\App\Http\Controllers\Training\TdKpiAssessmentController::class, 'edit'])
                ->middleware('permission:training.td_kpi.assessments.update')
                ->name('assessments.edit');
            Route::put('assessments/{assessment}', [\App\Http\Controllers\Training\TdKpiAssessmentController::class, 'update'])
                ->middleware('permission:training.td_kpi.assessments.update')
                ->name('assessments.update');
            Route::delete('assessments/{assessment}', [\App\Http\Controllers\Training\TdKpiAssessmentController::class, 'destroy'])
                ->middleware('permission:training.td_kpi.assessments.delete')
                ->name('assessments.destroy');
        });
    });
});

// Standalone API Gateway matching https://kaldisbunnaet.com/api/api.php?endpoint=...&api_key=...
Route::middleware(\App\Http\Middleware\FormsApiAuthMiddleware::class)->group(function () {
    Route::any('/api/api.php', [\App\Http\Controllers\FormApiController::class, 'apiPhpGateway']);
    Route::any('/api.php', [\App\Http\Controllers\FormApiController::class, 'apiPhpGateway']);
});

require __DIR__ . '/settings.php';
require __DIR__ . '/budget.php';
require __DIR__ . '/auth.php';
