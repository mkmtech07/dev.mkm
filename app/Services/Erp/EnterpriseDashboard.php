<?php

namespace App\Services\Erp;

use App\Models\Billing\SalesCreditNote;
use App\Models\Billing\SalesInvoice;
use App\Models\Billing\SalesPayment;
use App\Models\Quotations\Quotation;
use App\Services\Accounting\AccountingPeriods;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\SupportAccess;
use App\Services\Crm\SupportReports;
use App\Services\Ecommerce\StoreAccess;
use App\Services\Hr\HrReports;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\InventoryReports;
use App\Services\Payroll\PayrollReports;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class EnterpriseDashboard
{
    public function __construct(
        private readonly EnterpriseAccess $access,
        private readonly AccountingPeriods $periods,
        private readonly AccountingSources $accounting,
        private readonly InventoryAccess $inventory,
        private readonly InventoryReports $stockReports,
        private readonly CrmAccess $crm,
        private readonly SupportAccess $support,
        private readonly SupportReports $ticketReports,
        private readonly StoreAccess $store,
        private readonly HrReports $hr,
        private readonly PayrollReports $payroll,
        private readonly ApprovalInbox $approvals,
        private readonly EnterpriseSettings $settings,
    ) {}

    public function fiscalStartMonth(BusinessDataContext $context): int
    {
        $month = $this->access->sources($context)['accounting']
            ? $this->periods->settings($context->tenant()->id)?->year_start_month : null;

        return (int) ($month ?? (Schema::hasTable('erp_settings') ? $this->settings->get($context)['budget_fiscal_month'] : 4));
    }

    public function sections(BusinessDataContext $context, ReportingWindow $window): array
    {
        $sources = $this->access->sources($context);
        $sections = [];
        if ($sources['billing']) {
            $sections['billing'] = $this->billing($context, $window);
        }
        if ($sources['accounting'] && $this->periods->settings($context->tenant()->id)?->initialized_at) {
            $statements = $this->accounting->statements($context, $window, $sources);
            if ($statements !== null) {
                $sections['accounting'] = array_intersect_key($statements, array_flip(['revenue', 'gross_profit', 'expenses', 'net_profit', 'cash', 'bank']));
            }
        }
        if ($sources['inventory']) {
            $stock = $this->stockReports->stock($context, [], $sources['inventory_costs']);
            $summary = DB::query()->fromSub($stock, 'stock')->selectRaw(
                'COUNT(CASE WHEN quantity_milli > 0 AND quantity_milli <= reorder_milli THEN 1 END) AS low_stock,
                COUNT(CASE WHEN quantity_milli = 0 THEN 1 END) AS out_of_stock'
            );
            if ($sources['inventory_costs']) {
                $summary->selectRaw('COALESCE(SUM(value_minor), 0) AS value_minor');
            }
            $sections['inventory'] = array_map('intval', (array) $summary->first());
        }
        if ($sources['purchases']) {
            $sections['purchases'] = $this->purchases($context, $window, $sources['purchase_costs']);
        }
        if ($sources['quotations']) {
            $pending = $context->branchRecords(Quotation::class, includeInactiveForBusinessWide: true)
                ->whereIn('status', Quotation::EXPIRABLE)->where('valid_until', '>=', today(Gst::TIMEZONE)->toDateString());
            $window->filterDates($pending, 'quotation_date');
            $sections['quotations'] = array_map('intval', (array) $pending->toBase()
                ->selectRaw('COUNT(*) AS pending, COALESCE(SUM(total_minor), 0) AS pending_value_minor')->first());
        }
        if ($sources['crm']) {
            $sections['crm'] = $this->pipeline($context, $window);
            if ($this->support->active($context)) {
                $sections['support'] = $this->support($context, $window);
            }
        }
        if ($sources['ecommerce']) {
            [$from, $until] = $window->timestamps();
            $sections['ecommerce'] = $this->store->orders($context)->where('created_at', '>=', $from)->where('created_at', '<', $until)
                ->groupBy('status')->orderBy('status')
                ->selectRaw('status, COUNT(*) AS orders, SUM(total_minor) AS order_value_minor')->get()
                ->map(fn ($row) => ['status' => $row->status, 'orders' => (int) $row->orders, 'order_value_minor' => (int) $row->order_value_minor])->all();
        }
        if ($sources['hr']) {
            $sections['hr'] = $this->hr->attendanceRows($context, ['from' => $window->from, 'to' => $window->to])
                ->select('time_rows.status')->selectRaw('COUNT(*) AS records')->groupBy('time_rows.status')->orderBy('time_rows.status')
                ->pluck('records', 'status')->map(fn ($count) => (int) $count)->all();
        }
        if ($sources['payroll']) {
            $sections['payroll'] = $this->payroll($context, $window);
        }
        $kinds = array_keys($this->approvals->available($context, $sources));
        if ($kinds) {
            $sections['approvals'] = ['awaiting_review' => $this->approvals->queue($context, $kinds, false)->count()];
        }

        return $sections;
    }

    private function billing(BusinessDataContext $context, ReportingWindow $window): array
    {
        $issued = $context->branchRecords(SalesInvoice::class, includeInactiveForBusinessWide: true)->where('status', 'issued');
        $selected = clone $issued;
        $window->filterDates($selected, 'invoice_date');
        $sales = $selected->toBase()
            ->selectRaw('COUNT(*) AS issued, COALESCE(SUM(total_minor), 0) AS invoice_value_minor, COALESCE(SUM(taxable_minor), 0) AS invoice_ex_tax_minor')->first();
        $credits = $context->branchRecords(SalesCreditNote::class, includeInactiveForBusinessWide: true)->toBase();
        $window->filterDates($credits, 'credit_date');
        $credits = $credits->selectRaw('COALESCE(SUM(total_minor), 0) AS credit_value_minor, COALESCE(SUM(taxable_minor), 0) AS credit_ex_tax_minor')->first();
        $payments = $context->branchRecords(SalesPayment::class, includeInactiveForBusinessWide: true);
        $window->filterDates($payments, 'payment_date');

        return [
            'issued' => (int) $sales->issued,
            'invoice_value_minor' => (int) $sales->invoice_value_minor,
            'credit_value_minor' => (int) $credits->credit_value_minor,
            'net_issued_ex_tax_minor' => (int) $sales->invoice_ex_tax_minor - (int) $credits->credit_ex_tax_minor,
            'net_payments_minor' => (int) $payments->sum('amount_minor'),
            'current_receivables_minor' => (int) $issued->sum('balance_minor'),
        ];
    }

    private function purchases(BusinessDataContext $context, ReportingWindow $window, bool $costs): array
    {
        $metrics = ['open_orders' => $this->inventory->records($context, 'purchase_orders')
            ->whereIn('status', ['confirmed', 'partially_received'])->count()];
        if ($costs) {
            $invoices = $this->inventory->records($context, 'purchase_invoices');
            $selected = clone $invoices;
            $window->filterDates($selected, 'invoice_date');
            $metrics['invoice_value_minor'] = (int) $selected->sum('total_minor');
            $metrics['current_payables_minor'] = (int) $invoices->sum('balance_minor');
        }

        return $metrics;
    }

    private function pipeline(BusinessDataContext $context, ReportingWindow $window): array
    {
        $open = $this->crm->records($context, 'crm_opportunities')
            ->join('crm_stages as stage', 'stage.id', '=', 'crm_opportunities.stage_id')
            ->where('stage.kind', 'open');
        $forecast = clone $open;
        $window->filterDates($forecast, 'expected_on');
        $forecast = $forecast->selectRaw('COALESCE(SUM(ROUND(crm_opportunities.value_minor * stage.probability / 100.0)), 0) AS weighted')->first();

        return [
            'open' => $open->count(),
            'pipeline_value_minor' => (int) $open->sum('crm_opportunities.value_minor'),
            'weighted_forecast_minor' => (int) $forecast->weighted,
        ];
    }

    private function support(BusinessDataContext $context, ReportingWindow $window): array
    {
        $filters = ['from' => $window->from, 'to' => $window->to];

        return [
            'open' => $this->ticketReports->records($context, ['view' => 'open'])->count(),
            'breached' => $this->ticketReports->records($context, ['view' => 'overdue'])->count(),
            'opened' => $this->ticketReports->records($context, $filters)->count(),
        ];
    }

    private function payroll(BusinessDataContext $context, ReportingWindow $window): array
    {
        $statements = DB::query()->fromSub($this->payroll->statements($context, active: true), 'statement');
        $selected = clone $statements;
        $window->filterDates($selected, 'period');
        $statutory = DB::query()->fromSub($this->payroll->statutory($context), 'liability');

        return [
            'employer_cost_minor' => (int) $selected->sum('cost_minor'),
            'outstanding_salary_minor' => (int) $statements->sum('outstanding_minor'),
            'outstanding_deductions_minor' => (int) $statutory->sum('balance_minor'),
        ];
    }
}
