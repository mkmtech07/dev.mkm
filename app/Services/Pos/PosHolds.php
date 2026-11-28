<?php

namespace App\Services\Pos;

use App\Services\Billing\BillingAmounts;
use App\Services\BusinessDataContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class PosHolds
{
    public function __construct(private readonly PosAccess $access, private readonly PosCatalog $catalog) {}

    public function record(BusinessDataContext $context, stdClass $shift, int $id, bool $lock = false): stdClass
    {
        return $this->access->cashierRecords($context, 'pos_holds')->where('counter_id', $shift->counter_id)
            ->when($lock, fn ($rows) => $rows->lockForUpdate())->find($id) ?? abort(404);
    }

    public function assertCurrent(stdClass $hold, int $version): void
    {
        abort_unless($hold->status === 'held' && (int) $hold->version === $version, 409, 'This held bill changed. Reload the held bills list.');
    }

    public function save(BusinessDataContext $context, stdClass $shift, array $data): stdClass
    {
        $holds = $this->access->cashierRecords($context, 'pos_holds')->where('counter_id', $shift->counter_id);
        $existing = isset($data['hold_id']) ? $this->record($context, $shift, $data['hold_id'], true) : null;
        if ($existing) {
            $this->assertCurrent($existing, $data['version']);
        } else {
            $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
            $duplicate = DB::table('pos_holds')->where('tenant_id', $shift->tenant_id)->where('request_key', $data['request_key'])->first();
            if ($duplicate) {
                abort_unless((int) $duplicate->cashier_id === $context->membership->user_id
                    && (int) $duplicate->counter_id === (int) $shift->counter_id && hash_equals($duplicate->request_hash, $hash),
                    409, 'This request key was already used. Check the held bills list.');

                return $duplicate;
            }
        }
        $quote = $this->catalog->quote($context, $shift, $data, checkStock: false);
        $values = [
            'customer_id' => $data['customer_id'] ?? null, 'label' => $data['label'] ?? null, 'place_of_supply' => $data['place_of_supply'] ?? null,
            'updated_by' => $context->membership->user_id, 'updated_at' => now(),
        ];
        if ($existing) {
            $id = $existing->id;
            (clone $holds)->where('id', $id)->update([...$values, 'version' => $existing->version + 1]);
            DB::table('pos_hold_lines')->where('hold_id', $id)->delete();
        } else {
            $id = DB::table('pos_holds')->insertGetId([
                ...$values, 'tenant_id' => $shift->tenant_id, 'branch_id' => $shift->branch_id, 'counter_id' => $shift->counter_id,
                'cashier_id' => $context->membership->user_id, 'request_key' => $data['request_key'], 'request_hash' => $hash,
                'reference' => 'H-'.strtoupper(Str::random(12)), 'created_at' => now(),
            ]);
        }
        DB::table('pos_hold_lines')->insert(array_map(fn ($line) => [
            'tenant_id' => $shift->tenant_id, 'branch_id' => $shift->branch_id, 'counter_id' => $shift->counter_id, 'hold_id' => $id,
            'item_id' => $line['item_id'], 'quantity_milli' => $line['quantity_milli'], 'discount_type' => $line['discount_type'],
            'discount_input' => $line['discount_input'],
        ], $quote['lines']));

        return (clone $holds)->find($id);
    }

    public function resume(BusinessDataContext $context, stdClass $shift, int $id): array
    {
        $hold = $this->record($context, $shift, $id);
        abort_unless($hold->status === 'held', 409, 'This held bill is no longer open.');
        $lines = DB::table('pos_hold_lines')->where('hold_id', $id)->orderBy('id')->get()->map(fn ($line) => [
            'item_id' => (int) $line->item_id, 'quantity' => BillingAmounts::format((int) $line->quantity_milli, 3),
            'discount_type' => $line->discount_type, 'discount' => BillingAmounts::format((int) $line->discount_input),
        ])->all();
        // Return the saved cart even if catalog or stock changes require an edit before checkout.
        $data = ['customer_id' => $hold->customer_id, 'place_of_supply' => $hold->place_of_supply, 'lines' => $lines];
        $items = $this->catalog->items($context, $shift)->whereIn('billing_items.id', array_column($lines, 'item_id'))->get()->keyBy('id');
        $result = [
            'hold' => ['id' => $hold->id, 'version' => $hold->version, 'reference' => $hold->reference, 'label' => $hold->label],
            'customer_id' => $hold->customer_id, 'place_of_supply' => $hold->place_of_supply, 'lines' => array_map(fn ($line) => [
                ...$line, 'item' => $items->get($line['item_id']),
            ], $lines),
        ];
        try {
            return [...$result, 'quote' => $this->catalog->publicQuote($this->catalog->quote($context, $shift, $data))];
        } catch (ValidationException $error) {
            return [...$result, 'errors' => $error->errors()];
        }
    }

    public function cancel(BusinessDataContext $context, stdClass $shift, int $id, int $version): void
    {
        $hold = $this->record($context, $shift, $id, true);
        $this->assertCurrent($hold, $version);
        DB::table('pos_holds')->where('id', $id)->update([
            'status' => 'cancelled', 'version' => $version + 1, 'updated_at' => now(), 'updated_by' => $context->membership->user_id,
        ]);
    }
}
