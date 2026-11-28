<?php

namespace App\Services\Crm;

use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CrmTargetReports
{
    public function __construct(private readonly CrmAccess $crm) {}

    public function scope(BusinessDataContext $context, array $filters): Builder
    {
        return $this->crm->records($context, 'crm_sales_targets')
            ->when($filters['period'] ?? null, fn ($query, $period) => $query->where('crm_sales_targets.period', $period))
            ->when($filters['assigned_user_id'] ?? null, fn ($query, $id) => $query->where('crm_sales_targets.assigned_user_id', $id))
            ->when($filters['branch_id'] ?? null, fn ($query, $id) => $query->where('crm_sales_targets.branch_id', $id));
    }

    public function achievement(string $table, string $date): Builder
    {
        return DB::table($table.' as sale')->whereColumn('sale.tenant_id', 'crm_sales_targets.tenant_id')
            ->whereColumn('sale.branch_id', 'crm_sales_targets.branch_id')->whereColumn('sale.assigned_user_id', 'crm_sales_targets.assigned_user_id')
            ->whereColumn('sale.'.$date, '>=', 'crm_sales_targets.starts_at')->whereColumn('sale.'.$date, '<', 'crm_sales_targets.ends_before');
    }

    public function won(): Builder
    {
        return $this->achievement('crm_opportunities', 'closed_at')
            ->join('crm_stages as stage', 'stage.id', '=', 'sale.stage_id')->where('stage.kind', 'won')
            ->selectRaw('COALESCE(SUM(sale.value_minor), 0)');
    }

    public function dashboard(BusinessDataContext $context, array $filters): Collection
    {
        $day = isset($filters['to']) ? Carbon::parse($filters['to'], Gst::TIMEZONE)->startOfDay() : today(Gst::TIMEZONE);
        $cutoff = $day->copy()->addDay()->utc();
        $data = $this->scope($context, $filters)->where('starts_at', '<=', $day->utc())->where('ends_before', '>', $day)
            ->select('period', 'target_minor', 'ends_before')->selectSub($this->won()->where('sale.closed_at', '<', $cutoff)
                ->when($filters['pipeline_id'] ?? null, fn ($query, $pipeline) => $query->where('sale.pipeline_id', $pipeline)), 'won_minor');

        return DB::query()->fromSub($data, 'target_achievement')->groupBy('period')->orderBy('period')
            ->selectRaw('period, SUM(target_minor) as target_minor, SUM(won_minor) as won_minor, MIN(ends_before) as ends_before')->get();
    }
}
