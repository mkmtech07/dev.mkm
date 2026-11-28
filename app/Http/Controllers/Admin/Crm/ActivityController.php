<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Accounting\SupportingDocuments;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmActivities;
use App\Services\Crm\CrmHistory;
use App\Services\Crm\CrmSales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityController extends Controller
{
    public function __construct(private readonly CrmAccess $access, private readonly CrmSales $sales,
        private readonly CrmActivities $activities, private readonly CrmHistory $history) {}

    public function form(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'write');
        $assignees = $this->assignees($tenant->id, $context->requireBranch()->id);
        $related = $request->validate(['customer_id' => 'nullable|integer|min:1', 'lead_id' => 'nullable|integer|min:1', 'opportunity_id' => 'nullable|integer|min:1']);

        return view('admin.business.crm.activity-form', compact('tenant', 'assignees', 'related'));
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $activity = $this->access->write($request, fn ($context) => $this->activities->save($context, $request->validate([
            'customer_id' => 'nullable|integer|min:1', 'lead_id' => 'nullable|integer|min:1', 'opportunity_id' => 'nullable|integer|min:1',
            'assigned_user_id' => 'required|integer|min:1', 'kind' => ['required', Rule::in(array_keys(CrmActivities::KINDS))],
            'priority' => ['required', Rule::in(CrmSales::PRIORITIES)], 'subject' => 'required|string|max:160', 'description' => 'nullable|string|max:3000',
            'direction' => 'nullable|in:incoming,outgoing', 'attachment' => SupportingDocuments::RULE,
            'scheduled_at' => 'required|date_format:Y-m-d\TH:i', 'due_at' => 'required|date_format:Y-m-d\TH:i',
        ]), $request->file('attachment')));

        return to_route('admin.business.crm.activity.show', [$tenant, $activity->id])->with('success', 'Activity scheduled.');
    }

    public function show(Request $request, Tenant $tenant, int $id): View
    {
        $context = $this->access->context($request);
        $record = $this->sales->record($context, 'crm_activities', $id);
        $history = $this->history->rows('activity', $record)->simplePaginate(15);
        $enabled = $this->access->enabled($context) && $context->branch !== null;
        $assignees = $enabled ? $this->assignees($tenant->id, $record->branch_id) : collect();

        return view('admin.business.crm.activity-detail', compact('tenant', 'record', 'history', 'enabled', 'assignees'));
    }

    public function change(Request $request, Tenant $tenant, int $id, string $action): RedirectResponse
    {
        $this->access->write($request, fn ($context) => $this->activities->change($context, $id, $action, $request->validate([
            'version' => 'required|integer|min:1', 'note' => in_array($action, ['complete', 'cancel'], true) ? 'required|string|max:500' : 'nullable|string|max:500',
            ...($action === 'reschedule' ? ['scheduled_at' => 'required|date_format:Y-m-d\TH:i', 'due_at' => 'required|date_format:Y-m-d\TH:i'] : []),
            ...($action === 'assign' ? ['assigned_user_id' => 'required|integer|min:1'] : []),
        ])));

        return back()->with('success', 'Activity updated.');
    }

    public function download(Request $request, Tenant $tenant, int $id): StreamedResponse
    {
        $record = $this->sales->record($this->access->context($request), 'crm_activities', $id);
        $directory = $record->attachment ? dirname($record->attachment) : '';
        abort_unless(preg_match('~\Acrm-activity/'.$tenant->id.'/[a-f0-9-]{36}\z~', $directory) === 1, 404);

        return SupportingDocuments::download($record->attachment, $directory, 'crm-activity-'.$id);
    }

    private function assignees(int $tenant, int $branch): \Illuminate\Support\Collection
    {
        return $this->access->assignees($tenant, $branch)->join('users', 'users.id', '=', 'member.user_id')->orderBy('users.name')->get(['users.id', 'users.name']);
    }
}
