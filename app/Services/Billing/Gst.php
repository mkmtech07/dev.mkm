<?php

namespace App\Services\Billing;

class Gst
{
    public const STATES = [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh',
        '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh',
        '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur',
        '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal',
        '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat',
        '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka',
        '30' => 'Goa', '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh',
    ];

    public const TIMEZONE = 'Asia/Kolkata';

    public static function validRegistration(string $gstin, string $state): bool
    {
        return isset(self::STATES[$state]) && str_starts_with($gstin, $state)
            && preg_match('/\A[0-9]{2}[A-Z]{3}[ABCFGHLJPT][A-Z][0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]\z/', $gstin) === 1;
    }

    public static function component(string $supplier, string $placeOfSupply): string
    {
        if ($supplier !== $placeOfSupply) {
            return 'igst';
        }

        return in_array($supplier, ['04', '26', '31', '35', '38'], true) ? 'utgst' : 'sgst';
    }

    public static function matchesBranchState(?string $state, string $code): bool
    {
        return ! $state || ! in_array(strtolower($state), array_map('strtolower', self::STATES), true)
            || strcasecmp($state, self::STATES[$code]) === 0;
    }

    public static function validItemCode(?string $code, string $itemType, int $minimum = 4): bool
    {
        return is_string($code) && strlen($code) >= $minimum
            && preg_match($itemType === 'service' ? '/\A99[0-9]{4}\z/' : '/\A(?:[0-9]{4}|[0-9]{6}|[0-9]{8})\z/', $code) === 1;
    }
}
