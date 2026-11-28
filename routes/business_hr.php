<?php

use App\Http\Controllers\Admin\Hr\DirectoryController;
use App\Http\Controllers\Admin\Hr\EmployeePortalController;
use App\Http\Controllers\Admin\Hr\LeaveController;
use App\Http\Controllers\Admin\Hr\ReportController;
use App\Http\Controllers\Admin\Hr\TimeController;
use App\Http\Middleware\RequireBusinessModule;
use App\Services\ModuleEntitlements;
use Illuminate\Support\Facades\Route;

Route::prefix('hr')->name('hr.')->middleware(RequireBusinessModule::class.':'.ModuleEntitlements::HR)
    ->where(['id' => '[0-9]+', 'document' => '[0-9]+'])->group(function (): void {
        Route::get('/', [ReportController::class, 'dashboard'])->name('dashboard');
        Route::get('employees', [DirectoryController::class, 'index'])->name('employees.index');
        Route::get('employees/export', [DirectoryController::class, 'index'])->name('employees.export');
        Route::get('api/employees', [DirectoryController::class, 'index'])->name('api.employees');
        Route::get('employees/create', [DirectoryController::class, 'form'])->name('employees.create');
        Route::get('employees/{id}', [DirectoryController::class, 'form'])->name('employees.edit');
        Route::post('employees/{id?}', [DirectoryController::class, 'save'])->name('employees.save');
        Route::post('employees/{id}/documents', [DirectoryController::class, 'upload'])->name('employees.upload');
        Route::get('employees/{id}/documents/{document}', [DirectoryController::class, 'download'])->name('employees.download');
        Route::get('directory/{kind}', [DirectoryController::class, 'categories'])->whereIn('kind', ['departments', 'designations'])->name('categories');
        Route::post('directory/{kind}/{id?}', [DirectoryController::class, 'saveCategory'])->whereIn('kind', ['departments', 'designations'])->name('category.save');
        Route::get('settings', [DirectoryController::class, 'settings'])->name('settings');
        Route::post('settings', [DirectoryController::class, 'saveSettings'])->name('settings.save');
        Route::get('settings/profile-corrections', [EmployeePortalController::class, 'corrections'])->name('profile.corrections');
        Route::post('settings/profile-corrections/{id}', [EmployeePortalController::class, 'decideCorrection'])->name('profile.decide');
        Route::get('shifts', [TimeController::class, 'shifts'])->name('shifts');
        Route::post('shifts', [TimeController::class, 'saveShift'])->name('shifts.save');
        Route::post('shifts/{id}/state', [TimeController::class, 'shiftState'])->name('shifts.state');
        Route::post('shifts/assignments', [TimeController::class, 'assign'])->name('shifts.assign');
        Route::post('shifts/assignments/{id}/cancel', [TimeController::class, 'cancelAssignment'])->name('shifts.assignment.cancel');
        Route::get('holidays', [TimeController::class, 'holidays'])->name('holidays');
        Route::post('holidays', [TimeController::class, 'saveHoliday'])->name('holidays.save');
        Route::get('attendance', [TimeController::class, 'index'])->name('attendance');
        Route::post('attendance', [TimeController::class, 'manual'])->name('attendance.manual');
        Route::post('attendance/{id}/correct', [TimeController::class, 'correction'])->name('attendance.correct');
        Route::get('attendance-corrections', [TimeController::class, 'corrections'])->name('attendance.corrections');
        Route::post('attendance-corrections/{id}', [TimeController::class, 'decide'])->name('attendance.decide');
        Route::get('leave', [LeaveController::class, 'index'])->name('leave');
        Route::post('leave', [LeaveController::class, 'submit'])->name('leave.submit');
        Route::post('leave/{id}', [LeaveController::class, 'decide'])->name('leave.decide');
        Route::get('leave-balances', [LeaveController::class, 'balances'])->name('leave.balances');
        Route::post('leave-balances', [LeaveController::class, 'allocate'])->name('leave.allocate');
        Route::get('settings/leave-types', [LeaveController::class, 'types'])->name('leave.types');
        Route::post('settings/leave-types/{id?}', [LeaveController::class, 'saveType'])->name('leave.type.save');
        Route::get('reports/{report?}', [ReportController::class, 'report'])
            ->whereIn('report', ['headcount', 'attendance', 'late-early', 'overtime', 'leave-utilization', 'leave-balances'])->name('reports');

        Route::prefix('me')->name('me.')->group(function (): void {
            Route::get('/', [EmployeePortalController::class, 'index'])->name('index');
            Route::post('profile-correction', [EmployeePortalController::class, 'requestCorrection'])->name('profile.correct');
            Route::post('clock/{action}', [TimeController::class, 'clock'])->whereIn('action', ['in', 'out'])->middleware('throttle:20,1')->name('clock');
            Route::post('attendance/{id}/correct', [TimeController::class, 'correction'])->name('attendance.correct');
            Route::post('leave', [LeaveController::class, 'submit'])->name('leave.submit');
            Route::post('leave/{id}/cancel', [LeaveController::class, 'decide'])->name('leave.cancel');
        });
    });
