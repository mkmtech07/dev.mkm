<?php

namespace App\Services\Quotations;

use App\Models\Quotations\Quotation;
use App\Models\TenantCustomer;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class QuotationReports
{
    private const EFFECTIVE_STATUS = "CASE WHEN quotations.status IN ('finalized', 'sent', 'accepted') AND quotations.valid_until < ? THEN 'expired' ELSE quotations.status END";

    public function records(BusinessDataContext $context, array $filters): Builder
    {
        $query = $context->branchRecords(Quotation::class, includeInactiveForBusinessWide: true);
        if (isset($filters['search'])) {
            $pattern = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $name = $query->getQuery()->getGrammar()->wrap('quotations.recipient->name');
            $query->where(fn (Builder $rows) => $rows->whereRaw("quotations.number like ? escape '!'", [$pattern])
                ->orWhereRaw("quotations.subject like ? escape '!'", [$pattern])->orWhereRaw("$name like ? escape '!'", [$pattern]));
        }

        $expression = self::EFFECTIVE_STATUS;

        return $query->when(isset($filters['branch']), fn (Builder $rows) => $rows->where('quotations.branch_id', $filters['branch']))
            ->when(isset($filters['customer_id']), fn (Builder $rows) => $rows->where('quotations.customer_id', $filters['customer_id']))
            ->when(isset($filters['customer_code']), fn (Builder $rows) => $rows->whereIn('quotations.customer_id',
                $context->businessRecords(TenantCustomer::class)->where('code', strtoupper($filters['customer_code']))->select('tenant_customers.id')))
            ->when(isset($filters['from']), fn (Builder $rows) => $rows->where('quotations.quotation_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $rows) => $rows->where('quotations.quotation_date', '<', Carbon::parse($filters['to'])->addDay()->toDateString()))
            ->when(isset($filters['status']), fn (Builder $rows) => $rows->whereRaw("($expression) = ?", [today(Gst::TIMEZONE)->toDateString(), $filters['status']]));
    }

    public function opportunities(Builder $query): Builder
    {
        return (clone $query)->where('quotations.status', '!=', 'superseded');
    }

    public function totals(Builder $query): array
    {
        $today = today(Gst::TIMEZONE);
        $buckets = (clone $query)->toBase()->selectRaw(self::EFFECTIVE_STATUS.' as effective_status, count(*) as quantity, sum(quotations.total_minor) as amount',
            [$today->toDateString()])->groupBy('effective_status')->get()->keyBy('effective_status');
        $counts = collect(Quotation::STATUSES)->mapWithKeys(fn (string $status) => [$status => (int) ($buckets->get($status)?->quantity ?? 0)]);
        $sum = fn (string $status) => (int) ($buckets->get($status)?->amount ?? 0);
        $decided = $counts['accepted'] + $counts['converted'] + $counts['rejected'] + $counts['expired'];
        $upcoming = (clone $query)->whereIn('quotations.status', Quotation::EXPIRABLE)
            ->where('quotations.valid_until', '>=', $today->toDateString())
            ->where('quotations.valid_until', '<', $today->copy()->addDays(8)->toDateString());

        return [
            'counts' => $counts, 'total' => $counts->sum(),
            'open' => $counts['draft'] + $counts['finalized'] + $counts['sent'] + $counts['accepted'],
            'pending_value' => $sum('finalized') + $sum('sent'), 'accepted_value' => $sum('accepted'), 'converted_value' => $sum('converted'),
            'conversion_bps' => $decided ? BillingAmounts::ratio($counts['converted'], 10000, $decided) : 0,
            'upcoming_count' => (clone $upcoming)->count(), 'upcoming' => $upcoming->oldest('valid_until')->oldest('id')->limit(10)->get(),
        ];
    }

    public function breakdown(Builder $scope, string $group): \Illuminate\Support\Collection
    {
        [$table, $column] = match ($group) {
            'Customer' => ['tenant_customers', 'customer_id'],
            'Branch' => ['tenant_branches', 'branch_id'],
            'Salesperson' => ['users', 'created_by'],
        };

        return (clone $scope)->toBase()->join($table, $table.'.id', '=', 'quotations.'.$column)
            ->select($table.'.name')->selectRaw('count(*) as quantity, sum(quotations.total_minor) as amount')
            ->groupBy($table.'.id', $table.'.name')->orderByDesc('amount')->orderBy($table.'.name')->limit(25)->get();
    }
}
