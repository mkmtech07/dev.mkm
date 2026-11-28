<?php

namespace App\Services\Payroll;

use App\Models\Billing\SalesInvoice;
use App\Services\Accounting\AccountingAccess;
use App\Services\Billing\BillingAccess;
use App\Services\BusinessDataContext;
use App\Services\Crm\CrmAccess;
use App\Services\Hr\WorkCalendar;
use App\Services\Quotations\QuotationAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CommissionReview
{
    public function __construct(
        private readonly PayrollAccess $access,
        private readonly PayrollLedger $ledger,
        private readonly CrmAccess $crm,
        private readonly BillingAccess $billing,
        private readonly QuotationAccess $quotes,
        private readonly AccountingAccess $accounting,
        private readonly PayrollCalculation $calculation,
        private readonly PayrollSettlement $settlement,
    ) {}

    public function allows(?BusinessDataContext $context): bool
    {
        return $this->access->allows($context, 'manage') && $this->crm->enabled($context) && $this->crm->allows($context)
            && $this->billing->entitled($context) && $this->billing->allows($context, 'reports')
            && $this->quotes->allows($context, 'reports') && $this->accounting->allows($context, 'read');
    }

    public function candidates(BusinessDataContext $context): Builder
    {
        abort_unless($this->allows($context), 403);
        $tenant = $context->tenant()->id;
        $owners = DB::table('crm_opportunity_quotes as link')->where('link.tenant_id', $tenant)
            ->join('quotations as quote', function ($join): void {
                $join->on('quote.tenant_id', '=', 'link.tenant_id')->on('quote.branch_id', '=', 'link.branch_id')
                    ->on(DB::raw('COALESCE(quote.original_id, quote.id)'), '=', 'link.quotation_id');
            })->whereNotNull('quote.invoice_id')->whereNotNull('quote.number')->groupBy('quote.invoice_id')
            ->havingRaw('COUNT(DISTINCT link.opportunity_id) = 1')
            ->selectRaw('quote.invoice_id, MIN(link.opportunity_id) as opportunity_id, MIN(quote.id) as quotation_id');
        $credits = $this->access->business($context, 'sales_credit_notes')->groupBy('invoice_id')
            ->selectRaw('invoice_id, SUM(taxable_minor) as minor, COUNT(*) as total, MAX(id) as last_credit_id');
        $approved = $this->access->business($context, 'payroll_commissions')->select('id', 'invoice_id');

        return $this->billing->visibleSales($context, SalesInvoice::class, 'id')->toBase()
            ->where('sales_invoices.status', 'issued')->joinSub($owners, 'attribution', 'attribution.invoice_id', '=', 'sales_invoices.id')
            ->join('crm_opportunities as opportunity', 'opportunity.id', '=', 'attribution.opportunity_id')
            ->join('crm_stages as stage', 'stage.id', '=', 'opportunity.stage_id')->where('stage.kind', 'won')
            ->whereColumn('opportunity.branch_id', 'sales_invoices.branch_id')->where('opportunity.tenant_id', $tenant)
            ->join('tenant_memberships as member', 'member.user_id', '=', 'opportunity.assigned_user_id')
            ->where('member.tenant_id', $tenant)->where('member.status', 'active')
            ->join('hr_employee_memberships as link_employee', 'link_employee.membership_id', '=', 'member.id')->where('link_employee.tenant_id', $tenant)
            ->join('hr_employees as employee', 'employee.id', '=', 'link_employee.employee_id')
            ->leftJoinSub($credits, 'credits', 'credits.invoice_id', '=', 'sales_invoices.id')
            ->leftJoinSub($approved, 'claim', 'claim.invoice_id', '=', 'sales_invoices.id')
            ->select('sales_invoices.id as invoice_id', 'sales_invoices.number as invoice_number', 'sales_invoices.branch_id',
                'sales_invoices.invoice_date', 'sales_invoices.taxable_minor as invoice_minor', 'opportunity.id as opportunity_id',
                'opportunity.reference as opportunity', 'opportunity.value_minor as estimated_minor', 'attribution.quotation_id',
                'employee.id as employee_id', 'employee.name as employee_name', 'claim.id as approved_id')
            ->selectRaw('COALESCE(credits.minor, 0) as credits_minor, COALESCE(credits.total, 0) as credit_count,
                credits.last_credit_id, sales_invoices.taxable_minor - COALESCE(credits.minor, 0) as net_minor');
    }

    public function approve(BusinessDataContext $context, object $run, array $data): int
    {
        $source = $this->candidates($context)->where('sales_invoices.id', $data['invoice_id'])->first() ?? abort(404);
        $this->ledger->require(! $source->approved_id && $source->net_minor > 0 && $data['amount_minor'] <= $source->net_minor
            && $source->invoice_date <= WorkCalendar::local($run->period)->endOfMonth()->toDateString(),
            'invoice_id', 'Choose an unclaimed issued invoice with positive attributed net sales in or before the payroll month.');
        $this->ledger->require($source->employee_id && $run->status !== 'finalized', 'run_id', 'Choose an open run for an eligible employee.');
        $employeeId = (int) $source->employee_id;
        $this->ledger->require($this->calculation->employees($context, $run->period)->whereKey($employeeId)->exists(),
            'invoice_id', 'The salesperson is outside this run’s eligible employee population.');
        $this->settlement->assertNotOwn($context, [$employeeId]);
        $id = $this->access->insert($context, 'payroll_commissions', [
            ...$data, 'employee_id' => $employeeId, 'branch_id' => $source->branch_id, 'run_id' => $run->id,
            'source' => json_encode($this->snapshot($context, $source), JSON_THROW_ON_ERROR), 'approved_by' => $context->membership->user_id,
        ]);
        $this->access->audit($context, 'commission', $id, 'approved', ['run_id' => $run->id]);

        return $id;
    }

    public function verifyRun(BusinessDataContext $context, int $run): void
    {
        $claims = $this->access->business($context, 'payroll_commissions')->where('run_id', $run)->get();
        foreach ($claims as $claim) {
            $current = $this->candidates($context)->where('sales_invoices.id', $claim->invoice_id)->first();
            $this->ledger->require($current && $this->snapshot($context, $current) == json_decode($claim->source, true, flags: JSON_THROW_ON_ERROR),
                'commission', 'Commission attribution or credits changed. Withdraw the claim and review the updated source.');
        }
    }

    public function withdraw(BusinessDataContext $context, object $run, int $id, string $reason): void
    {
        abort_unless($this->allows($context), 403);
        $this->ledger->require($run->status !== 'finalized', 'run_id', 'Finalized claims require an audited payroll correction.');
        $rows = $this->access->business($context, 'payroll_commissions')->where('run_id', $run->id)->where('id', $id);
        $claim = (clone $rows)->first() ?? abort(404);
        $this->access->audit($context, 'commission', $id, 'withdrawn', ['reason' => $reason, 'claim' => $claim]);
        $rows->delete();
    }

    private function snapshot(BusinessDataContext $context, object $source): array
    {
        $row = (array) $source;
        unset($row['approved_id'], $row['employee_name'], $row['estimated_minor']);
        $row['credits'] = $this->access->business($context, 'sales_credit_notes')->where('invoice_id', $source->invoice_id)
            ->orderBy('id')->get(['id', 'number', 'taxable_minor'])->all();

        return json_decode(json_encode($row, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }
}
