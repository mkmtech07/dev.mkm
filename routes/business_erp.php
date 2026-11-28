<?php

use App\Http\Controllers\Admin\Erp\ApprovalController;
use App\Http\Controllers\Admin\Erp\AssetController;
use App\Http\Controllers\Admin\Erp\BudgetController;
use App\Http\Controllers\Admin\Erp\DashboardController;
use App\Http\Controllers\Admin\Erp\IntegrationHealthController;
use App\Http\Controllers\Admin\Erp\ProcurementController;
use App\Http\Controllers\Admin\Erp\ProjectController;
use App\Http\Controllers\Admin\Erp\ReminderController;
use App\Http\Controllers\Admin\Erp\ReportController;
use App\Http\Controllers\Admin\Erp\SettingsController;
use App\Http\Middleware\RequireBusinessModule;
use App\Models\Tenant;
use App\Services\ModuleEntitlements;
use App\Services\Erp\OperationsAccess;
use App\Services\Erp\PrivateAttachments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('erp')->name('erp.')->middleware(RequireBusinessModule::class.':'.ModuleEntitlements::ERP)->group(function (): void {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('api/dashboard', [DashboardController::class, 'data'])->name('api.dashboard');
    Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals');
    Route::post('approvals/{kind}/{record}', [ApprovalController::class, 'decide'])
        ->whereIn('kind', ['leave', 'attendance', 'budget', 'pos_discount'])->whereNumber('record')->name('approvals.decide');
    Route::get('health', IntegrationHealthController::class)->name('health');
    Route::get('budgets', [BudgetController::class, 'index'])->name('budgets');
    Route::get('budgets/{record}', [BudgetController::class, 'index'])->whereNumber('record')->name('budgets.show');
    Route::post('budgets', [BudgetController::class, 'prepare'])->name('budgets.store');
    Route::post('budgets/{record}/revisions', [BudgetController::class, 'prepare'])->whereNumber('record')->name('budgets.revise');
    Route::post('budgets/{record}/transition/{action}', [BudgetController::class, 'transition'])->whereNumber('record')
        ->whereIn('action', ['submit', 'withdraw', 'approved', 'rejected', 'activate'])->name('budgets.transition');
    Route::post('cost-centers/{record?}', [BudgetController::class, 'center'])->whereNumber('record')->name('cost-centers.save');
    Route::post('cost-centers/{record}/allocate', [BudgetController::class, 'allocate'])->whereNumber('record')->name('cost-centers.allocate');
    Route::get('projects', [ProjectController::class, 'index'])->name('projects');
    Route::post('projects', [ProjectController::class, 'create'])->name('projects.store');
    Route::get('projects/{record}', [ProjectController::class, 'show'])->whereNumber('record')->name('projects.show');
    Route::post('projects/{record}/{action}', [ProjectController::class, 'change'])->whereNumber('record')
        ->whereIn('action', ['assign', 'remove', 'status', 'link', 'milestone', 'task', 'comment', 'attach'])->name('projects.change');
    Route::post('projects/{record}/tasks/{task}/{action}', [ProjectController::class, 'task'])->whereNumber(['record', 'task'])
        ->whereIn('action', ['dependency', 'reassign', 'status', 'crm'])->name('projects.task');
    Route::get('assets', [AssetController::class, 'index'])->name('assets');
    Route::get('assets/{record}', [AssetController::class, 'index'])->whereNumber('record')->name('assets.show');
    Route::post('assets', [AssetController::class, 'register'])->name('assets.store');
    Route::post('assets/categories', [AssetController::class, 'category'])->name('assets.category');
    Route::post('assets/{record}/{action}', [AssetController::class, 'change'])->whereNumber('record')
        ->whereIn('action', ['transfer', 'assignment', 'condition', 'maintenance', 'warranty', 'status', 'disposal', 'review', 'attach'])->name('assets.change');
    Route::middleware(RequireBusinessModule::class.':accounting')->group(function (): void {
        Route::get('depreciation/{record}', [AssetController::class, 'period'])->whereNumber('record')->name('depreciation.show');
        Route::post('depreciation/{record}/post', [AssetController::class, 'post'])->whereNumber('record')->name('depreciation.post');
    });
    Route::get('attachments/{record}', function (Request $request, OperationsAccess $access, PrivateAttachments $documents, Tenant $tenant, int $record) {
        return $documents->download($access->context($request, 'projects'), $record);
    })->whereNumber('record')->name('attachments.download');
    Route::get('settings', [SettingsController::class, 'index'])->name('settings');
    Route::post('settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('reports', [ReportController::class, 'index'])->name('reports');
    Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('reminders', [ReminderController::class, 'index'])->name('reminders');
    Route::post('reminders/{record}/read', [ReminderController::class, 'mark'])->whereNumber('record')->name('reminders.read');
    Route::middleware(RequireBusinessModule::class.':purchases')->group(function (): void {
        Route::get('procurement', [ProcurementController::class, 'index'])->name('procurement');
        Route::get('requisitions', [ProcurementController::class, 'requisitions'])->name('requisitions');
        Route::get('requisitions/{record}', [ProcurementController::class, 'requisitions'])->whereNumber('record')->name('requisitions.show');
        Route::post('requisitions', [ProcurementController::class, 'store'])->name('requisitions.store');
        Route::post('requisitions/{record}/convert', [ProcurementController::class, 'convert'])->whereNumber('record')->name('requisitions.convert');
    });
});
