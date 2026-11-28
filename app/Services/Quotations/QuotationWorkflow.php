<?php

namespace App\Services\Quotations;

use App\Models\Billing\BillingProfile;
use App\Models\Billing\SalesInvoice;
use App\Models\Quotations\Quotation;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\BillingNumber;
use App\Services\Billing\BillingProfiles;
use App\Services\Billing\CommercialSnapshot;
use App\Services\Billing\Gst;
use App\Services\Billing\SalesInvoices;
use App\Services\BusinessDataContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Mutations run inside QuotationAccess::write() under the workspace tenant lock. */
class QuotationWorkflow
{
    public const TEXT_LIMITS = ['terms' => 4000, 'payment_terms' => 1000, 'delivery_terms' => 1000, 'customer_notes' => 2000,
        'internal_notes' => 4000, 'signatory' => 120];

    private const TRANSITIONS = [
        'send' => ['sent', ['finalized']],
        'accept' => ['accepted', ['finalized', 'sent']],
        'reject' => ['rejected', ['finalized', 'sent']],
        'cancel' => ['cancelled', ['draft', 'finalized', 'sent', 'accepted']],
        'expire' => ['expired', ['expired']],
    ];

    public function __construct(private readonly SalesInvoices $invoices, private readonly BillingProfiles $profiles,
        private readonly BillingNumber $numbers) {}

    public function settings(BusinessDataContext $context): array
    {
        return [
            'validity_days' => 30, 'series' => '', 'title' => 'Quotation',
            ...array_fill_keys(array_diff(array_keys(self::TEXT_LIMITS), ['internal_notes']), null),
            ...(array) DB::table('quotation_settings')->where('tenant_id', $context->tenant()->id)->first(),
        ];
    }

    public function preview(BusinessDataContext $context, array $data): array
    {
        return $this->calculate($context, $data, $this->profiles->effectiveProfile($context));
    }

    private function calculate(BusinessDataContext $context, array $data, BillingProfile $profile): array
    {
        if ((int) ($data['billing_profile_id'] ?? $profile->id) !== $profile->id) {
            throw ValidationException::withMessages(['billing_profile_id' => 'Use the current billing profile for this branch.']);
        }
        try {
            return $this->invoices->calculate($context, $data, $this->profiles->snapshot($context, $profile));
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages(['customer_id' => 'Select an active customer in this business.']);
        }
    }

    public function save(BusinessDataContext $context, array $data, ?Quotation $quotation = null): Quotation
    {
        if ($quotation) {
            $this->checkDraft($quotation, (int) $data['version']);
        } elseif ($existing = $this->draftByKey($context, $data['draft_key'])) {
            return $existing;
        }
        $profile = $this->profiles->effectiveProfile($context);
        $calculated = $this->calculate($context, $data, $profile);
        $settings = $this->settings($context);
        $lines = $calculated['lines'];
        unset($calculated['lines'], $calculated['balance_minor']);
        $new = $quotation === null;
        $quotation ??= $context->businessRecords(Quotation::class)->make([
            'branch_id' => $context->requireBranch()->id, 'draft_key' => $data['draft_key'], 'created_by' => $context->membership->user_id,
            'status' => 'draft', 'version' => 0, 'series' => $settings['series'] ?: $profile->details['series'],
        ]);
        $text = [];
        foreach (array_keys(self::TEXT_LIMITS) as $field) {
            $fallback = $settings[$field] ?? match ($field) {
                'payment_terms', 'signatory' => $profile->details[$field] ?? null,
                default => null,
            };
            $text[$field] = array_key_exists($field, $data) ? $data[$field] : ($new ? $fallback : $quotation->$field);
        }
        $quotation->fill([
            ...$calculated, ...$text, 'billing_profile_id' => $profile->id, 'version' => $quotation->version + 1,
            'title' => $data['title'] ?? ($quotation->title ?? $settings['title']), 'quotation_date' => $data['quotation_date'],
            'valid_until' => $data['valid_until'], 'delivery_date' => $data['delivery_date'] ?? null, 'subject' => $data['subject'] ?? null,
            'address_overrides' => Arr::only($data, ['recipient_address', 'delivery_address']),
        ])->save();
        $quotation->lines()->delete();
        $quotation->lines()->createMany(array_map(fn (array $line) => [...$line, 'tenant_id' => $quotation->tenant_id], $lines));
        $this->event($context, $quotation, $new ? 'created' : 'edited', $new ? null : 'draft');

        return $quotation;
    }

