<?php

use App\Enums\Permission;
use App\Http\Controllers\Api\ApprovalController;
use App\Http\Controllers\Api\ApprovalRuleController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\CalendarController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\Inbound\PutawayController;
use App\Http\Controllers\Api\Inbound\ReceiptController;
use App\Http\Controllers\Api\Inventory\AdjustmentController;
use App\Http\Controllers\Api\Inventory\CycleCountController;
use App\Http\Controllers\Api\Inventory\StockController;
use App\Http\Controllers\Api\Inventory\TransferController;
use App\Http\Controllers\Api\MasterData\LocationController;
use App\Http\Controllers\Api\MasterData\ProductController;
use App\Http\Controllers\Api\MasterData\SkuController;
use App\Http\Controllers\Api\MasterData\SkuLookupController;
use App\Http\Controllers\Api\MasterData\WarehouseController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\Outbound\StockRequestController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\PushSubscriptionController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\Returns\StockReturnController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\ScanController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\Settings\AdjustmentReasonController;
use App\Http\Controllers\Api\Settings\RetailStoreController;
use App\Http\Controllers\Api\Settings\SettingsController;
use App\Http\Controllers\Api\Settings\SupplierController;
use App\Http\Controllers\Api\Settings\UnitController;
use App\Http\Controllers\Api\SuggestionController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\UserNotificationController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Resources\CurrentUserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'customer'])->group(function () {
    Route::get('/user', fn (Request $request) => new CurrentUserResource($request->user()->load(['customer', 'roles'])));
    Route::put('/user/password', [PasswordController::class, 'update'])->middleware('throttle:6,1')->name('user.password');

    Route::get('/users', [UserController::class, 'index'])->middleware('can:'.Permission::UsersView->value)->name('users.index');
    Route::get('/users/{user}', [UserController::class, 'show'])->middleware('can:'.Permission::UsersView->value)->name('users.show');
    Route::post('/users', [UserController::class, 'store'])->middleware('can:'.Permission::UsersManage->value)->name('users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('can:'.Permission::UsersManage->value)->name('users.update');

    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::middleware('can:'.Permission::RolesManage->value)->group(function () {
        Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
    });
    Route::get('/permissions', PermissionController::class)->middleware('can:'.Permission::RolesView->value)->name('permissions.index');

    Route::get('/approval-rules', [ApprovalRuleController::class, 'index'])->middleware('can:'.Permission::ApprovalRulesView->value)->name('approval-rules.index');
    Route::middleware('can:'.Permission::ApprovalRulesManage->value)->group(function () {
        Route::post('/approval-rules', [ApprovalRuleController::class, 'store'])->name('approval-rules.store');
        Route::post('/approval-rules/starter', [ApprovalRuleController::class, 'starter'])->name('approval-rules.starter');
        Route::put('/approval-rules/{approval_rule}', [ApprovalRuleController::class, 'update'])->name('approval-rules.update');
        Route::delete('/approval-rules/{approval_rule}', [ApprovalRuleController::class, 'destroy'])->name('approval-rules.destroy');
    });

    Route::get('/audit-log', AuditLogController::class)->middleware('can:'.Permission::AuditLogView->value)->name('audit-log.index');

    // Master data
    Route::get('/scan', ScanController::class)->name('scan');
    Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
    Route::get('/skus', SkuLookupController::class)->name('skus.lookup');
    Route::middleware('can:'.Permission::MasterDataView->value)->group(function () {
        Route::get('/warehouses/{warehouse}/locations', [LocationController::class, 'index'])->name('locations.index');
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    });
    Route::middleware('can:'.Permission::MasterDataManage->value)->group(function () {
        Route::post('/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
        Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->name('warehouses.update');
        Route::post('/warehouses/{warehouse}/locations', [LocationController::class, 'store'])->name('locations.store');
        Route::put('/locations/{location}', [LocationController::class, 'update'])->name('locations.update');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::post('/products/{product}/skus', [SkuController::class, 'store'])->name('skus.store');
        Route::put('/skus/{sku}', [SkuController::class, 'update'])->name('skus.update');
    });
    Route::middleware('can:'.Permission::ImportsRun->value)->group(function () {
        Route::get('/imports/{type}/template', [ImportController::class, 'template'])->name('imports.template');
        Route::post('/imports/{type}', [ImportController::class, 'store'])->name('imports.store');
    });

    // Settings: lookups are readable by everyone in the company; changes need the settings permission.
    Route::get('/units', [UnitController::class, 'index'])->name('units.index');
    Route::get('/stores', [RetailStoreController::class, 'index'])->name('stores.index');
    Route::get('/adjustment-reasons', [AdjustmentReasonController::class, 'index'])->name('adjustment-reasons.index');
    Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
    Route::get('/suggestions/{field}', SuggestionController::class)->middleware('throttle:120,1')->name('suggestions');
    Route::middleware('can:'.Permission::SettingsManage->value)->group(function () {
        Route::post('/units', [UnitController::class, 'store'])->name('units.store');
        Route::put('/units/{unitOfMeasure}', [UnitController::class, 'update'])->name('units.update');
        Route::post('/stores', [RetailStoreController::class, 'store'])->name('stores.store');
        Route::put('/stores/{store}', [RetailStoreController::class, 'update'])->name('stores.update');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::post('/adjustment-reasons', [AdjustmentReasonController::class, 'store'])->name('adjustment-reasons.store');
        Route::put('/adjustment-reasons/{adjustmentReason}', [AdjustmentReasonController::class, 'update'])->name('adjustment-reasons.update');
        Route::get('/settings', [SettingsController::class, 'show'])->name('settings.show');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    });

    // Inbound: receiving
    Route::get('/receipts', [ReceiptController::class, 'index'])->name('receipts.index');
    Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
    Route::middleware('can:'.Permission::ReceivingPerform->value)->group(function () {
        Route::post('/receipts', [ReceiptController::class, 'store'])->name('receipts.store');
        Route::put('/receipts/{receipt}', [ReceiptController::class, 'update'])->name('receipts.update');
        Route::post('/receipts/{receipt}/count', [ReceiptController::class, 'count'])->name('receipts.count');
        Route::post('/receipts/{receipt}/cancel', [ReceiptController::class, 'cancel'])->name('receipts.cancel');
    });
    Route::post('/receipts/{receipt}/check', [ReceiptController::class, 'check'])->middleware('can:'.Permission::ReceivingCheck->value)->name('receipts.check');

    // Inbound: put-away
    Route::middleware('can:'.Permission::PutawayPerform->value)->group(function () {
        Route::get('/putaway', [PutawayController::class, 'index'])->name('putaway.index');
        Route::post('/putaway', [PutawayController::class, 'store'])->name('putaway.store');
    });

    // Inventory control
    Route::get('/stock/locations/{location}', [StockController::class, 'location'])->name('stock.location');
    Route::get('/transfers', [TransferController::class, 'index'])->name('transfers.index');
    Route::post('/transfers', [TransferController::class, 'store'])->middleware('can:'.Permission::TransfersRequest->value)->name('transfers.store');
    Route::post('/transfers/{transfer}/perform', [TransferController::class, 'perform'])->middleware('can:'.Permission::TransfersPerform->value)->name('transfers.perform');
    Route::post('/transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->middleware('can:'.Permission::TransfersRequest->value)->name('transfers.cancel');
    Route::get('/adjustments', [AdjustmentController::class, 'index'])->name('adjustments.index');
    Route::post('/adjustments', [AdjustmentController::class, 'store'])->middleware('can:'.Permission::AdjustmentsRequest->value)->name('adjustments.store');
    Route::get('/cycle-counts', [CycleCountController::class, 'index'])->name('cycle-counts.index');
    Route::get('/cycle-counts/{cycleCount}', [CycleCountController::class, 'show'])->name('cycle-counts.show');
    Route::middleware('can:'.Permission::CountsManage->value)->group(function () {
        Route::post('/cycle-counts', [CycleCountController::class, 'store'])->name('cycle-counts.store');
        Route::post('/cycle-counts/{cycleCount}/cancel', [CycleCountController::class, 'cancel'])->name('cycle-counts.cancel');
    });
    Route::middleware('can:'.Permission::CountsPerform->value)->group(function () {
        Route::post('/cycle-counts/{cycleCount}/lines', [CycleCountController::class, 'addLine'])->name('cycle-counts.lines.store');
        Route::post('/cycle-counts/{cycleCount}/count', [CycleCountController::class, 'count'])->name('cycle-counts.count');
        Route::post('/cycle-counts/{cycleCount}/recount', [CycleCountController::class, 'recount'])->name('cycle-counts.recount');
    });

    // Outbound
    Route::get('/stock-requests', [StockRequestController::class, 'index'])->name('stock-requests.index');
    Route::get('/stock-requests/{stockRequest}', [StockRequestController::class, 'show'])->name('stock-requests.show');
    Route::middleware('can:'.Permission::StockRequestsCreate->value)->group(function () {
        Route::post('/stock-requests', [StockRequestController::class, 'store'])->name('stock-requests.store');
        Route::post('/stock-requests/{stockRequest}/cancel', [StockRequestController::class, 'cancel'])->name('stock-requests.cancel');
    });
    Route::post('/stock-requests/{stockRequest}/pick', [StockRequestController::class, 'pick'])->middleware('can:'.Permission::PickingPerform->value)->name('stock-requests.pick');
    Route::middleware('can:'.Permission::PackingPerform->value)->group(function () {
        Route::post('/stock-requests/{stockRequest}/packages', [StockRequestController::class, 'pack'])->name('packages.store');
        Route::delete('/packages/{package}', [StockRequestController::class, 'unpack'])->name('packages.destroy');
    });
    Route::post('/packages/{package}/verify', [StockRequestController::class, 'verify'])->middleware('can:'.Permission::PackingVerify->value)->name('packages.verify');
    Route::post('/stock-requests/{stockRequest}/dispatch', [StockRequestController::class, 'dispatch'])->middleware('can:'.Permission::DispatchPerform->value)->name('stock-requests.dispatch');
    Route::post('/stock-requests/{stockRequest}/shortfall', [StockRequestController::class, 'shortfall'])->middleware('can:'.Permission::AdjustmentsRequest->value)->name('stock-requests.shortfall');
    Route::post('/packages/{package}/receive', [StockRequestController::class, 'receive'])->middleware('can:'.Permission::DeliveriesConfirm->value)->name('packages.receive');

    // Returns
    Route::get('/returns', [StockReturnController::class, 'index'])->name('returns.index');
    Route::get('/returns/{stockReturn}', [StockReturnController::class, 'show'])->name('returns.show');
    Route::middleware('can:'.Permission::ReturnsReceive->value)->group(function () {
        Route::post('/returns', [StockReturnController::class, 'store'])->name('returns.store');
        Route::post('/returns/{stockReturn}/disposition', [StockReturnController::class, 'propose'])->name('returns.propose');
    });

    // Approvals: anyone can open their inbox; whether they may decide is checked per request.
    Route::get('/approvals/inbox', [ApprovalController::class, 'inbox'])->name('approvals.inbox');
    Route::get('/approvals/inbox/count', [ApprovalController::class, 'count'])->name('approvals.count');
    Route::post('/approvals/{approvalRequest}/decide', [ApprovalController::class, 'decide'])->name('approvals.decide');
    Route::get('/approvals', [ApprovalController::class, 'index'])->middleware('can:'.Permission::ApprovalsView->value)->name('approvals.index');

    // Dashboard and reports
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/reports/stock-on-hand', [ReportController::class, 'stockOnHand'])->name('reports.stock-on-hand');
    Route::get('/reports/movements', [ReportController::class, 'movements'])->name('reports.movements');
    Route::get('/reports/discrepancies', [ReportController::class, 'discrepancies'])->name('reports.discrepancies');

    // Top bar
    Route::get('/search', SearchController::class)->middleware('throttle:120,1')->name('search');
    Route::get('/notifications', NotificationController::class)->name('notifications');
    Route::get('/my-notifications', [UserNotificationController::class, 'index'])->name('my-notifications.index');
    Route::post('/my-notifications/read-all', [UserNotificationController::class, 'readAll'])->name('my-notifications.read-all');
    Route::post('/my-notifications/{notification}/read', [UserNotificationController::class, 'read'])->name('my-notifications.read');
    Route::get('/push/key', [PushSubscriptionController::class, 'key'])->name('push.key');
    Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');
    Route::get('/calendar', CalendarController::class)->name('calendar');
});
