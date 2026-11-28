<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Billing\BillingItem;
use App\Models\Tenant;
use App\Services\Billing\BillingAmounts;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\InventoryReports;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryReportController extends Controller
{
    private const STOCK_VIEWS = ['items' => 'Current stock', 'branches' => 'Branch stock', 'warehouses' => 'Warehouse stock',
        'low' => 'Low stock', 'out' => 'Out of stock', 'valuation' => 'Inventory valuation', 'transit' => 'Stock in transit', 'movements' => 'Stock movements'];

    private const PURCHASE_VIEWS = ['purchases' => 'Purchases', 'outstanding' => 'Supplier outstanding'];

    private const MOVEMENT_TYPES = ['opening' => 'Opening stock', 'purchase_receipt' => 'Purchase receiving', 'sale' => 'Sales invoice',
        'sales_return' => 'Sales return', 'purchase_return' => 'Purchase return', 'adjustment_in' => 'Adjustment increase',
        'adjustment_out' => 'Adjustment decrease', 'transfer_out' => 'Transfer out', 'transfer_in' => 'Transfer in'];

    private const LABELS = [
        'code' => 'Code', 'name' => 'Item', 'unit' => 'Unit', 'quantity_milli' => 'Quantity', 'reorder_milli' => 'Reorder level',
        'value_minor' => 'Value (INR)', 'unit_cost_minor' => 'Unit cost (INR)', 'branch' => 'Branch', 'warehouse' => 'Warehouse',
        'number' => 'Document', 'invoice_date' => 'Invoice date', 'supplier_reference' => 'Supplier reference', 'supplier' => 'Supplier',
        'gst_minor' => 'GST (INR)', 'taxable_minor' => 'Subtotal (INR)', 'total_minor' => 'Total (INR)', 'paid_minor' => 'Paid (INR)',
        'credited_minor' => 'Credits (INR)', 'balance_minor' => 'Outstanding (INR)', 'invoices' => 'Invoices', 'movement_date' => 'Date',
        'kind' => 'Movement', 'reference_type' => 'Reference type', 'reference_id' => 'Reference ID', 'reference_line_id' => 'Line ID',
        'before_milli' => 'Previous quantity', 'after_milli' => 'Resulting quantity', 'actor' => 'Posted by', 'notes' => 'Notes',
        'movement_id' => 'Movement ID', 'corrects_movement_id' => 'Corrects movement ID',
        'source' => 'Source warehouse', 'destination' => 'Destination warehouse', 'dispatched_at' => 'Dispatched at',
    ];

    public function __construct(private readonly InventoryAccess $access, private readonly InventoryReports $reports) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $page = $this->data($request);
        $rows = $page['query']->paginate(25)->withQueryString();

        return view('admin.business.inventory.reports', ['tenant' => $tenant, 'rows' => $rows, ...$page]);
    }

    public function export(Request $request, Tenant $tenant): StreamedResponse
    {
        ['query' => $query, 'columns' => $columns, 'view' => $view] = $this->data($request);

        return response()->streamDownload(function () use ($query, $columns) {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, array_values($columns), ',', '"', '');
            foreach ($query->cursor() as $row) {
                $cells = [];
                foreach ($columns as $column => $label) {
                    $value = self::cell($column, $row->$column);
                    $cells[] = str_ends_with($column, '_milli') || str_ends_with($column, '_minor') ? $value : CsvCell::protect($value);
                }
                fputcsv($output, $cells, ',', '"', '');
            }
            fclose($output);
        }, $view.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public static function cell(string $column, mixed $value): string
    {
        return match (true) {
            str_ends_with($column, '_milli') => BillingAmounts::format((int) $value, 3),
            str_ends_with($column, '_minor') => BillingAmounts::format((int) $value),
            $column === 'kind' => self::MOVEMENT_TYPES[$value] ?? $value,
            default => (string) $value,
        };
    }

    private function data(Request $request): array
    {
        $purchase = $request->routeIs('admin.business.purchases.*');
        $overview = $request->routeIs('admin.business.inventory.stock.*');
        $movements = $request->routeIs('admin.business.inventory.movements.*');
        $context = $this->access->context($request, $purchase ? 'finance' : ($overview ? 'stock' : 'history'), $purchase ? 'purchases' : 'inventory');
        $finance = $this->access->allows($context, 'finance');
        $views = $purchase ? self::PURCHASE_VIEWS : match (true) {
            $overview => array_intersect_key(self::STOCK_VIEWS, array_flip(['items', 'branches', 'warehouses', 'low', 'out'])),
            $movements => ['movements' => self::STOCK_VIEWS['movements']],
            $finance => self::STOCK_VIEWS,
            default => array_diff_key(self::STOCK_VIEWS, ['valuation' => true]),
        };
        $filters = $request->validate([
            'view' => ['nullable', Rule::in(array_keys($views))], 'kind' => ['nullable', Rule::in(array_keys(self::MOVEMENT_TYPES))],
            'branch_id' => ['nullable', 'integer', 'min:1'], 'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'item_id' => ['nullable', 'integer', 'min:1'], 'supplier_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $view = $filters['view'] = $filters['view'] ?? array_key_first($views);
        $warehouses = $this->access->records($context, 'inventory_warehouses')->orderBy('name')->get(['id', 'name']);
        $branches = $this->access->branches($context)->whereIn('tenant_branches.id', $this->access->selectedBranches($context))->orderBy('name')->get(['id', 'name']);
        $items = $context->businessRecords(BillingItem::class)->when(! $purchase, fn ($query) => $query->where('track_inventory', true))
            ->orderBy('name')->get(['id', 'name', 'code']);
        $suppliers = $purchase ? $this->access->records($context, 'purchase_suppliers', false)->orderBy('name')->get(['id', 'name', 'code']) : collect();
        foreach (['warehouse_id' => $warehouses, 'branch_id' => $branches, 'item_id' => $items, 'supplier_id' => $suppliers] as $field => $options) {
            abort_if(isset($filters[$field]) && ! $options->contains('id', (int) $filters[$field]), 404);
        }
        $costs = $finance && ! $overview;
        [$query, $keys] = match ($view) {
            'purchases' => [$this->reports->purchases($context, $filters), ['number', 'invoice_date', 'supplier', 'supplier_reference', 'branch', 'warehouse',
                'taxable_minor', 'gst_minor', 'total_minor', 'paid_minor', 'credited_minor', 'balance_minor']],
            'outstanding' => [$this->reports->purchases($context, $filters), ['code', 'supplier', 'invoices', 'balance_minor']],
            'movements' => [$this->reports->movements($context, $filters, $costs), ['movement_date', 'movement_id', 'kind', 'name', 'branch', 'warehouse', 'unit',
                'quantity_milli', 'before_milli', 'after_milli', 'reference_type', 'reference_id', 'reference_line_id', 'corrects_movement_id', 'actor', 'notes',
                ...($costs ? ['unit_cost_minor', 'value_minor'] : [])]],
            'transit' => [$this->reports->transit($context, $filters, $costs), ['number', 'dispatched_at', 'source', 'destination', 'name', 'unit',
                'quantity_milli', ...($costs ? ['value_minor'] : [])]],
            'branches', 'warehouses' => [$this->reports->locations($context, $filters, $costs), ['branch', ...($view === 'warehouses' ? ['warehouse'] : []),
                'code', 'name', 'unit', 'quantity_milli', ...($costs ? ['value_minor'] : [])]],
            default => [$this->reports->stock($context, $filters, $costs)->orderBy('i.name')->orderBy('i.code'),
                ['code', 'name', 'unit', 'quantity_milli', 'reorder_milli', ...($costs ? ['value_minor'] : [])]],
        };
        $totals = [];
        $summary = DB::query()->fromSub((clone $query)->reorder(), 'report');
        foreach (array_intersect($keys, ['value_minor', 'total_minor', 'gst_minor', 'balance_minor']) as $key) {
            $totals[self::LABELS[$key]] = self::cell($key, (clone $summary)->sum($key));
        }
        $columns = array_combine($keys, array_map(fn ($key) => self::LABELS[$key], $keys));
        $route = $purchase ? 'purchases.reports' : ($overview ? 'inventory.stock' : ($movements ? 'inventory.movements' : 'inventory.reports'));
        $types = self::MOVEMENT_TYPES;

        return compact('query', 'columns', 'view', 'views', 'filters', 'warehouses', 'branches', 'items', 'suppliers', 'purchase', 'route', 'types', 'totals');
    }
}
