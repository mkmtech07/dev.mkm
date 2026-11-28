<?php

namespace App\Http\Controllers\Admin\Erp;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Accounting\SupportingDocuments;
use App\Services\Billing\Gst;
use App\Services\Erp\EnterpriseAccess;
use App\Services\Erp\FixedAssets;
use App\Services\Erp\OperationsAccess;
use App\Services\Erp\PostedCosts;
use App\Services\Erp\PrivateAttachments;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AssetController extends Controller
{
    public function __construct(
        private readonly OperationsAccess $access,
        private readonly EnterpriseAccess $enterprise,
        private readonly FixedAssets $assets,
        private readonly PrivateAttachments $documents,
        private readonly PostedCosts $costs,
    ) {}

    public function index(Request $request, Tenant $tenant, ?int $record = null): Response
    {
        $context = $this->access->context($request, 'enterprise');
        $asset = $record ? $this->assets->asset($context, $record) : null;
        $categories = $this->access->business($context, 'erp_asset_categories')->orderBy('name')->pluck('name', 'id');
        $rows = $this->assets->records($context)->orderBy('code')->simplePaginate(20)->withQueryString();
        $canOperate = $this->access->allows($context, 'operate');
        $canFinance = $this->access->allows($context, 'finance');
        $sources = $this->enterprise->sources($context);
        $acquisitionJournal = $asset && $asset->acquisition_journal_id && $canFinance && $sources['accounting']
            ? $this->costs->journals($context)->where('accounting_journals.id', $asset->acquisition_journal_id)->value('accounting_journals.id') : null;
        $purchaseInvoice = $asset && $asset->purchase_invoice_id && $sources['purchase_costs']
            ? $this->access->records($context, 'purchase_invoices')->where('id', $asset->purchase_invoice_id)->value('id') : null;
        $assignedEmployee = $asset && $asset->employee_id && $sources['hr']
            ? $this->access->records($context, 'hr_employees')->where('id', $asset->employee_id)->where('branch_id', $asset->branch_id)->value('id') : null;
        $events = $asset ? $this->access->business($context, 'erp_asset_events')->where('asset_id', $record)
            ->when(! $sources['hr'], fn ($rows) => $rows->where('action', '!=', 'assignment'))
            ->orderByDesc('id')->simplePaginate(10, ['*'], 'event_page')->withQueryString() : null;
        $attachments = $asset ? $this->access->business($context, 'erp_attachments')->where('asset_id', $record)
            ->orderByDesc('id')->simplePaginate(10, ['id', 'label'], 'documents_page')->withQueryString() : null;
        $schedule = $asset && $canFinance ? $this->assets->schedule($asset, today(Gst::TIMEZONE)->subDay()->toDateString()) : [];
        $reviews = $asset && $canFinance ? $this->access->records($context, 'erp_depreciation_periods')->where('asset_id', $record)
            ->orderByDesc('period_on')->simplePaginate(12, ['*'], 'review_page')->withQueryString() : null;

        return response()->view('admin.business.erp.assets',
            compact('tenant', 'context', 'asset', 'rows', 'categories', 'canOperate', 'canFinance', 'events', 'attachments', 'schedule', 'reviews',
                'sources', 'acquisitionJournal', 'purchaseInvoice', 'assignedEmployee'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function category(Request $request, Tenant $tenant): Response
    {
        $this->access->write($request, 'operate', function ($context) use ($request): void {
            $name = $request->validate(['name' => 'required|string|max:150'])['name'];
            $this->assets->category($context, $name);
        });

        return $request->expectsJson() ? response()->noContent() : to_route('admin.business.erp.assets', $tenant)->with('success', 'Asset category saved.');
    }

    public function register(Request $request, Tenant $tenant): Response
    {
        $id = $this->access->write($request, 'finance', fn ($context) => $this->assets->register($context, $request->all()));

        return $request->expectsJson() ? response()->json(['id' => $id], 201) : $this->saved($tenant, $id);
    }

    public function change(Request $request, Tenant $tenant, int $record, string $action): Response
    {
        $result = $this->access->write($request, $action === 'review' ? 'finance' : 'enterprise', function ($context) use ($request, $record, $action) {
            $asset = $this->assets->asset($context, $record);
            if ($action === 'review') {
                $month = $request->validate(['period_on' => 'required|date_format:Y-m'])['period_on'];

                return $this->assets->review($context, $asset, $month.'-01');
            }
            if ($action === 'attach') {
                $data = $request->validate(['label' => 'required|string|max:120', 'attachment' => 'required|'.SupportingDocuments::RULE]);
                $this->documents->store($context, ['asset_id' => $record], $data['label'], $request->file('attachment'));

                return null;
            }
            $this->assets->change($context, $asset, $action, $request->all());

            return null;
        });

        return $request->expectsJson() ? (is_int($result) ? response()->json(['id' => $result]) : response()->noContent())
            : $this->saved($tenant, $record);
    }

    public function post(Request $request, Tenant $tenant, int $record): Response
    {
        $journal = $this->access->write($request, 'finance', function ($context) use ($request, $record): int {
            $data = $request->validate(['expense_account_id' => 'required|integer|min:1', 'accumulated_account_id' => 'required|integer|min:1']);

            return $this->assets->post($context, $record, (int) $data['expense_account_id'], (int) $data['accumulated_account_id']);
        });

        return $request->expectsJson() ? response()->json(['journal_id' => $journal])
            : to_route('admin.business.erp.depreciation.show', [$tenant, $record])->with('success', 'Reviewed depreciation posted.');
    }

    public function period(Request $request, Tenant $tenant, int $record): Response
    {
        $context = $this->access->context($request, 'finance');
        abort_unless($this->enterprise->sources($context)['accounting'], 403);
        $review = $this->access->records($context, 'erp_depreciation_periods')->find($record) ?? abort(404);
        $asset = $this->assets->records($context)->find($review->asset_id, ['id', 'name']);

        return response()->view('admin.business.erp.depreciation', compact('tenant', 'context', 'review', 'asset'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function saved(Tenant $tenant, int $record): Response
    {
        return to_route('admin.business.erp.assets.show', [$tenant, $record])->with('success', 'Asset updated.');
    }
}
