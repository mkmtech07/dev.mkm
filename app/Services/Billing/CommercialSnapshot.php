<?php

namespace App\Services\Billing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Recheck an agreed document using its own prices and discount inputs. */
class CommercialSnapshot
{
    public static function lineInputs(Collection $lines): array
    {
        return $lines->map(fn (Model $line) => [
            'item_id' => $line->item_id, 'quantity' => BillingAmounts::format($line->quantity_milli, 3),
            'unit_price' => BillingAmounts::format($line->unit_price_minor), 'discount_type' => $line->discount_type,
            'discount' => BillingAmounts::format($line->discount_input),
        ])->all();
    }

    public static function assertMatches(Model $document, array $calculated, string $message): void
    {
        $fail = fn (string $detail) => throw ValidationException::withMessages(['quotation' => $message.' '.$detail]);
        foreach (['supplier' => 'The billing profile changed.', 'recipient' => 'The customer billing or shipping details changed.',
            'place_of_supply' => 'The place of supply changed.'] as $field => $detail) {
            if ($document->getAttribute($field) != $calculated[$field]) {
                $fail($detail);
            }
        }
        $stored = $document->lines;
        if ($stored->count() !== count($calculated['lines'])) {
            $fail('The number of lines changed.');
        }
        foreach ($calculated['lines'] as $position => $line) {
            $original = $stored[$position];
            $label = 'Line '.($position + 1).' ('.$original->item_snapshot['code'].')';
            if ($original->tax_class !== $line['tax_class'] || $original->tax_bps != $line['tax_bps'] || $original->tax_inclusive !== $line['tax_inclusive']) {
                $fail($label.' has different tax treatment.');
            }
            if ($original->item_snapshot != $line['item_snapshot']) {
                $fail($label.' has different catalog details.');
            }
            if ($original->only(array_keys($line)) != $line) {
                $fail($label.' has different calculated amounts.');
            }
        }
        foreach ([...BillingAmounts::COMPONENTS, 'document_type', 'rounding_minor'] as $key) {
            if ($document->getAttribute($key) != $calculated[$key]) {
                $fail('The document type or totals changed.');
            }
        }
    }
}