    public function finalize(BusinessDataContext $context, Quotation $quotation, int $version): void
    {
        if ($quotation->status === 'finalized' && $quotation->version === $version + 1) {
            return;
        }
        $this->checkDraft($quotation, $version);
        if ($quotation->valid_until->toDateString() < today(Gst::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages(['valid_until' => 'Extend the validity date on the draft before finalizing.']);
        }
        $this->validateSnapshot($context, $quotation, 'Billing or catalog details changed. Review and save the draft before finalizing.');
        $number = $this->numbers->nextQuotation($quotation->tenant_id, $quotation->supplier, $quotation->quotation_date->toDateString(), $quotation->series);
        $this->transition($context, $quotation, 'finalize', 'finalized', attributes: $number);
    }

    public function change(BusinessDataContext $context, Quotation $quotation, string $action, array $details): void
    {
        [$next, $eligible] = self::TRANSITIONS[$action];
        if ($quotation->status === $next) {
            return;
        }
        if (! in_array($quotation->effectiveStatus(), $eligible, true)) {
            throw ValidationException::withMessages(['status' => 'This action is unavailable for the current quotation status.']);
        }
        $this->transition($context, $quotation, $action, $next, $details);
    }

    public function copy(BusinessDataContext $context, Quotation $source, string $key, ?string $revisionReason = null): Quotation
    {
        $revising = $revisionReason !== null;
        if ($existing = $this->draftByKey($context, $key)) {
            $event = $revising ? 'revision_created' : 'duplicated';
            abort_unless(DB::table('quotation_events')->where('quotation_id', $existing->id)->where('action', $event)
                ->where('details->source_id', $source->id)->exists(), 409);

            return $existing;
        }
        $withdraw = null;
        if ($revising) {
            if ($source->status === 'converted') {
                $withdraw = $context->branchRecords(SalesInvoice::class)->lockForUpdate()->findOrFail($source->invoice_id);
                if ($withdraw->status !== 'draft' || ($withdraw->quotation_terms['withdrawn'] ?? false)) {
                    throw ValidationException::withMessages(['quotation' => 'An issued invoice must be handled through Billing corrections.']);
                }
            } elseif (! in_array($source->effectiveStatus(), ['finalized', 'sent', 'accepted', 'rejected', 'expired'], true)) {
                throw ValidationException::withMessages(['quotation' => 'Only the latest finalized offer can be revised.']);
            }
        }
        $settings = $this->settings($context);
        $profile = $this->profiles->effectiveProfile($context);
        $today = today(Gst::TIMEZONE);
        $copy = $context->businessRecords(Quotation::class)->make([
            ...$source->only(['branch_id', 'customer_id', 'subject', 'title', 'place_of_supply', 'supplier', 'recipient',
                'address_overrides', 'document_type', ...BillingAmounts::COMPONENTS, 'rounding_minor', ...array_keys(self::TEXT_LIMITS)]),
            'billing_profile_id' => $profile->id, 'draft_key' => $key, 'status' => 'draft', 'created_by' => $context->membership->user_id,
            'version' => 1, 'series' => $settings['series'] ?: $profile->details['series'],
            'quotation_date' => $today->toDateString(), 'valid_until' => $today->copy()->addDays($settings['validity_days'])->toDateString(),
            'delivery_date' => $source->delivery_date?->gte($today) ? $source->delivery_date : null,
            'original_id' => $revising ? ($source->original_id ?? $source->id) : null,
            'previous_id' => $revising ? $source->id : null, 'revision_number' => $revising ? $source->revision_number + 1 : 0,
        ]);
        $copy->save();
        $copy->lines()->createMany($source->lines->map(fn ($line) => Arr::except($line->attributesToArray(), ['id', 'quotation_id']))->all());
        $this->event($context, $copy, $revising ? 'revision_created' : 'duplicated', null, ['source_id' => $source->id, 'reason' => $revisionReason]);
        if ($revising) {
            if ($withdraw) {
                $withdraw->update(['quotation_terms' => [...$withdraw->quotation_terms, 'withdrawn' => true]]);
            }
            if ($source->status !== 'expired' && $source->effectiveStatus() === 'expired') {
                $this->transition($context, $source, 'expire', 'expired');
            }
            $this->transition($context, $source, 'supersede', 'superseded', ['revision_id' => $copy->id, 'reason' => $revisionReason,
                'withdrawn_invoice_id' => $withdraw?->id]);
        }

        return $copy;
    }

    public function convert(BusinessDataContext $context, Quotation $quotation): SalesInvoice
    {
        if ($quotation->status === 'converted' && $quotation->invoice_id) {
            return $context->branchRecords(SalesInvoice::class)->findOrFail($quotation->invoice_id);
        }
        if ($quotation->effectiveStatus() !== 'accepted') {
            throw ValidationException::withMessages(['status' => 'Only an accepted, unexpired quotation can be converted.']);
        }
        $input = $this->validateSnapshot($context, $quotation, 'Current billing or catalog details differ from the accepted offer. Create and accept a new revision.');
        $invoice = $this->invoices->saveDraft($context, [
            ...$input, 'branch_id' => $context->requireBranch()->id, 'draft_key' => (string) Str::uuid(),
            'invoice_date' => today(Gst::TIMEZONE)->toDateString(),
        ]);
        $invoice->update([
            'notes' => $quotation->customer_notes, 'payment_terms' => $quotation->payment_terms,
            'quotation_terms' => [
                'number' => $quotation->number, 'revision' => $quotation->revision_number, 'terms' => $quotation->terms,
                'delivery_terms' => $quotation->delivery_terms, 'delivery_date' => $quotation->delivery_date?->toDateString(),
                'address_overrides' => $quotation->address_overrides,
            ],
        ]);
        $this->transition($context, $quotation, 'convert', 'converted', ['invoice_id' => $invoice->id], ['invoice_id' => $invoice->id]);

        return $invoice;
    }

    private function validateSnapshot(BusinessDataContext $context, Quotation $quotation, string $message): array
    {
        $input = [
            'billing_profile_id' => $quotation->billing_profile_id, 'customer_id' => $quotation->customer_id,
            'place_of_supply' => $quotation->place_of_supply, ...$quotation->address_overrides,
            'rounding' => BillingAmounts::format($quotation->rounding_minor), 'lines' => CommercialSnapshot::lineInputs($quotation->lines),
        ];
        try {
            $calculated = $this->preview($context, $input);
        } catch (ValidationException $error) {
            throw ValidationException::withMessages(['quotation' => $message.' '.$error->validator->errors()->first()]);
        }
        CommercialSnapshot::assertMatches($quotation, $calculated, $message);

        return $input;
    }

    private function draftByKey(BusinessDataContext $context, string $key): ?Quotation
    {
        $existing = $context->businessRecords(Quotation::class)->where('draft_key', $key)->first();
        if ($existing) {
            abort_unless($existing->branch_id === $context->requireBranch()->id && $existing->created_by === $context->membership->user_id, 409);
        }

        return $existing;
    }

    private function checkDraft(Quotation $quotation, int $version): void
    {
        if ($quotation->status !== 'draft' || $quotation->version !== $version) {
            throw ValidationException::withMessages(['quotation' => 'This draft changed or was finalized. Open the latest version before editing or finalizing.']);
        }
    }

    private function transition(BusinessDataContext $context, Quotation $quotation, string $action, string $to,
        array $details = [], array $attributes = []): void
    {
        $from = $quotation->status;
        $quotation->update([...$attributes, 'status' => $to, 'version' => $quotation->version + 1]);
        $this->event($context, $quotation, $action, $from, $details);
    }

    private function event(BusinessDataContext $context, Quotation $quotation, string $action, ?string $from, array $details = []): void
    {
        DB::table('quotation_events')->insert([
            'tenant_id' => $quotation->tenant_id, 'quotation_id' => $quotation->id, 'actor_id' => $context->membership->user_id,
            'action' => $action, 'from_status' => $from, 'to_status' => $quotation->status, 'created_at' => now(),
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
        ]);
    }
}
