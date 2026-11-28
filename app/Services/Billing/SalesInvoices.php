<?php

namespace App\Services\Billing;

use App\Models\Billing\BillingItem;
use App\Models\Billing\SalesInvoice;
use App\Models\Tenant;
use App\Models\TenantCustomer;
use App\Services\Accounting\OperationalAccounting;
use App\Services\BusinessDataContext;
use App\Services\Inventory\SalesStock;
use Illuminate\Validation\ValidationException;

class SalesInvoices
{
    public function __construct(private readonly BillingProfiles $profiles, private readonly BillingAmounts $amounts,
        private readonly BillingNumber $numbers, private readonly SalesStock $stock, private readonly OperationalAccounting $accounting) {}

    /** Call within BillingAccess::write() with a concrete branch. */
    public function saveDraft(BusinessDataContext $context, array $data, ?SalesInvoice $invoice = null): SalesInvoice
    {
        $branch = $context->requireBranch();
        abort_unless((int) $data['branch_id'] === $branch->id, 403, 'The invoice form belongs to a different branch.');
        if ($invoice && $invoice->status !== 'draft') {
            throw ValidationException::withMessages(['invoice' => 'Issued invoices cannot be edited.']);
        }
        if ($invoice?->quotation_terms) {
            throw ValidationException::withMessages(['invoice' => 'Use the source quotation to revise agreed terms on this invoice draft.']);
        }
        if (! $invoice) {
            $invoices = $context->businessRecords(SalesInvoice::class);
            $existing = (clone $invoices)->where('draft_key', $data['draft_key'])->first();
            if ($existing) {
                abort_unless($existing->branch_id === $branch->id, 404);

                return $existing;
            }
            $invoice = $invoices->make(['draft_key' => $data['draft_key'], 'status' => 'draft', 'branch_id' => $branch->id,
                'created_by' => $context->membership->user_id]);
        }

        $calculated = $this->calculate($context, $data);
        $lines = $calculated['lines'];
        unset($calculated['lines']);
        $invoice->fill([
            ...$calculated, 'invoice_date' => $data['invoice_date'], 'due_date' => $data['due_date'] ?? null,
            'notes' => $data['notes'] ?? $calculated['supplier']['invoice_notes'] ?? null,
            'payment_terms' => $data['payment_terms'] ?? $calculated['supplier']['payment_terms'] ?? null,
        ])->save();
        $invoice->lines()->delete();
        $invoice->lines()->createMany(array_map(fn (array $line) => [...$line, 'tenant_id' => $context->tenant()->id], $lines));

        return $invoice;
    }

    /** Authoritative document preview shared by billing and POS. */
    public function calculate(BusinessDataContext $context, array $data, ?array $supplier = null): array
    {
        return $this->calculateForBusiness($context->tenant(), $data, $supplier ?? $this->profiles->forBranch($context));
    }

    public function calculateForBusiness(Tenant $tenant, array $data, array $supplier): array
    {
        $customer = isset($data['customer_id']) ? TenantCustomer::query()->where('tenant_id', $tenant->id)
            ->where('status', TenantCustomer::ACTIVE)->findOrFail($data['customer_id']) : null;
        $place = $data['place_of_supply'];
        $recipient = $this->recipient($customer, $data, $supplier);
        $lineItems = BillingItem::query()->where('tenant_id', $tenant->id)->where('active', true)
            ->whereIn('id', array_column($data['lines'], 'item_id'))->get()->keyBy('id');
        $lines = [];
        $taxable = false;
        $other = false;
        foreach ($data['lines'] as $index => $input) {
            $item = $lineItems->get($input['item_id']);
            if (! $item) {
                throw ValidationException::withMessages(["lines.$index.item_id" => 'Select an active item from this business.']);
            }
            $line = $this->line($item, $input, $supplier, $place, "lines.$index");
            $taxable = $taxable || $line['tax_class'] === 'taxable';
            $other = $other || $line['tax_class'] !== 'taxable';
            $lines[] = $line;
        }
        if ($taxable && $other) {
            throw ValidationException::withMessages(['lines' => 'Use separate documents for taxable items and nil-rated, exempt or non-GST items.']);
        }
        $totals = $this->amounts->totals($lines, BillingAmounts::input($data['rounding'] ?? '0', 2, 'rounding', 1, true));
        if ($supplier['registered'] && ! $recipient['gstin'] && $totals['total_minor'] >= 5000000
            && (! $recipient['named'] || ! $recipient['address'] || ! $recipient['delivery_address'])) {
            throw ValidationException::withMessages(['recipient_address' => 'Enter the recipient name, billing and delivery addresses for this sale of INR 50,000 or more.']);
        }
        unset($recipient['named']);

        return [
            ...$totals, 'lines' => $lines,
            'supplier' => $supplier, 'recipient' => $recipient, 'customer_id' => $customer?->id,
            'document_type' => $supplier['registered'] ? ($taxable ? 'tax_invoice' : 'bill_of_supply') : 'invoice',
            'place_of_supply' => $place,
            'balance_minor' => $totals['total_minor'],
        ];
    }

