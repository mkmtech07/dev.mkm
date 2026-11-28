<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmTransactionReports;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionReportController extends Controller
{
    public function __construct(private readonly CrmAccess $access, private readonly CrmTransactionReports $reports) {}

    public function attribution(Request $request, Tenant $tenant): View|StreamedResponse
    {
        $context = $this->access->context($request);
        $filters = $this->filters($request);
        $report = $this->reports->attribution($context, $filters);
        $fields = ['pipeline_minor' => 'Open pipeline', 'weighted_minor' => 'Weighted open pipeline', 'won_minor' => 'Won opportunities',
            'quote_minor' => 'Quoted value including GST', 'issued_minor' => 'Issued invoice taxable value', 'net_minor' => 'Net issued taxable value after credits'];
        $money = fn ($amount) => BillingAmounts::format((int) $amount);
        if (($filters['format'] ?? null) === 'csv') {
            return $this->csv('crm-attribution.csv', ['Reference', 'Opportunity', 'Assigned user', 'Quotation families', 'Invoice drafts', 'Issued invoices', ...array_values($fields)],
                $report['rows']->cursor(), fn ($row) => [$row->reference, $row->name, $row->assignee, $row->quote_count, $row->drafts, $row->issued,
                    ...array_map(fn ($field) => $money($row->{$field}), array_keys($fields))]);
        }
        $rows = $report['rows']->simplePaginate(20)->withQueryString();
        $unattributed = $report['unattributedInvoices']->simplePaginate(10, ['*'], 'unattributed_page')->withQueryString();
        $branches = $tenant->branches()->when($context->branch, fn ($query) => $query->whereKey($context->branch->id))->pluck('name', 'id');

        return view('admin.business.crm.attribution', compact('tenant', 'filters', 'report', 'fields', 'rows', 'unattributed', 'money', 'branches'));
    }

    public function retention(Request $request, Tenant $tenant): View|StreamedResponse
    {
        $context = $this->access->context($request);
        $filters = $this->filters($request);
        $through = isset($filters['to']) ? Carbon::parse($filters['to'], Gst::TIMEZONE)->startOfDay() : today(Gst::TIMEZONE);
        $from = isset($filters['from']) ? Carbon::parse($filters['from'], Gst::TIMEZONE)->startOfDay() : $through->copy()->subDays(29);
        $report = $this->reports->retention($context, $filters, $from, $through);
        if (($filters['format'] ?? null) === 'csv') {
            return $this->csv('crm-retention.csv', ['Customer code', 'Customer', 'First purchase', 'Last purchase', 'Current purchases', 'Prior purchases'],
                $report['rows']->cursor(), fn ($row) => [$row->code, $row->name, $row->first_on, $row->last_on, $row->current_count, $row->previous_count]);
        }
        $filters = [...$filters, 'from' => $from->toDateString(), 'to' => $through->toDateString()];
        $rows = $report['rows']->simplePaginate(20)->withQueryString();
        $branches = $tenant->branches()->when($context->branch, fn ($query) => $query->whereKey($context->branch->id))->pluck('name', 'id');

        return view('admin.business.crm.retention', compact('tenant', 'filters', 'report', 'rows', 'branches'));
    }

    private function filters(Request $request): array
    {
        return $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'branch_id' => 'nullable|integer|min:1', 'pipeline_id' => 'nullable|integer|min:1', 'assigned_user_id' => 'nullable|integer|min:1',
            'format' => 'nullable|in:csv']);
    }

    private function csv(string $name, array $headers, iterable $rows, \Closure $values): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows, $values): void {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, $headers, escape: '');
            foreach ($rows as $row) {
                fputcsv($stream, array_map(CsvCell::protect(...), $values($row)), escape: '');
            }
            fclose($stream);
        }, $name, ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }
}
