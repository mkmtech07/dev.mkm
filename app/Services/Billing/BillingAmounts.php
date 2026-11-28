<?php

namespace App\Services\Billing;

use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

class BillingAmounts
{
    public const TAX_CLASSES = ['taxable' => 'Taxable', 'nil_rated' => 'Nil-rated', 'exempt' => 'Exempt', 'non_gst' => 'Non-GST'];

    public const COMPONENTS = ['gross_minor', 'discount_minor', 'taxable_minor', 'cgst_minor', 'sgst_minor', 'utgst_minor', 'igst_minor', 'total_minor'];

    public static function input(mixed $raw, int $places, string $field, int $wholeDigits = 8, bool $signed = false): int
    {
        $sign = $signed ? '-?' : '';
        if ((! is_string($raw) && ! is_int($raw)) || ! preg_match('/\A('.$sign.')(\d{1,'.$wholeDigits.'})(?:\.(\d{1,'.$places.'}))?\z/', (string) $raw, $parts)) {
            throw ValidationException::withMessages([$field => 'Enter a valid decimal with at most '.$places.' decimal places.']);
        }

        $amount = (int) ($parts[2].str_pad($parts[3] ?? '', $places, '0'));

        return $parts[1] === '-' ? -$amount : $amount;
    }

    public static function format(?int $minor, int $places = 2): string
    {
        $value = str_pad((string) abs($minor ?? 0), $places + 1, '0', STR_PAD_LEFT);

        return ($minor < 0 ? '-' : '').substr($value, 0, -$places).'.'.substr($value, -$places);
    }

    public static function ratio(int $value, int $numerator, int $denominator): int
    {
        return BigInteger::of($value)->multipliedBy($numerator)->dividedBy($denominator, RoundingMode::HalfUp)->toInt();
    }

    public function line(int $quantity, int $price, string $discountType, int $discountInput, int $rate, bool $inclusive, string $tax, string $field): array
    {
        $gross = self::ratio($quantity, $price, 1000);
        if ($quantity <= 0 || $price < 0 || $discountInput < 0 || $rate < 0 || $rate > 10000
            || ($rate > 0 && ! in_array($tax, ['sgst', 'utgst', 'igst'], true))) {
            throw ValidationException::withMessages([$field => 'Invalid quantity, price or GST treatment.']);
        }
        $discount = match ($discountType) {
            'none' => 0,
            'fixed' => $discountInput,
            'percent' => self::ratio($gross, $discountInput, 10000),
        };
        if ($discount > $gross || ($discountType === 'percent' && $discountInput > 10000)) {
            throw ValidationException::withMessages([$field => 'The discount cannot exceed the line value or 100%.']);
        }

        $net = $gross - $discount;
        $taxable = $inclusive ? self::ratio($net, 10000, 10000 + $rate) : $net;
        $taxMinor = $inclusive ? $net - $taxable : self::ratio($taxable, $rate, 10000);
        $central = $tax === 'igst' ? 0 : intdiv($taxMinor + 1, 2);

        return [
            'gross_minor' => $gross, 'discount_minor' => $discount, 'taxable_minor' => $taxable,
            'cgst_minor' => $central, 'sgst_minor' => $tax === 'sgst' ? $taxMinor - $central : 0,
            'utgst_minor' => $tax === 'utgst' ? $taxMinor - $central : 0, 'igst_minor' => $tax === 'igst' ? $taxMinor : 0,
            'total_minor' => $taxable + $taxMinor,
        ];
    }

    public function totals(array $lines, int $rounding): array
    {
        $totals = array_fill_keys(self::COMPONENTS, 0);
        foreach ($lines as $line) {
            foreach (self::COMPONENTS as $field) {
                $totals[$field] += $line[$field];
            }
        }
        $totals['total_minor'] += $rounding;
        if (abs($rounding) > 99 || $totals['total_minor'] <= 0) {
            throw ValidationException::withMessages(['rounding' => 'Use a rounding adjustment between -0.99 and 0.99 and a positive total.']);
        }

        return [...$totals, 'rounding_minor' => $rounding];
    }
}
