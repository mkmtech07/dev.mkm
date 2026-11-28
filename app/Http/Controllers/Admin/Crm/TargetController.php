<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmTargetReports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TargetController extends Controller
{
    public function __construct(private readonly CrmAccess $access, private readonly CrmTargetReports $reports) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request);
        $filters = $request->validate(['period' => 'nullable|in:monthly,quarterly', 'assigned_user_id' => 'nullable|integer|min:1',
            'branch_id' => 'nullable|integer|min:1']);
        $targets = $this->reports->scope($context, $filters)
            ->join('users as salesperson', 'salesperson.id', '=', 'crm_sales_targets.assigned_user_id')
            ->join('tenant_branches as branch', 'branch.id', '=', 'crm_sales_targets.branch_id')
            ->select('crm_sales_targets.*', 'salesperson.name as assignee', 'branch.name as branch');

        foreach (['leads', 'opportunities'] as $kind) {
            $targets->selectSub($this->reports->achievement('crm_'.$kind, 'created_at')->selectRaw('COUNT(*)'), $kind.'_created');
        }
        $targets->selectSub($this->reports->won(), 'won_minor');

        $rows = $targets->latest('crm_sales_targets.starts_at')->latest('crm_sales_targets.id')->paginate(20)->withQueryString();
        $manage = $context->branch && $this->access->allows($context, 'configure') && $this->access->enabled($context);
        $assignees = $manage ? $this->access->assignees($tenant->id, $context->branch->id)
            ->join('users', 'users.id', '=', 'member.user_id')->orderBy('users.name')->pluck('users.name', 'users.id') : collect();

        return view('admin.business.crm.targets', compact('tenant', 'rows', 'manage', 'assignees', 'filters'));
    }

    public function save(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($request): void {
            $data = $request->validate(['period' => 'required|in:monthly,quarterly', 'month' => 'required|date_format:Y-m',
                'assigned_user_id' => 'required|integer|min:1', 'target' => 'required',
                'lead_target' => 'nullable|integer|min:1|max:1000000', 'opportunity_target' => 'nullable|integer|min:1|max:1000000']);
            $this->access->requireAssignee($context, (int) $data['assigned_user_id']);
            $minor = BillingAmounts::input($data['target'], 2, 'target');
            if ($minor === 0 && empty($data['lead_target']) && empty($data['opportunity_target'])) {
                throw ValidationException::withMessages(['target' => 'Enter a positive amount or at least one count target.']);
            }
            $start = Carbon::createFromFormat('!Y-m', $data['month'], Gst::TIMEZONE);
            if ($start->year < 1900 || $start->year > 2099 || ($data['period'] === 'quarterly' && ($start->month - 1) % 3 !== 0)) {
                throw ValidationException::withMessages(['month' => 'Choose a supported month. Calendar quarters start in January, April, July or October.']);
            }
            $end = $start->copy()->addMonths($data['period'] === 'monthly' ? 1 : 3);
            $key = ['tenant_id' => $context->tenant()->id, 'branch_id' => $context->requireBranch()->id,
                'assigned_user_id' => (int) $data['assigned_user_id'], 'period' => $data['period'], 'starts_at' => $start->utc()];
            $fields = ['ends_before' => $end->utc(), 'target_minor' => $minor, 'lead_target' => $data['lead_target'] ?? null,
                'opportunity_target' => $data['opportunity_target'] ?? null, 'updated_by' => $context->membership->user_id, 'updated_at' => now()];

            DB::table('crm_sales_targets')->upsert([[...$key, ...$fields, 'created_by' => $context->membership->user_id,
                'created_at' => now()]], array_keys($key), array_keys($fields));
        }, 'configure');

        return back()->with('success', 'Sales target saved.');
    }

}
