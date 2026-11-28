<?php

namespace App\Http\Controllers\Admin\Erp;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\BusinessDataContext;
use App\Services\Erp\EnterpriseDashboard;
use App\Services\Erp\EnterpriseReports;
use App\Services\Erp\OperationsAccess;
use App\Services\Erp\ReportingWindow;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class ReportController extends Controller
{
    public function __construct(
        private readonly OperationsAccess $access,
        private readonly EnterpriseDashboard $dashboard,
        private readonly EnterpriseReports $reports,
    ) {}

    public function index(Request $request, Tenant $tenant): Response
    {
        [$context, $catalog, $key, $window, $filters, $query, $projection] = $this->resolve($request);
        $rows = $query->simplePaginate(30)->withQueryString()->through(fn ($row) => $this->reports->projectRow($projection, $row));

        return ($request->expectsJson()
            ? response()->json(['report' => $key, 'definition' => $catalog[$key][2], 'window' => $window, 'rows' => $rows])
            : response()->view('admin.business.erp.reports', compact('tenant', 'context', 'catalog', 'key', 'window', 'filters', 'rows')))
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, Tenant $tenant): Response
    {
        [, , $key, , , $query, $projection] = $this->resolve($request);

        return response()->streamDownload(function () use ($query, $projection, $key): void {
            $stream = fopen('php://output', 'wb');
            try {
                $columns = null;
                foreach ($query->lazy(500) as $row) {
                    $values = $this->reports->projectRow($projection, $row);
                    if ($columns === null) {
                        $columns = array_keys($values);
                        fputcsv($stream, $columns, escape: '');
                    }
                    $cells = array_map(fn ($column) => $this->cell($column, $values[$column] ?? null), $columns);
                    fputcsv($stream, $cells, escape: '');
                }
                if ($columns === null) {
                    fputcsv($stream, ['No rows for '.$key], escape: '');
                }
            } finally {
                fclose($stream);
            }
        }, 'erp-'.$key.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function cell(string $column, mixed $value): int|string|null
    {
        if ($value === null) {
            return null;
        }
        if (is_int($value) || (str_ends_with($column, '_minor') && preg_match('/\A-?[0-9]+\z/', (string) $value))) {
            return (int) $value;
        }

        return CsvCell::protect((string) $value);
    }

    private function resolve(Request $request): array
    {
        $context = $this->access->context($request, 'enterprise');
        $filters = $request->validate([
            'report' => ['nullable', Rule::in(array_keys(EnterpriseReports::CATALOG))],
            'branch' => 'nullable|integer|min:1', 'warehouse' => 'nullable|integer|min:1',
            'department' => 'nullable|integer|min:1', 'project' => 'nullable|integer|min:1',
            'category' => 'nullable|integer|min:1', 'status' => 'nullable|alpha_dash:ascii|max:30',
        ]);
        if ($id = $filters['branch'] ?? null) {
            abort_if($context->branch && $context->branch->id !== (int) $id, 403);
            $branch = $context->tenant()->branches()->find($id) ?? abort(404);
            $context = new BusinessDataContext($context->membership, $branch);
        }
        $catalog = $this->reports->available($context);
        $key = $filters['report'] ?? array_key_first($catalog);
        abort_unless(isset($catalog[$key]), 403);
        $window = ReportingWindow::fromRequest($request, $this->dashboard->fiscalStartMonth($context) ?: 4);
        [$query, $projection] = array_pad($this->reports->report($context, $key, $window, $filters), 2, null);

        return [$context, $catalog, $key, $window, $filters, $query, $projection];
    }
}
