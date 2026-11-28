<?php

use App\Http\Controllers\Admin\Crm\ActivityController;
use App\Http\Controllers\Admin\Crm\CampaignController;
use App\Http\Controllers\Admin\Crm\CustomerController;
use App\Http\Controllers\Admin\Crm\SalesController;
use App\Http\Controllers\Admin\Crm\SettingsController;
use App\Http\Controllers\Admin\Crm\SupportController;
use App\Http\Controllers\Admin\Crm\SupportSettingsController;
use App\Http\Controllers\Admin\Crm\TargetController;
use App\Http\Controllers\Admin\Crm\TransactionReportController;
use App\Http\Controllers\Admin\Crm\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('crm')->name('crm.')->where(['id' => '[0-9]+', 'pipeline' => '[0-9]+'])->group(function (): void {
    Route::get('/', [WorkspaceController::class, 'dashboard'])->name('dashboard');
    Route::prefix('support')->name('support.')->whereNumber(['message'])->group(function (): void {
        Route::get('/', [SupportController::class, 'index'])->name('index');
        Route::get('reports', [SupportController::class, 'index'])->name('reports');
        Route::get('export', [SupportController::class, 'export'])->name('export');
        Route::get('create', [SupportController::class, 'create'])->name('create');
        Route::post('/', [SupportController::class, 'store'])->middleware('throttle:30,1,crm-support')->name('store');
        Route::get('settings', [SupportSettingsController::class, 'index'])->name('settings');
        Route::post('settings/initialize', [SupportSettingsController::class, 'initialize'])->name('initialize');
        Route::post('settings', [SupportSettingsController::class, 'save'])->name('save');
        Route::post('categories/{id?}', [SupportSettingsController::class, 'category'])->name('category');
        Route::get('{id}', [SupportController::class, 'show'])->name('show');
        Route::post('{id}/replies', [SupportController::class, 'reply'])->middleware('throttle:30,1,crm-support')->name('reply');
        Route::get('{id}/attachments/{message}', [SupportController::class, 'download'])->name('attachment');
        Route::post('{id}/{action}', [SupportController::class, 'change'])->whereIn('action', ['assign', 'status', 'priority', 'escalate'])->name('change');
    });
    Route::get('reports', [WorkspaceController::class, 'dashboard'])->name('reports');
    Route::get('reports/attribution', [TransactionReportController::class, 'attribution'])->name('attribution');
    Route::get('reports/retention', [TransactionReportController::class, 'retention'])->name('retention');
    Route::get('pipeline', [WorkspaceController::class, 'board'])->name('board');
    Route::get('calendar', [WorkspaceController::class, 'listing'])->defaults('kind', 'activities')->name('calendar');
    Route::get('reminders', [WorkspaceController::class, 'inbox'])->name('inbox');
    Route::post('reminders/{id}/read', [WorkspaceController::class, 'markRead'])->name('reminder.read');
    Route::get('settings', [SettingsController::class, 'index'])->name('settings');
    Route::post('settings/initialize', [SettingsController::class, 'initialize'])->name('initialize');
    Route::post('settings/sources/{id?}', [SettingsController::class, 'source'])->name('source.save');
    Route::post('settings/pipelines/{id?}', [SettingsController::class, 'pipeline'])->name('pipeline.save');
    Route::post('settings/pipelines/{pipeline}/stages/{id?}', [SettingsController::class, 'stage'])->name('stage.save');
    Route::get('segments', [CustomerController::class, 'segments'])->name('segments');
    Route::post('segments/{id?}', [CustomerController::class, 'segment'])->name('segment.save');
    Route::post('settings/tags/{id?}', [CustomerController::class, 'tag'])->name('tag.save');
    Route::post('customers/{id}/consent', [CustomerController::class, 'consent'])->name('customer.consent');
    Route::post('customers/{id}/tags', [CustomerController::class, 'assignments'])->name('customer.tags');
    Route::get('campaigns', [CampaignController::class, 'index'])->name('campaigns');
    Route::post('campaigns', [CampaignController::class, 'store'])->name('campaign.store');
    Route::get('campaigns/{id}', [CampaignController::class, 'show'])->name('campaign.show');
    Route::post('campaigns/{id}/state', [CampaignController::class, 'transition'])->name('campaign.transition');
    Route::post('campaigns/{id}/link', [CampaignController::class, 'link'])->name('campaign.link');
    Route::get('campaigns/{id}/export', [CampaignController::class, 'export'])->name('campaign.export');
    Route::get('targets', [TargetController::class, 'index'])->name('targets');
    Route::post('targets', [TargetController::class, 'save'])->name('target.save');
    Route::get('activities/create', [ActivityController::class, 'form'])->name('activity.create');
    Route::post('activities', [ActivityController::class, 'store'])->name('activity.store');
    Route::get('activities/{id}', [ActivityController::class, 'show'])->name('activity.show');
    Route::get('activities/{id}/attachment', [ActivityController::class, 'download'])->name('activity.attachment');
    Route::post('activities/{id}/{action}', [ActivityController::class, 'change'])
        ->whereIn('action', ['complete', 'cancel', 'reschedule', 'assign'])->name('activity.change');
    Route::post('leads/{id}/state', [SalesController::class, 'state'])->name('lead.state');
    Route::post('leads/{id}/convert', [SalesController::class, 'convert'])->name('lead.convert');
    Route::post('opportunities/{id}/move', [SalesController::class, 'move'])->name('opportunity.move');
    Route::post('opportunities/{id}/quote', [SalesController::class, 'quote'])->name('opportunity.quote');
    Route::whereIn('kind', ['leads', 'opportunities', 'activities'])->group(function (): void {
        Route::get('{kind}', [WorkspaceController::class, 'listing'])->name('list');
        Route::get('{kind}/export', [WorkspaceController::class, 'export'])->name('export');
    });
    Route::whereIn('kind', ['leads', 'opportunities'])->group(function (): void {
        Route::get('{kind}/create', [SalesController::class, 'form'])->name('create');
        Route::get('{kind}/{id}/edit', [SalesController::class, 'form'])->name('edit');
        Route::get('{kind}/{id}', [SalesController::class, 'show'])->name('record');
        Route::post('{kind}/{id?}', [SalesController::class, 'save'])->name('save');
    });
});
