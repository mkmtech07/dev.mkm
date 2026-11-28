<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillingNumber
{
    /** Call inside the tenant-locked write transaction. */
    public function next(int $tenantId, array $supplier, string $date, string $kind): array
    {
        return $this->allocate('billing_sequences', [...$this->scope($tenantId, $supplier, $date, $supplier['series']), 'kind' => $kind], $kind);
    }

    public function nextQuotation(int $tenantId, array $supplier, string $date, string $series): array
    {
        return $this->allocate('quotation_sequences', $this->scope($tenantId, $supplier, $date, $series), 'Q');
    }

    private function scope(int $tenantId, array $supplier, string $date, string $series): array
    {
        return ['tenant_id' => $tenantId, 'registration' => $supplier['gstin'] ?: 'UNREGISTERED',
            'financial_year' => $this->financialYear($date, $supplier['fy_start_month']), 'series' => $series];
    }

    private function allocate(string $table, array $sequence, string $kind): array
    {
        DB::table($table)->insertOrIgnore($sequence);
        $query = DB::table($table)->where($sequence);
        $next = (int) $query->lockForUpdate()->value('last_number') + 1;
        if ($next > 99999) {
            throw ValidationException::withMessages(['series' => 'This series has reached its limit. Configure a new series.']);
        }
        $query->update(['last_number' => $next]);
        $year = $sequence['financial_year'];

        return [
            'registration' => $sequence['registration'], 'financial_year' => $year,
            'number' => sprintf('%s%s/%02d%02d/%05d', $kind, $sequence['series'], $year % 100, ($year + 1) % 100, $next),
        ];
    }

    public function financialYear(string $date, int $startMonth): int
    {
        return (int) substr($date, 0, 4) - ((int) substr($date, 5, 2) < $startMonth ? 1 : 0);
    }
}
