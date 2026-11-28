<?php

namespace App\Services\Pos;

use App\Models\TenantCustomer;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\BillingProfiles;
use App\Services\Billing\Gst;
use App\Services\Billing\SalesInvoices;
use App\Services\BusinessDataContext;
use App\Services\Inventory\AvailableStock;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class PosCatalog
{
    public function __construct(private readonly BillingProfiles $profiles, private readonly SalesInvoices $invoices,
        private readonly PosAccess $access) {}

    public function items(BusinessDataContext $context, stdClass $shift): Builder
    {
        $query = DB::table('billing_items')->where('billing_items.tenant_id', $context->tenant()->id)->where('billing_items.active', true)
            ->select('billing_items.id', 'billing_items.name', 'billing_items.code', 'billing_items.unit', 'billing_items.category',
                'billing_items.type', 'billing_items.track_inventory', 'billing_items.selling_minor', 'billing_items.tax_bps', 'billing_items.tax_inclusive');

        return AvailableStock::catalog($query, $context->tenant()->id, $shift->warehouse_id);
    }

    public function settings(BusinessDataContext $context): stdClass
    {
        return DB::table('pos_settings')->where('tenant_id', $context->tenant()->id)->first()
            ?? (object) ['cashier_discount_bps' => 0, 'return_policy' => null];
    }

    public function quote(BusinessDataContext $context, stdClass $shift, array $data, bool $checkStock = true): array
    {
        $supplier = $this->profiles->forBranch($context);
        $customer = isset($data['customer_id']) ? $context->businessRecords(TenantCustomer::class)->where('status', TenantCustomer::ACTIVE)
            ->whereKey($data['customer_id'])->first() : null;
        if (isset($data['customer_id']) && ! $customer) {
            throw ValidationException::withMessages(['customer_id' => 'Select an active customer from this business.']);
        }

        $place = $data['place_of_supply'] ?? $supplier['state_code'];
        if ($place !== $supplier['state_code'] && ! $this->access->allows($context, 'manage')) {
            throw ValidationException::withMessages(['place_of_supply' => 'Ask a manager to handle an interstate sale with a complete customer record.']);
        }
        $invoiceData = [
            'branch_id' => (int) $shift->branch_id, 'invoice_date' => today(Gst::TIMEZONE)->toDateString(),
            'customer_id' => $customer?->id, 'place_of_supply' => $place, 'lines' => $data['lines'],
        ];
        if ($customer?->gstin && substr($customer->gstin, 0, 2) !== $place) {
            throw ValidationException::withMessages(['customer_id' => 'Use the authorized Billing workflow for this customer’s place of supply.']);
        }
        $invoice = $this->invoices->calculate($context, $invoiceData, $supplier);
        $items = $this->items($context, $shift)->whereIn('billing_items.id', array_column($invoice['lines'], 'item_id'))->get()->keyBy('id');
        $limit = (int) $this->settings($context)->cashier_discount_bps;
        $requiresApproval = false;
        foreach ($invoice['lines'] as $index => $line) {
            $item = $items[$line['item_id']];
            if ($checkStock && $item->available_milli !== null && $line['quantity_milli'] > $item->available_milli) {
                throw ValidationException::withMessages(["lines.$index.quantity" => 'Insufficient stock for '.$item->code.
                    '. Available: '.BillingAmounts::format((int) $item->available_milli, 3).'.']);
            }
            $fixedLimit = intdiv($line['gross_minor'], 10000) * $limit + intdiv(($line['gross_minor'] % 10000) * $limit, 10000);
            $requiresApproval = $requiresApproval
                || ($line['discount_type'] === 'percent' && $line['discount_input'] > $limit)
                || ($line['discount_type'] === 'fixed' && $line['discount_minor'] > $fixedLimit);
        }

        $hash = hash_hmac('sha256', json_encode([$shift->id, $shift->warehouse_id, $invoiceData['invoice_date'], $invoice], JSON_THROW_ON_ERROR),
            (string) config('app.key'));
        $approval = DB::table('pos_discount_approvals')->where('shift_id', $shift->id)->where('quote_hash', $hash)
            ->whereNotExists(fn (Builder $rows) => $rows->selectRaw('1')->from('pos_transactions')->whereColumn('approval_id', 'pos_discount_approvals.id'))
            ->first(['id', 'approved_at']);

        return [
            'hash' => $hash, 'requires_approval' => $requiresApproval, 'approval' => $approval, 'invoice_data' => $invoiceData,
            'totals' => Arr::only($invoice, [...BillingAmounts::COMPONENTS, 'rounding_minor']),
            'lines' => array_map(fn ($line) => [
                ...Arr::only($line, ['item_id', 'quantity_milli', 'discount_type', 'discount_input', 'unit_price_minor', 'discount_minor',
                    'total_minor', 'tax_bps']),
                'item' => $items[$line['item_id']],
            ], $invoice['lines']),
            'customer' => $customer?->only(['id', 'name', 'code', 'mobile']), 'place_of_supply' => $place,
        ];
    }

    public function publicQuote(array $quote): array
    {
        return Arr::except($quote, ['invoice_data']);
    }

    public static function pattern(string $search): string
    {
        return '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }
}
