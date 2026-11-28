<?php

namespace App\Services\Erp;

use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class ProjectFinances
{
    public const SOURCES = [
        'invoice' => ['billing', 'sales_invoices'],
        'credit' => ['billing', 'sales_credit_notes'],
        'quotation' => ['quotations', 'quotations'],
        'expense' => ['expenses', 'accounting_documents'],
        'purchase' => ['purchase_costs', 'purchase_invoices'],
        'journal' => ['accounting', 'accounting_journals'],
        'cost_line' => ['accounting', 'accounting_lines'],
    ];

    public function __construct(
        private readonly EnterpriseAccess $access,
        private readonly OperationsAccess $operations,
        private readonly PostedCosts $costs,
        private readonly Budgets $budgets,
    ) {}

    public function link(BusinessDataContext $context, stdClass $project, string $type, int $id): void
    {
        abort_unless($this->operations->allows($context, 'finance'), 403);
        $sources = $this->access->sources($context);
        [$permission, $table] = self::SOURCES[$type] ?? abort(404);
        abort_unless($sources[$permission], 403);

        $eligible = match ($type) {
            'journal' => $this->costs->journals($context)->where($table.'.branch_id', $project->branch_id)->where($table.'.id', $id)->exists(),
            'cost_line' => $this->costs->lines($context)->where('accounting_journals.branch_id', $project->branch_id)->where('line.id', $id)->exists(),
            'credit' => $this->operations->records($context, $table)->where('branch_id', $project->branch_id)->where('id', $id)
                ->whereIn('invoice_id', $this->operations->business($context, 'erp_project_links')->where('project_id', $project->id)
                    ->where('source_type', 'invoice')->select('source_id'))->exists(),
            default => $this->operations->records($context, $table)->where('branch_id', $project->branch_id)->where('id', $id)
                ->when($type === 'invoice', fn (Builder $rows) => $rows->where('status', 'issued'))
                ->when($type === 'quotation', fn (Builder $rows) => $rows->whereIn('status', ['finalized', 'sent', 'accepted', 'converted']))
                ->when($type === 'expense', fn (Builder $rows) => $rows->where('kind', 'expense')->whereNotNull('journal_id'))
                ->when($project->customer_id && in_array($type, ['invoice', 'quotation'], true),
                    fn (Builder $rows) => $rows->where('customer_id', $project->customer_id))->exists(),
        };
        abort_unless($eligible, 404);

        $existing = $this->operations->business($context, 'erp_project_links')->where('source_type', $type)->where('source_id', $id)->first();
        abort_if($existing && (int) $existing->project_id !== (int) $project->id, 409, 'This source is already attributed to a project.');
        if (! $existing) {
            $this->operations->saveNew($context, 'erp_project_links', [
                'project_id' => $project->id, 'source_type' => $type, 'source_id' => $id, 'actor_id' => $context->membership->user_id,
            ]);
            $this->operations->audit($context, 'project_financial', $project->id, 'linked', ['type' => $type, 'id' => $id]);
        }
    }

    public function summary(BusinessDataContext $context, stdClass $project, ?ReportingWindow $window = null): array
    {
        abort_unless($this->operations->allows($context, 'finance'), 403);
        $sources = $this->access->sources($context);
        $links = $this->operations->business($context, 'erp_project_links')->where('project_id', $project->id);
        $linked = fn (string $type) => (clone $links)->where('source_type', $type)->select('source_id');
        $summary = ['approved_budget_minor' => null];
        if ($project->budget_revision_id) {
            $revision = $this->budgets->revisions($context)->where('erp_budget_revisions.id', $project->budget_revision_id)->first();
            $summary['approved_budget_minor'] = (int) $this->budgets->allocationsFor($context, $revision)->sum('amount_minor');
        }
        if ($sources['quotations']) {
            $quotes = $this->operations->records($context, 'quotations')->whereIn('id', $linked('quotation'));
            $window?->filterDates($quotes, 'quotation_date');
            $summary['quotation_total_minor'] = (int) $quotes->sum('total_minor');
        }
        if ($sources['billing']) {
            $invoices = $this->operations->records($context, 'sales_invoices')->where('status', 'issued')->whereIn('id', $linked('invoice'));
            $credits = $this->operations->records($context, 'sales_credit_notes')->whereIn('invoice_id', (clone $invoices)->select('id'));
            $summary['current_receivables_minor'] = (int) (clone $invoices)->sum('balance_minor');
            $window?->filterDates($invoices, 'invoice_date');
            $window?->filterDates($credits, 'credit_date');
            $summary['issued_invoice_ex_tax_minor'] = (int) $invoices->sum('taxable_minor');
            $summary['credit_ex_tax_minor'] = (int) $credits->sum('taxable_minor');
            if ($sources['accounting']) {
                $journals = $this->costs->journals($context)
                    ->join('accounting_lines as revenue_line', 'revenue_line.journal_id', '=', 'accounting_journals.id')
                    ->join('accounting_accounts as revenue_account', 'revenue_account.id', '=', 'revenue_line.account_id')
                    ->whereIn('revenue_account.subtype', ['sales', 'contra_sales']);
                $window?->filterDates($journals, 'accounting_journals.journal_date');
                $invoiced = (clone $journals)->whereRaw('COALESCE(accounting_journals.source_type, original.source_type) = ?', ['sales_invoice'])
                    ->whereIn(DB::raw('COALESCE(accounting_journals.source_id, original.source_id)'), $linked('invoice'));
                $creditIds = $this->operations->records($context, 'sales_credit_notes')->whereIn('invoice_id', $linked('invoice'))->select('id');
                $credited = $journals->whereRaw('COALESCE(accounting_journals.source_type, original.source_type) = ?', ['sales_credit'])
                    ->whereIn(DB::raw('COALESCE(accounting_journals.source_id, original.source_id)'), $creditIds);
                $summary['posted_invoice_revenue_minor'] = -(int) $invoiced->sum('revenue_line.amount_minor');
                $summary['posted_credits_minor'] = (int) $credited->sum('revenue_line.amount_minor');
            }
        }
        if ($sources['accounting']) {
            $lines = $this->costs->lines($context)->whereIn('line.id', $linked('cost_line'));
            $window?->filterDates($lines, 'accounting_journals.journal_date');
            $summary['explicit_cost_minor'] = (int) $lines->sum('line.amount_minor');
            $summary['budget_variance_minor'] = $summary['approved_budget_minor'] === null ? null : $summary['approved_budget_minor'] - $summary['explicit_cost_minor'];
            if (isset($summary['posted_invoice_revenue_minor'], $summary['posted_credits_minor'])) {
                $summary['contribution_after_attributed_costs_minor'] = $summary['posted_invoice_revenue_minor'] - $summary['posted_credits_minor'] - $summary['explicit_cost_minor'];
            }
        }

        return $summary;
    }
}