    public function issue(BusinessDataContext $context, SalesInvoice $invoice, ?int $warehouseId = null, bool $requireStockPosting = false): SalesInvoice
    {
        if ($invoice->status === 'issued') {
            return $invoice;
        }
        if ($invoice->quotation_terms) {
            $this->validateConvertedDraft($context, $invoice);
        }
        if ($this->profiles->forBranch($context) != $invoice->supplier) {
            throw ValidationException::withMessages(['invoice' => 'The billing profile changed. Review and save this draft before issuing it.']);
        }
        if ($invoice->customer_id) {
            $customer = $context->businessRecords(TenantCustomer::class)->where('status', TenantCustomer::ACTIVE)->find($invoice->customer_id);
            if (! $customer || $invoice->recipient['gstin'] !== $customer->gstin || $invoice->recipient['name'] !== $customer->name
                || $invoice->recipient['company'] !== $customer->company_name) {
                throw ValidationException::withMessages(['invoice' => 'The customer is inactive or their identity changed. Review and save this draft before issuing it.']);
            }
        }
        if (! $invoice->lines()->exists() || $invoice->total_minor <= 0) {
            throw ValidationException::withMessages(['invoice' => 'A positive total and at least one line are required.']);
        }

        $invoice->fill([
            ...$this->numbers->next($context->tenant()->id, $invoice->supplier, $invoice->invoice_date->toDateString(), 'I'),
            'status' => 'issued', 'issued_at' => now(),
        ])->save();

        $this->stock->issue($context, $invoice, $warehouseId, $requireStockPosting);
        $this->accounting->invoice($context, $invoice);

        return $invoice;
    }

    private function validateConvertedDraft(BusinessDataContext $context, SalesInvoice $invoice): void
    {
        if ($invoice->quotation_terms['withdrawn'] ?? false) {
            throw ValidationException::withMessages(['quotation' => 'This draft was withdrawn when its quotation was revised.']);
        }

        $message = 'Current billing or item details differ from the accepted quotation. Review the source quotation and create a new revision before issuing.';
        $invoice->loadMissing('lines');
        try {
            $calculated = $this->calculate($context, [
                'customer_id' => $invoice->customer_id, 'place_of_supply' => $invoice->place_of_supply,
                ...$invoice->quotation_terms['address_overrides'],
                'rounding' => BillingAmounts::format($invoice->rounding_minor),
                'lines' => CommercialSnapshot::lineInputs($invoice->lines),
            ]);
        } catch (ValidationException|\Illuminate\Database\Eloquent\ModelNotFoundException $error) {
            $detail = $error instanceof ValidationException ? ' '.$error->validator->errors()->first() : ' The customer is no longer active.';
            throw ValidationException::withMessages(['quotation' => $message.$detail]);
        }
        CommercialSnapshot::assertMatches($invoice, $calculated, $message);
    }

    private function recipient(?TenantCustomer $customer, array $data, array $supplier): array
    {
        $name = $customer?->name ?? ($data['recipient_name'] ?? null);
        $gstin = $customer?->gstin;
        $place = $data['place_of_supply'];
        $address = $data['recipient_address'] ?? $customer?->billing_address;
        $delivery = $data['delivery_address'] ?? $customer?->shipping_address ?? $address;
        if ($customer?->country && ! in_array(strtolower($customer->country), ['india', 'in'], true)) {
            throw ValidationException::withMessages(['customer_id' => 'This workflow only supports domestic recipients.']);
        }
        if ($gstin && (! Gst::validRegistration($gstin, $place) || ! $address)) {
            throw ValidationException::withMessages(['place_of_supply' => 'For a registered recipient, enter a billing address and use the state on their regular GSTIN. Special place-of-supply cases are unsupported.']);
        }
        if ($place !== $supplier['state_code'] && (! $name || ! $delivery)) {
            throw ValidationException::withMessages(['recipient_address' => 'Enter the recipient name and delivery or service address for an inter-state sale.']);
        }

        return [
            'name' => $name ?: 'Walk-in customer', 'company' => $customer?->company_name, 'gstin' => $gstin,
            'address' => $address, 'delivery_address' => $delivery, 'state_code' => $place,
            'phone' => $customer?->mobile, 'email' => $customer?->email, 'named' => $name !== null,
        ];
    }

    private function line(BillingItem $item, array $input, array $supplier, string $place, string $field): array
    {
        if (($item->tax_class === 'taxable') !== ($item->tax_bps > 0)) {
            throw ValidationException::withMessages([$field.'.item_id' => 'Review this item’s GST classification and rate in the catalog.']);
        }
        if (! $supplier['registered'] && $item->tax_bps > 0) {
            throw ValidationException::withMessages([$field.'.item_id' => 'An unregistered supplier cannot charge GST. Select a non-taxable item.']);
        }
        if ($supplier['registered'] && ! Gst::validItemCode($item->hsn_sac, $item->type, $supplier['hsn_digits'])) {
            throw ValidationException::withMessages([$field.'.item_id' => 'The item needs an HSN or SAC that meets the supplier’s configured minimum.']);
        }
        $quantity = BillingAmounts::input($input['quantity'], 3, $field.'.quantity', 5);
        if ($quantity <= 0) {
            throw ValidationException::withMessages([$field.'.quantity' => 'Quantity must be positive.']);
        }
        $price = isset($input['unit_price']) ? BillingAmounts::input($input['unit_price'], 2, $field.'.unit_price') : (int) $item->selling_minor;
        $kind = $input['discount_type'];
        $discount = BillingAmounts::input($input['discount'] ?? '0', 2, $field.'.discount');
        $amounts = $this->amounts->line($quantity, $price, $kind, $discount, (int) $item->tax_bps, $item->tax_inclusive,
            Gst::component($supplier['state_code'], $place), $field.'.discount');

        return [
            ...$amounts, 'item_id' => $item->id,
            'item_snapshot' => $item->only(['name', 'code', 'description', 'type', 'unit', 'hsn_sac']),
            'quantity_milli' => $quantity, 'unit_price_minor' => $price, 'discount_type' => $kind, 'discount_input' => $kind === 'none' ? 0 : $discount,
            'tax_class' => $item->tax_class, 'tax_bps' => $item->tax_bps, 'tax_inclusive' => $item->tax_inclusive,
        ];
    }
}
