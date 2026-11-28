<?php

namespace App\Http\Controllers\Admin\Pos;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Billing\BillingAmounts;
use App\Services\BusinessDataContext;
use App\Services\Pos\PosAccess;
use App\Services\Pos\PosCatalog;
use App\Services\Pos\Registers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function __construct(private readonly PosAccess $access, private readonly Registers $registers) {}

    public function counters(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'manage');
        $filters = $request->validate(['search' => 'nullable|string|max:100', 'status' => 'nullable|in:active,inactive']);
        $counters = $this->counterDetails($context)
            ->when(isset($filters['search']), function ($rows) use ($filters) {
                $pattern = PosCatalog::pattern($filters['search']);
                $rows->where(fn ($query) => $query->whereRaw("pos_counters.name like ? escape '!'", [$pattern])
                    ->orWhereRaw("pos_counters.code like ? escape '!'", [$pattern]));
            })->when(isset($filters['status']), fn ($rows) => $rows->where('pos_counters.active', $filters['status'] === 'active'))
            ->orderBy('pos_counters.name')->paginate(25)->withQueryString();

        return view('admin.business.pos.counters', compact('tenant', 'context', 'counters', 'filters'));
    }

    public function counter(Request $request, Tenant $tenant, int $record): View
    {
        $context = $this->access->context($request, 'manage');
        $counter = $this->counterDetails($context)->where('pos_counters.id', $record)->first() ?? abort(404);
        $assignments = DB::table('pos_counter_assignments')->where('counter_id', $record)
            ->join('tenant_memberships', 'tenant_memberships.id', '=', 'pos_counter_assignments.membership_id')
            ->join('users', 'users.id', '=', 'tenant_memberships.user_id')->orderBy('users.name')->pluck('users.name');
        $openShift = $this->access->records($context, 'pos_shifts')->where('open_counter_id', $record)->value('id');

        return view('admin.business.pos.counter', compact('tenant', 'context', 'counter', 'assignments', 'openShift'));
    }

    public function counterForm(Request $request, Tenant $tenant, ?int $record = null): View
    {
        $context = $this->access->context($request, 'manage');
        $branch = $context->requireBranch();
        $counter = $record ? ($this->access->records($context, 'pos_counters')->find($record) ?? abort(404)) : null;
        $warehouses = $this->access->records($context, 'inventory_warehouses')
            ->where(fn ($rows) => $rows->where('active', true)->when($counter, fn ($query) => $query->orWhere('id', $counter->warehouse_id)))
            ->orderBy('name')->get();
        $canAssign = $context->membership->hasBusinessWideAccess();
        $cashiers = $canAssign ? $this->registers->cashierCandidates($context)->with('user:id,name')->get()->sortBy('user.name') : collect();
        $assigned = $canAssign && $record ? DB::table('pos_counter_assignments')->where('counter_id', $record)->pluck('membership_id')->all() : [];

        return view('admin.business.pos.counter-form', compact('tenant', 'branch', 'counter', 'warehouses', 'canAssign', 'cashiers', 'assigned'));
    }

    public function saveCounter(Request $request, Tenant $tenant, ?int $record = null): RedirectResponse
    {
        $id = $this->access->write($request, 'manage', fn (BusinessDataContext $context) => $this->registers->saveCounter(
            $context, $request->validate([
                'name' => 'required|string|max:255', 'code' => 'required|string|max:32|regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/',
                'warehouse_id' => 'required|integer|min:1', 'active' => 'required|boolean', 'paper_mm' => ['required', Rule::in([58, 80])],
                'receipt_header' => 'nullable|string|max:500', 'receipt_footer' => 'nullable|string|max:500',
                'assignments' => 'sometimes|array|list|max:200', 'assignments.*' => 'required|integer|min:1|distinct',
            ]), $record,
        ));

        return to_route('admin.business.pos.counters.show', [$tenant, $id])->with('success', 'Counter saved.');
    }

    public function shifts(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'read', recovery: true);
        $enabled = $this->access->enabled($context);
        $recovering = ! $enabled;
        abort_if($recovering && ! $this->access->allows($context, 'close'), 403);
        $filters = $request->validate([
            'status' => 'nullable|in:open,closed', 'counter_id' => 'nullable|integer|min:1', 'cashier_id' => 'nullable|integer|min:1',
            'branch' => 'nullable|integer|min:1', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ]);
        $shifts = $this->shiftDetails($context)
            ->when($recovering || ($filters['status'] ?? null) === 'open', fn ($rows) => $rows->whereNull('pos_shifts.closed_at'))
            ->when(! $recovering && ($filters['status'] ?? null) === 'closed', fn ($rows) => $rows->whereNotNull('pos_shifts.closed_at'))
            ->when(isset($filters['branch']), fn ($rows) => $rows->where('pos_shifts.branch_id', $filters['branch']))
            ->when(isset($filters['counter_id']), fn ($rows) => $rows->where('pos_shifts.counter_id', $filters['counter_id']))
            ->when(isset($filters['cashier_id']), fn ($rows) => $rows->where('pos_shifts.cashier_id', $filters['cashier_id']))
            ->when(isset($filters['from']), fn ($rows) => $rows->where('pos_shifts.opened_at', '>=', $this->dateBound($filters['from'])))
            ->when(isset($filters['to']), fn ($rows) => $rows->where('pos_shifts.opened_at', '<', $this->dateBound($filters['to'], true)))
            ->orderByDesc('pos_shifts.id')->paginate(25)->withQueryString();
        $counters = $enabled && $context->branch && $this->access->allows($context, 'operate')
            ? $this->registers->availableCounters($context)->orderBy('pos_counters.name')->get() : collect();

        return view('admin.business.pos.shifts', compact('tenant', 'context', 'enabled', 'shifts', 'counters', 'filters'));
    }

    public function shift(Request $request, Tenant $tenant, int $record, bool $print = false): View
    {
        $context = $this->access->context($request, 'read', recovery: ! $print);
        $enabled = $this->access->enabled($context);
        $shift = $this->shiftDetails($context)->where('pos_shifts.id', $record)->first() ?? abort(404);
        abort_unless($enabled || (! $shift->closed_at && $this->access->allows($context, 'close')), 403);
        $drawer = $this->registers->drawer($shift);
        $movements = DB::table('pos_cash_movements')->where('shift_id', $shift->id)->join('users', 'users.id', '=', 'pos_cash_movements.created_by')
            ->select('pos_cash_movements.*', 'users.name as actor_name')->orderByDesc('pos_cash_movements.id')->paginate(40);
        $canClose = $context->branch && ! $shift->closed_at && $this->access->allows($context, 'close');
        $canAdjust = $canClose && $enabled && $this->access->allows($context, 'manage');

        return view($print ? 'admin.business.pos.shift-print' : 'admin.business.pos.shift',
            compact('tenant', 'context', 'shift', 'drawer', 'movements', 'canClose', 'canAdjust', 'enabled'));
    }

    public function printShift(Request $request, Tenant $tenant, int $record): View
    {
        return $this->shift($request, $tenant, $record, print: true);
    }

    public function open(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->access->write($request, 'operate', function (BusinessDataContext $context) use ($request): void {
            $data = $request->validate(['counter_id' => 'required|integer|min:1', 'opening' => 'required']);
            $this->registers->open($context, $data['counter_id'], $data['opening']);
        });

        return to_route('admin.business.pos.sell', $tenant)->with('success', 'Shift opened.');
    }

    public function close(Request $request, Tenant $tenant, int $record): RedirectResponse
    {
        $this->access->write($request, 'close', fn (BusinessDataContext $context) => $this->registers->close(
            $context, $record, $request->validate(['counted' => 'required', 'notes' => 'nullable|string|max:500']),
        ), recovery: true);

        return to_route('admin.business.pos.shifts.index', $tenant)->with('success', 'Shift reconciled and closed.');
    }

    public function movement(Request $request, Tenant $tenant, int $record): RedirectResponse
    {
        $this->access->write($request, 'manage', fn (BusinessDataContext $context) => $this->registers->adjust(
            $context, $record, $request->validate(['kind' => 'required|in:cash_in,cash_out', 'amount' => 'required',
                'reason' => 'required|string|max:500', 'request_key' => 'required|uuid']),
        ));

        return to_route('admin.business.pos.shifts.show', [$tenant, $record])->with('success', 'Cash movement recorded.');
    }

    public function settings(Request $request, Tenant $tenant, PosCatalog $catalog): View
    {
        $context = $this->access->context($request, 'settings');
        $settings = $catalog->settings($context);

        return view('admin.business.pos.settings', compact('tenant', 'context', 'settings'));
    }

    public function saveSettings(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->access->write($request, 'settings', function (BusinessDataContext $context) use ($request): void {
            $data = $request->validate(['discount_limit' => 'required', 'return_policy' => 'nullable|string|max:500']);
            $limit = BillingAmounts::input($data['discount_limit'], 2, 'discount_limit', 3);
            if ($limit > 10000) {
                throw \Illuminate\Validation\ValidationException::withMessages(['discount_limit' => 'Enter a percentage between 0 and 100.']);
            }
            DB::table('pos_settings')->upsert([[
                'tenant_id' => $context->tenant()->id, 'cashier_discount_bps' => $limit, 'return_policy' => $data['return_policy'] ?? null,
                'updated_by' => $context->membership->user_id, 'created_at' => now(), 'updated_at' => now(),
            ]], ['tenant_id'], ['cashier_discount_bps', 'return_policy', 'updated_by', 'updated_at']);
        });

        return to_route('admin.business.pos.settings.edit', $tenant)->with('success', 'POS settings saved.');
    }

    private function counterDetails(BusinessDataContext $context): \Illuminate\Database\Query\Builder
    {
        return $this->access->records($context, 'pos_counters')->join('tenant_branches', 'tenant_branches.id', '=', 'pos_counters.branch_id')
            ->join('inventory_warehouses', 'inventory_warehouses.id', '=', 'pos_counters.warehouse_id')
            ->select('pos_counters.*', 'tenant_branches.name as branch_name', 'inventory_warehouses.name as warehouse_name',
                'inventory_warehouses.active as warehouse_active');
    }

    private function shiftDetails(BusinessDataContext $context): \Illuminate\Database\Query\Builder
    {
        return $this->access->cashierRecords($context, 'pos_shifts')->join('pos_counters', 'pos_counters.id', '=', 'pos_shifts.counter_id')
            ->join('tenant_branches', 'tenant_branches.id', '=', 'pos_shifts.branch_id')
            ->join('inventory_warehouses', 'inventory_warehouses.id', '=', 'pos_shifts.warehouse_id')
            ->join('users', 'users.id', '=', 'pos_shifts.cashier_id')->leftJoin('users as closers', 'closers.id', '=', 'pos_shifts.closed_by')
            ->select('pos_shifts.*', 'pos_counters.name as counter_name', 'tenant_branches.name as branch_name',
                'inventory_warehouses.name as warehouse_name', 'users.name as cashier_name', 'closers.name as closer_name');
    }

    private function dateBound(string $date, bool $nextDay = false): string
    {
        return \Illuminate\Support\Carbon::parse($date, \App\Services\Billing\Gst::TIMEZONE)->addDays((int) $nextDay)
            ->setTimezone(config('app.timezone'))->toDateTimeString();
    }
}
