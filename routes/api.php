<?php

use App\Http\Controllers\ManagerController;
use App\Http\Controllers\PowerBiRawController;
use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

// Power BI endpoints secured by API key middleware (raw-only, no pagination)
Route::middleware('powerbi')->group(function () {
    // Raw table access (whitelisted tables only)
    Route::get('/powerbi/raw', [PowerBiRawController::class, 'index']);
    Route::get('/powerbi/raw/{table}', [PowerBiRawController::class, 'table']);
});

// Departments by branch endpoint (for dynamic dropdowns)
Route::middleware('auth')->group(function () {
    Route::get('/departments/by-branch', [ManagerController::class, 'departmentsByBranch'])->name('api.departments.byBranch');
});

// Telegram Webhook Endpoints (Dedicated for Helpdesk, Budget, Memo, Pre-Order, and Dynamic Bots)
Route::post('/telegram/webhook', [TelegramWebhookController::class, 'handleHelpdesk']);
Route::post('/telegram/helpdesk-webhook', [TelegramWebhookController::class, 'handleHelpdesk']);
Route::post('/telegram/budget-webhook', [TelegramWebhookController::class, 'handleBudget']);
Route::post('/telegram/memo-webhook', [TelegramWebhookController::class, 'handleMemo']);
Route::post('/telegram/pre-order-webhook', [TelegramWebhookController::class, 'handlePreOrderBot']);
Route::post('/telegram/training-webhook', [TelegramWebhookController::class, 'handleTraining']);
Route::post('/telegram/kaldis-communication', [TelegramWebhookController::class, 'handleKaldisCommunication']);
Route::post('/telegram/webhook/training', [TelegramWebhookController::class, 'handleTraining']);
Route::post('/telegram/webhook/{slug}', [TelegramWebhookController::class, 'handleDynamicWebhook']);

// Telegram MiniApp Public API Endpoints
Route::get('/pre-orders/miniapp/data', [\App\Http\Controllers\PreOrderMiniAppApiController::class, 'getData']);
Route::post('/pre-orders/miniapp/order', [\App\Http\Controllers\PreOrderMiniAppApiController::class, 'storeOrder']);
Route::get('/pre-orders/miniapp/status', [\App\Http\Controllers\PreOrderMiniAppApiController::class, 'getOrderStatus']);

// Forms API Endpoints for external consumption and analysis (Secured by FormsApiAuthMiddleware: API key or session/token)
Route::prefix('forms')->middleware('forms.api')->group(function () {
    Route::get('/', [\App\Http\Controllers\FormApiController::class, 'index']);
    Route::get('/analytics', [\App\Http\Controllers\FormApiController::class, 'analytics']);
    Route::get('/submissions', [\App\Http\Controllers\FormApiController::class, 'submissions']);
    Route::get('/answers', [\App\Http\Controllers\FormApiController::class, 'answers']);
    Route::get('/sections', [\App\Http\Controllers\FormApiController::class, 'sections']);
    Route::get('/{id}', [\App\Http\Controllers\FormApiController::class, 'show'])->whereNumber('id');
    Route::get('/{id}/submissions', [\App\Http\Controllers\FormApiController::class, 'submissions'])->whereNumber('id');
    Route::get('/{id}/answers', [\App\Http\Controllers\FormApiController::class, 'answers'])->whereNumber('id');
    Route::get('/{id}/sections', [\App\Http\Controllers\FormApiController::class, 'sections'])->whereNumber('id');
    Route::get('/{id}/analytics', [\App\Http\Controllers\FormApiController::class, 'analytics'])->whereNumber('id');
});

