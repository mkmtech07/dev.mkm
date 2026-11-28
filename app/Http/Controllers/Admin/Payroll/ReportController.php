<?php

namespace App\Http\Controllers\Admin\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Accounting\AccountingAccess;
use App\Services\Payroll\CommissionReview;
use App\Services\Payroll\PayrollAccess;
use App\Services\Payroll\PayrollReports;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(
        private readonly PayrollAccess $access,
        private readonly PayrollReports $reports,
        private readonly CommissionReview $commissions,
        private readonly AccountingAccess $accounting,
    ) {}

    public function dashboard(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'operate');
        $metrics = $this->reports->dashboard($context);
        $response = $request->expectsJson() ? response()->json($metrics)
            : response()->view('admin.business.payroll.dashboard', compact('tenant', 'metrics'));

        return $response->header('Cache-Control', 'private, no-store');
    }

    public function report(Request $request, Tenant $tenant, string $report = 'register'): Response
    {
        $context = $this->access->context($request, $report === 'ledger' ? 'historical' : 'operate');
        abort_if($report === 'commissions' && ! $this->commissions->allows($context), 403);
        abort_if($report === 'ledger' && ! $this->accounting->allows($context, 'read'), 403);
        $filters = $request->validate([
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'employee_id' => 'nullable|integer|min:1', 'branch_id' => 'nullable|integer|min:1', 'department_id' => 'nullable|integer|min:1',
            'status' => 'nullable|alpha_dash:ascii|max:24', 'format' => 'nullable|in:csv',
        ]);
        [$rows, $columns] = $this->reports->report($context, $report, $filters);
        if (($filters['format'] ?? null) === 'csv') {
            return response()->streamDownload(function () use ($rows, $columns): void {
                $output = fopen('php://output', 'w');
                fputcsv($output, array_values($columns), ',', '"', '');
                foreach ($rows->lazy(300) as $row) {
                    fputcsv($output, array_map(fn ($field) => CsvCell::protect($row->{$field}), array_keys($columns)), ',', '"', '');
                }
                fclose($output);
            }, 'payroll-'.$report.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }
        $page = $rows->paginate(30)->withQueryString()->through(fn ($row) => (object) array_intersect_key((array) $row, $columns));
        $titles = PayrollReports::TITLES;
        if (! $this->commissions->allows($context)) {
            unset($titles['commissions']);
        }
        if (! $this->accounting->allows($context, 'read')) {
            unset($titles['ledger']);
        }
        if (! $this->access->allows($context, 'operate')) {
            $titles = array_intersect_key($titles, ['ledger' => true]);
        }

        return ($request->expectsJson() ? response()->json(['columns' => $columns, 'page' => $page])
            : response()->view('admin.business.payroll.report', compact('tenant', 'report', 'titles', 'columns', 'page', 'filters')))
            ->header('Cache-Control', 'private, no-store');
    }
}
