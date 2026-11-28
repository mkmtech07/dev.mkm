<?php

namespace App\Services\Pos;

use App\Enums\BusinessRole;
use App\Models\TenantMembership;
use App\Services\Accounting\OperationalAccounting;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Inventory\StockLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class Registers
{
    public function __construct(private readonly PosAccess $access, private readonly StockLedger $stock,
        private readonly OperationalAccounting $accounting) {}

    public function availableCounters(BusinessDataContext $context): Query
    {
        $context->requireBranch();

        return $this->access->records($context, 'pos_counters')->where('pos_counters.active', true)
            ->join('inventory_warehouses', 'inventory_warehouses.id', '=', 'pos_counters.warehouse_id')
            ->where('inventory_warehouses.active', true)
            ->when($context->membership->role === BusinessRole::Cashier, fn (Query $query) => $query->whereExists(
                DB::table('pos_counter_assignments')->selectRaw('1')->whereColumn('counter_id', 'pos_counters.id')
                    ->where('membership_id', $context->membership->id),
            ))->select('pos_counters.*', 'inventory_warehouses.name as warehouse_name');
    }

    public function shift(BusinessDataContext $context, int $id, bool $lock = false): stdClass
    {
        $context->requireBranch();
        $shift = $this->access->records($context, 'pos_shifts')->whereNull('closed_at')
            ->where('cashier_id', $context->membership->user_id)->when($lock, fn (Query $rows) => $rows->lockForUpdate())->find($id);
        abort_unless($shift, 403, 'Open your own shift at this branch before selling.');
        $counter = $this->availableCounters($context)->where('pos_counters.id', $shift->counter_id)->first();
        abort_unless($counter && (int) $counter->warehouse_id === (int) $shift->warehouse_id, 403, 'This counter or warehouse is unavailable.');

        return $shift;
    }

    public function cashierCandidates(BusinessDataContext $context): Builder
    {
        return TenantMembership::query()->where('tenant_id', $context->tenant()->id)->active()
            ->where('role', BusinessRole::Cashier->value)->whereHas('branches', fn (Builder $branches) => $branches->whereKey($context->requireBranch()->id));
    }

    public function saveCounter(BusinessDataContext $context, array $data, ?int $id): int
    {
        $counters = $this->access->records($context, 'pos_counters');
        $existing = $id ? (clone $counters)->lockForUpdate()->find($id) : null;
        abort_if($id && ! $existing, 404);
        $warehouseId = (int) $data['warehouse_id'];
        $retainingRetiredLocation = ! $data['active'] && $existing && (int) $existing->warehouse_id === $warehouseId;
        $warehouse = $retainingRetiredLocation
            ? ($this->access->records($context, 'inventory_warehouses')->find($warehouseId) ?? abort(404))
            : $this->stock->warehouse($context, $warehouseId);
        $code = strtoupper($data['code']);
        if (DB::table('pos_counters')->where('tenant_id', $warehouse->tenant_id)->where('code', $code)
            ->when($id, fn (Query $rows) => $rows->where('id', '!=', $id))->exists()) {
            throw ValidationException::withMessages(['code' => 'This counter code is already in use in this business.']);
        }

        $canAssign = $context->membership->hasBusinessWideAccess();
        abort_if(! $canAssign && isset($data['assignments']), 403, 'Only an Owner or Business Admin can change cashier assignments.');
        $assignments = $data['assignments'] ?? [];
        if ($canAssign && count($assignments) !== $this->cashierCandidates($context)->whereKey($assignments)->count()) {
            throw ValidationException::withMessages(['assignments' => 'Assign active cashiers who have access to this branch.']);
        }
        if ($existing) {
            $open = $this->access->records($context, 'pos_shifts')->where('open_counter_id', $id)->first();
            if ($open && (! $data['active'] || (int) $existing->warehouse_id !== (int) $warehouse->id)) {
                throw ValidationException::withMessages(['active' => 'Close the open shift before deactivating the counter or changing its warehouse.']);
            }
            if ($canAssign && $open && $this->cashierCandidates($context)->where('user_id', $open->cashier_id)->whereNotIn('id', $assignments)->exists()) {
                throw ValidationException::withMessages(['assignments' => 'Close the open shift before removing the assigned cashier.']);
            }
        }

        $values = [
            ...$this->stock->scope($warehouse), 'code' => $code, 'name' => $data['name'], 'active' => $data['active'],
            'paper_mm' => $data['paper_mm'], 'receipt_header' => $data['receipt_header'] ?? null, 'receipt_footer' => $data['receipt_footer'] ?? null,
            'updated_by' => $context->membership->user_id, 'updated_at' => now(),
        ];
        if ($id) {
            (clone $counters)->where('id', $id)->update($values);
        } else {
            $id = DB::table('pos_counters')->insertGetId([...$values, 'created_at' => now()]);
        }

        if (! $canAssign) {
            return $id;
        }
        $currentAssignments = DB::table('pos_counter_assignments')->where('counter_id', $id);
        $previous = (clone $currentAssignments)->pluck('membership_id')->all();
        (clone $currentAssignments)->whereNotIn('membership_id', $assignments)->delete();
        foreach (array_diff($assignments, $previous) as $membershipId) {
            DB::table('pos_counter_assignments')->insert([
                'tenant_id' => $warehouse->tenant_id, 'branch_id' => $warehouse->branch_id, 'counter_id' => $id,
                'membership_id' => $membershipId, 'assigned_by' => $context->membership->user_id, 'created_at' => now(),
            ]);
        }

        return $id;
    }

    public function open(BusinessDataContext $context, int $counterId, mixed $openingAmount): int
    {
        $counter = $this->availableCounters($context)->where('pos_counters.id', $counterId)->first();
        abort_unless($counter, 404, 'Choose an available counter assigned to you.');
        $cashier = $context->membership->user_id;
        if (DB::table('pos_shifts')->where('tenant_id', $counter->tenant_id)
            ->where(fn (Query $rows) => $rows->where('open_counter_id', $counterId)->orWhere('open_cashier_id', $cashier))->exists()) {
            throw ValidationException::withMessages(['counter_id' => 'This counter or cashier already has an open shift.']);
        }

        $amount = BillingAmounts::input($openingAmount, 2, 'opening');
        $id = DB::table('pos_shifts')->insertGetId([
            'tenant_id' => $counter->tenant_id, 'branch_id' => $counter->branch_id, 'counter_id' => $counter->id,
            'warehouse_id' => $counter->warehouse_id, 'cashier_id' => $cashier,
            'opening_minor' => $amount, 'opened_at' => now(),
        ]);
        $this->accounting->drawer($context, 'pos_shift_open', $id, today(Gst::TIMEZONE)->toDateString(), $amount);

        return $id;
    }

    public function close(BusinessDataContext $context, int $id, array $data): void
    {
        $shift = $this->access->cashierRecords($context, 'pos_shifts')->lockForUpdate()->find($id);
        abort_unless($shift, 404);
        $otherCashier = (int) $shift->cashier_id !== $context->membership->user_id;
        abort_if($otherCashier && ! $this->access->allows($context, 'manage'), 403);
        if ($shift->closed_at) {
            throw ValidationException::withMessages(['counted' => 'This shift has already been closed.']);
        }

        $expected = $this->drawer($shift)['expected'];
        $counted = BillingAmounts::input($data['counted'], 2, 'counted');
        if (($otherCashier || $counted !== $expected) && empty($data['notes'])) {
            throw ValidationException::withMessages(['notes' => 'Enter a reason for the discrepancy or for closing another cashier’s shift.']);
        }
        DB::table('pos_shifts')->where('id', $id)->update([
            'expected_minor' => $expected, 'counted_minor' => $counted, 'difference_minor' => $counted - $expected,
            'closing_notes' => $data['notes'] ?? null, 'closed_by' => $context->membership->user_id, 'closed_at' => now(),
        ]);
        $this->accounting->drawer($context, 'pos_shift_close', $id, today(Gst::TIMEZONE)->toDateString(), -$counted);
    }

    public function drawer(stdClass $shift): array
    {
        $movements = DB::table('pos_cash_movements')->where('shift_id', $shift->id)->select('kind')
            ->selectRaw('SUM(amount_minor) as amount')->groupBy('kind')->pluck('amount', 'kind');

        return [
            'sale' => (int) ($movements['sale'] ?? 0), 'refund' => (int) ($movements['refund'] ?? 0),
            'cash_in' => (int) ($movements['cash_in'] ?? 0), 'cash_out' => (int) ($movements['cash_out'] ?? 0),
            'expected' => (int) ($shift->expected_minor ?? ($shift->opening_minor + $movements->sum())),
        ];
    }

    public function adjust(BusinessDataContext $context, int $id, array $data): void
    {
        $shift = $this->access->records($context, 'pos_shifts')->lockForUpdate()->find($id);
        abort_unless($shift, 404);
        $amount = BillingAmounts::input($data['amount'], 2, 'amount') * ($data['kind'] === 'cash_out' ? -1 : 1);
        $existing = DB::table('pos_cash_movements')->where('tenant_id', $shift->tenant_id)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            abort_unless((int) $existing->shift_id === $id && (int) $existing->created_by === $context->membership->user_id
                && (int) $existing->amount_minor === $amount && $existing->reason === $data['reason'], 409);

            return;
        }
        $this->stock->warehouse($context, (int) $shift->warehouse_id);
        if ($shift->closed_at || $amount === 0 || $this->drawer($shift)['expected'] + $amount < 0) {
            throw ValidationException::withMessages(['amount' => 'Use a positive amount on an open shift with sufficient drawer cash.']);
        }
        $this->cash($context, $shift, $data['kind'], $amount, [
            'reason' => $data['reason'], 'request_key' => $data['request_key'],
        ]);
    }

    public function cash(BusinessDataContext $context, stdClass $shift, string $kind, int $amount, array $details): void
    {
        $id = DB::table('pos_cash_movements')->insertGetId([
            ...$this->scope($shift), 'created_by' => $context->membership->user_id, 'created_at' => now(),
            'kind' => $kind, 'amount_minor' => $amount, ...$details,
        ]);
        if (in_array($kind, ['cash_in', 'cash_out'], true)) {
            $this->accounting->drawer($context, 'pos_cash_transfer', $id, today(Gst::TIMEZONE)->toDateString(), $amount);
        }
    }

    public function scope(stdClass $shift): array
    {
        return ['tenant_id' => $shift->tenant_id, 'branch_id' => $shift->branch_id, 'counter_id' => $shift->counter_id, 'shift_id' => $shift->id];
    }
}
