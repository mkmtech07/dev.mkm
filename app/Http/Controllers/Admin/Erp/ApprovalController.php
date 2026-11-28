<?php

namespace App\Http\Controllers\Admin\Erp;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\BusinessDataContext;
use App\Services\Erp\ApprovalInbox;
use App\Services\Erp\EnterpriseAccess;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class ApprovalController extends Controller
{
    public function __construct(private readonly EnterpriseAccess $access, private readonly ApprovalInbox $inbox) {}

    public function index(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request);
        $sources = $this->access->sources($context);
        $kinds = $this->inbox->available($context, $sources);
        $stockAdjustments = $sources['inventory'];
        abort_unless($kinds || $stockAdjustments, 403);
        $filters = $request->validate([
            'kind' => ['nullable', Rule::in(array_keys(ApprovalInbox::LABELS))],
            'view' => 'nullable|in:pending,history',
            'branch' => 'nullable|integer|min:1',
        ]);
        $kind = $filters['kind'] ?? null;
        abort_if($kind && ! isset($kinds[$kind]), 403);
        $history = ($filters['view'] ?? '') === 'history';
        $branches = $tenant->branches()->when($context->branch, fn ($rows) => $rows->whereKey($context->branch->id))
            ->orderBy('name')->pluck('name', 'id');
        $branch = isset($filters['branch']) ? (int) $filters['branch'] : null;
        abort_if($branch && ! $branches->has($branch), 403);
        $rows = $kinds ? $this->inbox->queue($context, $kind ? [$kind] : array_keys($kinds), $history)
            ->when($branch, fn ($rows) => $rows->where('approval.branch_id', $branch))
            ->orderBy($history ? 'decided_at' : 'opened_at', $history ? 'desc' : 'asc')
            ->orderBy('kind')->orderBy('id')->simplePaginate(25)->withQueryString() : new Paginator([], 25);

        return response()->view('admin.business.erp.approvals', compact('tenant', 'context', 'rows', 'kinds', 'kind', 'history', 'branch', 'branches', 'stockAdjustments'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $request, Tenant $tenant, string $kind, int $record): Response
    {
        $this->access->write($request, function (BusinessDataContext $context, array $sources) use ($request, $kind, $record): void {
            $data = $request->validate(['decision' => 'required|in:approved,rejected', 'reason' => ($kind === 'pos_discount' ? 'nullable' : 'required').'|string|max:500']);
            $this->inbox->decide($context, $sources, $kind, $record, $data['decision'], $data['reason'] ?? '');
        });

        return $request->expectsJson() ? response()->noContent() : to_route('admin.business.erp.approvals', $tenant)->with('success', 'Decision recorded.');
    }
}
