<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\StockLedger;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InventoryDirectoryController extends Controller
{
    private const WAREHOUSE_TYPES = ['general' => 'General', 'retail' => 'Retail', 'distribution' => 'Distribution', 'other' => 'Other'];

    public function __construct(private readonly InventoryAccess $access, private readonly StockLedger $ledger) {}

    public function suppliers(Request $request, Tenant $tenant, ?int $record = null): View
    {
        $context = $this->access->context($request, 'suppliers', 'purchases');
        $query = $this->access->records($context, 'purchase_suppliers', false);
        $entry = $record ? (clone $query)->find($record) : null;
        abort_if($record && ! $entry, 404);
        $finance = $this->access->allows($context, 'finance');
        $canManage = $context->membership->hasBusinessWideAccess();
        $history = $entry ? $this->access->records($context, $finance ? 'purchase_invoices' : 'purchase_orders')
            ->where('supplier_id', $entry->id)->latest('id')->paginate(20)->withQueryString() : null;
        $rows = $this->filtered($request, $query, ['code', 'name', 'business_name', 'phone', 'email']);

        return view('admin.business.inventory.directory', ['tenant' => $tenant, 'type' => 'suppliers', 'title' => 'Suppliers',
            'entry' => $entry, 'rows' => $rows, 'canManage' => $canManage, 'history' => $history, 'finance' => $finance,
            'fields' => ['name' => 'Supplier name', 'business_name' => 'Business name', 'contact_person' => 'Contact person',
                'phone' => 'Phone', 'email' => 'Email', 'gstin' => 'GSTIN', 'pan' => 'PAN', 'billing_address' => 'Billing address',
                'state_code' => 'State', 'city' => 'City', 'postal_code' => 'Postal code', 'country' => 'Country', 'payment_terms' => 'Payment terms',
                'notes' => 'Internal notes'], 'choices' => ['state_code' => Gst::STATES]]);
    }

    public function saveSupplier(Request $request, Tenant $tenant, ?int $record = null): RedirectResponse
    {
        $id = $this->access->write($request, 'admin', function (BusinessDataContext $context) use ($request, $record) {
            $data = $request->validate([
                ...$this->contactRules(), 'business_name' => ['nullable', 'string', 'max:255'],
                'gstin' => ['nullable', 'string', 'size:15'], 'pan' => ['nullable', 'string', 'regex:/\A[A-Za-z]{5}[0-9]{4}[A-Za-z]\z/'],
                'billing_address' => ['nullable', 'string', 'max:500'], 'state_code' => ['nullable', 'string', Rule::in(array_keys(Gst::STATES))],
                'city' => ['nullable', 'string', 'max:120'], 'postal_code' => ['nullable', 'string', 'max:20'],
                'country' => ['required', 'string', 'max:120'], 'payment_terms' => ['nullable', 'string', 'max:500'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ]);
            if (isset($data['pan'])) {
                $data['pan'] = strtoupper($data['pan']);
            }
            if (isset($data['gstin'])) {
                $data['gstin'] = strtoupper($data['gstin']);
                if (! Gst::validRegistration($data['gstin'], $data['state_code'] ?? '')
                    || (isset($data['pan']) && substr($data['gstin'], 2, 10) !== $data['pan'])
                    || ! in_array(strtolower($data['country']), ['india', 'in'], true)) {
                    throw ValidationException::withMessages(['gstin' => 'Enter a regular Indian GSTIN matching the state and any PAN provided.']);
                }
            }
            $query = $this->access->records($context, 'purchase_suppliers', false);
            if ($record) {
                abort_unless((clone $query)->find($record), 404);
                $query->where('id', $record)->update([...$data, 'updated_at' => now()]);

                return $record;
            }

            return DB::table('purchase_suppliers')->insertGetId([...$data, 'tenant_id' => $context->tenant()->id,
                'code' => $this->ledger->next($context, 'SUP'), 'created_at' => now(), 'updated_at' => now()]);
        }, 'purchases', branch: false);

        return to_route('admin.business.purchases.suppliers.show', [$tenant, $id])->with('success', 'Supplier saved.');
    }

    public function warehouses(Request $request, Tenant $tenant, ?int $record = null): View
    {
        $context = $this->access->context($request, 'history');
        $query = $this->access->records($context, 'inventory_warehouses');
        $entry = $record ? (clone $query)->find($record) : null;
        abort_if($record && ! $entry, 404);
        $canManage = $context->branch && $this->access->allows($context, 'admin');
        $rows = $this->filtered($request, $query->leftJoin('tenant_branches as b', 'b.id', '=', 'inventory_warehouses.branch_id')
            ->select('inventory_warehouses.*', 'b.name as branch_name'), ['inventory_warehouses.code', 'inventory_warehouses.name'], 'inventory_warehouses');

        return view('admin.business.inventory.directory', ['tenant' => $tenant, 'type' => 'warehouses', 'title' => 'Warehouses',
            'entry' => $entry, 'rows' => $rows, 'canManage' => $canManage,
            'fields' => ['code' => 'Warehouse code', 'name' => 'Warehouse name', 'type' => 'Warehouse type', 'address' => 'Address',
                'contact_person' => 'Contact person', 'phone' => 'Phone', 'email' => 'Email'],
            'choices' => ['type' => self::WAREHOUSE_TYPES], 'branch' => $context->branch]);
    }

    public function saveWarehouse(Request $request, Tenant $tenant, ?int $record = null): RedirectResponse
    {
        $id = $this->access->write($request, 'admin', function (BusinessDataContext $context) use ($request, $record) {
            $branch = $context->requireBranch();
            $data = $request->validate([
                ...$this->contactRules(), 'branch_id' => ['required', 'integer'],
                'code' => ['required', 'string', 'max:32', 'regex:/\A[A-Za-z0-9_.-]+\z/',
                    Rule::unique('inventory_warehouses')->where('tenant_id', $context->tenant()->id)->ignore($record)],
                'type' => ['required', Rule::in(array_keys(self::WAREHOUSE_TYPES))],
                'address' => ['nullable', 'string', 'max:500'], 'is_default' => ['required', 'boolean'],
            ]);
            abort_unless((int) $data['branch_id'] === $branch->id, 403);
            $data['code'] = strtoupper($data['code']);
            if ($this->access->records($context, 'inventory_warehouses', false)->where('code', $data['code'])
                ->when($record, fn ($query) => $query->where('id', '<>', $record))->exists()) {
                throw ValidationException::withMessages(['code' => 'This warehouse code is already in use.']);
            }
            $query = $this->access->records($context, 'inventory_warehouses');
            if ($record) {
                abort_unless((clone $query)->find($record), 404);
            }
            if (! $data['active']) {
                if ($record) {
                    $this->ledger->assertLocationCanClose($context->tenant()->id, $branch->id, $record);
                }
                $data['is_default'] = false;
            }
            if ($data['is_default']) {
                (clone $query)->where('is_default', true)->update(['is_default' => false, 'updated_at' => now()]);
            }
            if ($record) {
                $query->where('id', $record)->update([...$data, 'updated_at' => now()]);

                return $record;
            }

            return DB::table('inventory_warehouses')->insertGetId([...$data, 'tenant_id' => $context->tenant()->id,
                'created_at' => now(), 'updated_at' => now()]);
        });

        return to_route('admin.business.inventory.warehouses.show', [$tenant, $id])->with('success', 'Warehouse saved.');
    }

    private function filtered(Request $request, Builder $query, array $columns, ?string $table = null): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'type' => ['nullable', Rule::in(array_keys(self::WAREHOUSE_TYPES))]]);
        $prefix = $table ? $table.'.' : '';
        if (isset($data['search'])) {
            $search = '%'.strtr($data['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $sub) use ($columns, $search) {
                foreach ($columns as $column) {
                    $sub->orWhereRaw($column." like ? escape '!'", [$search]);
                }
            });
        }
        if (isset($data['status'])) {
            $query->where($prefix.'active', $data['status'] === 'active');
        }
        if ($table && isset($data['type'])) {
            $query->where($prefix.'type', $data['type']);
        }

        return $query->orderBy($prefix.'name')->orderBy($prefix.'id')->paginate(20)->withQueryString();
    }

    private function contactRules(): array
    {
        return ['name' => ['required', 'string', 'max:255'], 'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'], 'active' => ['required', 'boolean']];
    }
}
