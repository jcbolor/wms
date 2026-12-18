<?php

use App\Enums\Permission;
use App\Http\Controllers\Api\ApprovalRuleController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\UserController;
use App\Http\Resources\CurrentUserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'customer'])->group(function () {
    Route::get('/user', fn (Request $request) => new CurrentUserResource($request->user()->load(['customer', 'roles'])));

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
        Route::put('/approval-rules/{approval_rule}', [ApprovalRuleController::class, 'update'])->name('approval-rules.update');
        Route::delete('/approval-rules/{approval_rule}', [ApprovalRuleController::class, 'destroy'])->name('approval-rules.destroy');
    });

    Route::get('/audit-log', AuditLogController::class)->middleware('can:'.Permission::AuditLogView->value)->name('audit-log.index');
});
