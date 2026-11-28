<?php

namespace App\Services\Erp;

use App\Services\BusinessDataContext;
use Illuminate\Support\Facades\DB;

final class EnterpriseSettings
{
    private const DEFAULTS = [
        'dashboard_period' => 'month',
        'budget_warning_percent' => 80,
        'budget_fiscal_month' => 4,
        'procurement_filter' => 'suggested',
        'project_prefix' => 'PRJ',
        'require_finished_tasks' => true,
        'asset_prefix' => 'AST',
        'asset_life_months' => 60,
        'reminders_enabled' => true,
        'reminder_lead_days' => 7,
    ];

    public function __construct(private readonly OperationsAccess $access) {}

    public function get(BusinessDataContext $context): array
    {
        $value = $this->access->business($context, 'erp_settings')->value('preferences');

        return array_replace(self::DEFAULTS, $value ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : []);
    }

    public function update(BusinessDataContext $context, array $settings): void
    {
        abort_unless($this->access->allows($context, 'configure'), 403);
        $values = validator($settings, [
            'dashboard_period' => 'required|in:month,financial_year',
            'budget_warning_percent' => 'required|integer|between:1,100',
            'budget_fiscal_month' => 'required|integer|between:1,12',
            'procurement_filter' => 'required|in:suggested,target,all',
            'project_prefix' => 'required|alpha_num:ascii|max:12',
            'require_finished_tasks' => 'required|boolean',
            'asset_prefix' => 'required|alpha_num:ascii|max:12',
            'asset_life_months' => 'required|integer|between:1,600',
            'reminders_enabled' => 'required|boolean',
            'reminder_lead_days' => 'required|integer|between:0,90',
        ])->validate();

        DB::table('erp_settings')->upsert([
            'tenant_id' => $context->tenant()->id, 'preferences' => json_encode($values, JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ], ['tenant_id'], ['preferences', 'updated_at']);
        $this->access->audit($context, 'settings', $context->tenant()->id, 'updated', $values);
    }

    public function code(BusinessDataContext $context, string $table, string $prefix): string
    {
        $number = (int) $this->access->business($context, $table)->max('id') + 1;
        do {
            $code = strtoupper($prefix).'-'.str_pad((string) $number++, 6, '0', STR_PAD_LEFT);
        } while ($this->access->business($context, $table)->where('code', $code)->exists());

        return $code;
    }
}
