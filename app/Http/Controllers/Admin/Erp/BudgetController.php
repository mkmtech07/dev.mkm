<?php

namespace App\Http\Controllers\Admin\Erp;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Erp\Budgets;
use App\Services\Erp\EnterpriseAccess;
use App\Services\Erp\OperationsAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class BudgetController extends Controller
{
    public function __construct(
        private readonly OperationsAccess $access,
        private readonly EnterpriseAccess $enterprise,
        private readonly Budgets $budgets,
    ) {}

    public function index(Request $request, Tenant $tenant, ?int $record = null): Response
    {
        $context = $this->access->context($request, 'enterprise');
        $sources = $this->enterprise->sources($context);
        $revision = $record ? $this->budgets->revisions($context)->where('erp_budget_revisions.id', $record)->first() ?? abort(404) : null;
        $centerId = (int) ($request->validate(['center' => 'nullable|integer|min:1'])['center'] ?? 0);
        $center = $centerId ? $this->budgets->centers($context)->find($centerId) ?? abort(404) : null;
        $rows = $this->budgets->revisions($context)->when($center, fn ($query) => $query->where('budget.cost_center_id', $center->id))
            ->orderByDesc('erp_budget_revisions.id')->simplePaginate(20)->withQueryString();
        $centers = $this->budgets->centers($context)->orderBy('code')->simplePaginate(20, ['*'], 'center_page')->withQueryString();
        $canEdit = $this->access->allows($context, 'operate');
        $canReview = $this->access->allows($context, 'finance');
        $amounts = $revision ? $this->budgets->utilization($context, $revision) : [];
        $categories = $revision ? $this->budgets->categoryUtilization($context, $revision) : [];
        $allocations = $revision ? $this->budgets->allocationsFor($context, $revision, $sources['accounting'])
            ->orderBy('category')->orderBy('month')->simplePaginate(36, ['*'], 'allocation_page')->withQueryString() : null;
        if ($allocations && ! $sources['expenses']) {
            foreach ($allocations as $allocation) {
                unset($allocation->expense_category_id);
            }
        }
        $subject = $revision ? 'budget' : 'cost_center';
        $audit = ($record || $centerId) ? $this->access->business($context, 'erp_audit_events')->where('subject', $subject)
            ->where('subject_id', $record ?? $centerId)->orderByDesc('id')->simplePaginate(10, ['*'], 'history_page')->withQueryString() : null;

        return response()->view('admin.business.erp.budgets',
            compact('tenant', 'context', 'revision', 'center', 'rows', 'centers', 'canEdit', 'canReview', 'amounts', 'categories', 'allocations', 'audit', 'sources'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function center(Request $request, Tenant $tenant, ?int $record = null): Response
    {
        $id = $this->access->write($request, 'operate', fn ($context) => $this->budgets->center($context, $record, $request->all()));

        return $request->expectsJson() ? response()->json(['id' => $id], $record ? 200 : 201)
            : to_route('admin.business.erp.budgets', [$tenant, 'center' => $id])->with('success', 'Cost center saved.');
    }

    public function prepare(Request $request, Tenant $tenant, ?int $record = null): Response
    {
        $input = $request->all();
        if (is_array($input['allocations'] ?? null)) {
            $input['allocations'] = array_values(array_filter($input['allocations'], fn ($row) => ! is_array($row)
                || filled($row['category'] ?? null) || filled($row['amount_minor'] ?? null)));
        }
        $id = $this->access->write($request, 'enterprise', fn ($context) => $this->budgets->prepare($context, $input, $record));

        return $request->expectsJson() ? response()->json(['id' => $id], 201)
            : to_route('admin.business.erp.budgets.show', [$tenant, $id])->with('success', 'Budget revision saved.');
    }

    public function transition(Request $request, Tenant $tenant, int $record, string $action): Response
    {
        $ability = in_array($action, ['activate', 'approved', 'rejected'], true) ? 'finance' : 'enterprise';
        $this->access->write($request, $ability, function ($context) use ($request, $record, $action): void {
            $data = $request->validate(['reason' => 'nullable|string|max:500']);
            $this->budgets->transition($context, $record, $action, $data['reason'] ?? null);
        });

        return $request->expectsJson() ? response()->noContent()
            : to_route('admin.business.erp.budgets.show', [$tenant, $record])->with('success', 'Budget status updated.');
    }

    public function allocate(Request $request, Tenant $tenant, int $record): Response
    {
        $this->access->write($request, 'finance', function ($context) use ($request, $record): void {
            $data = $request->validate(['line_id' => 'required|integer|min:1', 'kind' => 'nullable|in:cost,commitment']);
            if (($data['kind'] ?? 'cost') === 'commitment') {
                $this->budgets->allocateCommitment($context, $record, (int) $data['line_id']);
            } else {
                $this->budgets->allocate($context, $record, (int) $data['line_id']);
            }
        });

        return $request->expectsJson() ? response()->noContent()
            : to_route('admin.business.erp.budgets', [$tenant, 'center' => $record])->with('success', 'Allocation saved.');
    }
}