// Standalone API Gateway matching https://systems.kaldisbunnaet.com/api/api.php?endpoint=...&api_key=...
Route::middleware('forms.api')->group(function () {
    Route::any('/api.php', [\App\Http\Controllers\FormApiController::class, 'apiPhpGateway']);
    Route::get('/reports/checklist-summary', [\App\Http\Controllers\ChecklistSummaryReportController::class, 'api']);
    Route::get('/reports/checklist-summary.json', [\App\Http\Controllers\ChecklistSummaryReportController::class, 'api']);
    Route::get('/reports/shoppers-summary', [\App\Http\Controllers\ShoppersSummaryReportController::class, 'api']);
    Route::get('/reports/shoppers-summary.json', [\App\Http\Controllers\ShoppersSummaryReportController::class, 'api']);
    Route::get('/reports/tickets', [\App\Http\Controllers\TicketApiController::class, 'index']);
    Route::get('/reports/tickets.json', [\App\Http\Controllers\TicketApiController::class, 'index']);
    Route::get('/tickets', [\App\Http\Controllers\TicketApiController::class, 'index']);
    Route::get('/tickets.json', [\App\Http\Controllers\TicketApiController::class, 'index']);
    Route::get('/tickets/{id}', [\App\Http\Controllers\TicketApiController::class, 'show'])->whereNumber('id');
});

// KPI Library API Endpoints (Secured by FormsApiAuthMiddleware: API key or session/token)
Route::prefix('kpi-library')->middleware('forms.api')->group(function () {
    Route::get('/', [\App\Http\Controllers\KpiLibraryApiController::class, 'index']);
    Route::post('/', [\App\Http\Controllers\KpiLibraryApiController::class, 'store']);
    Route::get('/meta', [\App\Http\Controllers\KpiLibraryApiController::class, 'meta']);
    Route::get('/roles', [\App\Http\Controllers\KpiLibraryApiController::class, 'roles']);
    Route::post('/roles', [\App\Http\Controllers\KpiLibraryApiController::class, 'storeRole']);
    Route::get('/items', [\App\Http\Controllers\KpiLibraryApiController::class, 'items']);
    Route::post('/items', [\App\Http\Controllers\KpiLibraryApiController::class, 'storeItem']);
    Route::get('/{id}', [\App\Http\Controllers\KpiLibraryApiController::class, 'show']);
    Route::match(['put', 'patch'], '/{id}', [\App\Http\Controllers\KpiLibraryApiController::class, 'update']);
    Route::delete('/{id}', [\App\Http\Controllers\KpiLibraryApiController::class, 'destroy']);
    Route::post('/{id}/forms', [\App\Http\Controllers\KpiLibraryApiController::class, 'attachForms']);
    Route::delete('/{id}/forms', [\App\Http\Controllers\KpiLibraryApiController::class, 'detachForms']);
});

// Plural alias /api/kpi-libraries
Route::prefix('kpi-libraries')->middleware('forms.api')->group(function () {
    Route::get('/', [\App\Http\Controllers\KpiLibraryApiController::class, 'index']);
    Route::post('/', [\App\Http\Controllers\KpiLibraryApiController::class, 'store']);
    Route::get('/meta', [\App\Http\Controllers\KpiLibraryApiController::class, 'meta']);
    Route::get('/roles', [\App\Http\Controllers\KpiLibraryApiController::class, 'roles']);
    Route::post('/roles', [\App\Http\Controllers\KpiLibraryApiController::class, 'storeRole']);
    Route::get('/items', [\App\Http\Controllers\KpiLibraryApiController::class, 'items']);
    Route::post('/items', [\App\Http\Controllers\KpiLibraryApiController::class, 'storeItem']);
    Route::get('/{id}', [\App\Http\Controllers\KpiLibraryApiController::class, 'show']);
    Route::match(['put', 'patch'], '/{id}', [\App\Http\Controllers\KpiLibraryApiController::class, 'update']);
    Route::delete('/{id}', [\App\Http\Controllers\KpiLibraryApiController::class, 'destroy']);
    Route::post('/{id}/forms', [\App\Http\Controllers\KpiLibraryApiController::class, 'attachForms']);
    Route::delete('/{id}/forms', [\App\Http\Controllers\KpiLibraryApiController::class, 'detachForms']);
});
