<?php

use App\Http\Controllers\Admin\Payroll\ConfigurationController;
use App\Http\Controllers\Admin\Payroll\ReportController;
use App\Http\Controllers\Admin\Payroll\RunController;
use App\Http\Controllers\Admin\Payroll\SettlementController;
use App\Http\Middleware\RequireBusinessModule;
use App\Services\ModuleEntitlements;
use App\Services\Payroll\PayrollReports;
use Illuminate\Support\Facades\Route;

Route::prefix('payroll')->name('payroll.')->where([
    'id' => '[0-9]+', 'run' => '[0-9]+', 'statement' => '[0-9]+', 'event' => '[0-9]+',
    'record' => '[0-9]+', 'line' => '[0-9]+', 'claim' => '[0-9]+', 'input' => '[0-9]+',
])->group(function (): void {
    Route::middleware(RequireBusinessModule::class.':'.ModuleEntitlements::PAYROLL)->group(function (): void {
        Route::get('/', [ReportController::class, 'dashboard'])->name('dashboard');
        Route::get('api/dashboard', [ReportController::class, 'dashboard'])->name('api.dashboard');
        Route::get('api/runs/{run}', [RunController::class, 'show'])->name('api.run');
        Route::get('configuration/{section}', [ConfigurationController::class, 'show'])->whereIn('section', array_keys(ConfigurationController::PAGES))->name('configuration');
        Route::post('configuration/{section}/{id?}', [ConfigurationController::class, 'save'])->whereIn('section', array_keys(ConfigurationController::PAGES))->name('configuration.save');
        Route::get('runs', [RunController::class, 'index'])->name('runs');
        Route::post('runs', [RunController::class, 'create'])->name('run.create');
        Route::get('runs/{run}', [RunController::class, 'show'])->name('run');
        Route::post('runs/{run}/selection', [RunController::class, 'changeSelection'])->name('run.selection');
        Route::post('runs/{run}/inputs', [RunController::class, 'input'])->name('run.input');
        Route::delete('runs/{run}/inputs/{input}', [RunController::class, 'removeInput'])->name('run.input.remove');
        Route::post('runs/{run}/recoveries', [RunController::class, 'reviewRecovery'])->name('run.recovery');
        Route::post('runs/{run}/{action}', [RunController::class, 'transition'])->whereIn('action', ['calculate', 'review', 'approve', 'finalize'])->name('run.transition');
        Route::get('commissions', [RunController::class, 'commissions'])->name('commissions');
        Route::post('commissions/{run}/{claim?}', [RunController::class, 'commissionDecision'])->name('commissions.decide');
        Route::get('statements/{statement}', [SettlementController::class, 'statement'])->name('statement');
        Route::get('payslips/{statement}', [SettlementController::class, 'download'])->name('download');
        Route::post('statements/{statement}/supplement', [SettlementController::class, 'supplement'])->name('supplement');
        Route::post('statements/{statement}/supplement/{decision}', [SettlementController::class, 'decideSupplement'])
            ->whereIn('decision', ['approve', 'reject'])->name('supplement.decide');
        Route::post('financing', [SettlementController::class, 'requestFinancing'])->name('financing.request');
        Route::post('financing/{record}/decision/{decision}', [SettlementController::class, 'financingDecision'])
            ->whereIn('decision', ['approved', 'rejected', 'cancelled'])->name('financing.decide');
        Route::post('financing/{record}/disburse', [SettlementController::class, 'financingMoney'])->defaults('kind', 'disbursement')->name('financing.disburse');
        Route::get('reports/{report?}', [ReportController::class, 'report'])->whereIn('report', array_diff(array_keys(PayrollReports::TITLES), ['ledger']))->name('reports');
        Route::get('payslips', [SettlementController::class, 'obligations'])->defaults('section', 'payslips')->name('payslips');
        Route::prefix('my-hr')->name('me.')->group(function (): void {
            Route::get('/', [SettlementController::class, 'personal'])->name('index');
            Route::get('statements/{statement}', [SettlementController::class, 'personalStatement'])->name('statement');
            Route::get('payslips/{statement}', [SettlementController::class, 'download'])->name('download');
            Route::post('financing', [SettlementController::class, 'requestFinancing'])->name('request');
        });
    });

    // These handlers authorize and resolve an existing finalized or disbursed obligation.
    Route::get('payments', [SettlementController::class, 'obligations'])->name('payments');
    Route::get('payments/{statement}', [SettlementController::class, 'obligation'])->name('obligation');
    Route::post('payments/{statement}/{line?}', [SettlementController::class, 'payment'])->name('payment');
    Route::post('events/{event}/reverse', [SettlementController::class, 'reverseEvent'])->name('event.reverse');
    Route::post('statements/{statement}/reverse', [SettlementController::class, 'reverseStatement'])->name('statement.reverse');
    Route::get('financing/{record?}', [SettlementController::class, 'financing'])->name('financing');
    Route::post('financing/{record}/repay', [SettlementController::class, 'financingMoney'])->defaults('kind', 'repayment')->name('financing.repay');
    Route::get('reconciliation', [ReportController::class, 'report'])->defaults('report', 'ledger')->name('reconciliation');
});
