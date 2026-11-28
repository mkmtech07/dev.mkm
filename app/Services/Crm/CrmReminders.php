<?php

namespace App\Services\Crm;

use App\Models\Tenant;
use App\Services\Billing\Gst;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Tenant-scoped CRM inbox; the scheduler uses the existing Artisan scheduler and tenant lock. */
class CrmReminders
{
    public function __construct(private readonly CrmAccess $access) {}

    public function add(stdClass $record, string $subject, string $kind, string $occurrence, ?int $actor = null): int
    {
        return DB::table('crm_reminders')->insertOrIgnore([
            'tenant_id' => $record->tenant_id, 'branch_id' => $record->branch_id, 'assigned_user_id' => $record->assigned_user_id,
            'kind' => $kind, $subject.'_id' => $record->id, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now(),
            'dedup_key' => hash('sha256', implode(':', [$subject, $record->id, $record->assigned_user_id, $kind, $occurrence])),
        ]);
    }

    public function dispatchDue(): int
    {
        $now = now();
        $until = $now->copy()->addHours(24);
        $day = today(Gst::TIMEZONE)->toDateString();
        $closing = today(Gst::TIMEZONE)->addDays(3)->toDateString();
        $candidate = fn (string $table) => DB::table($table)->select('tenant_id')->distinct();
        $tenants = Tenant::query()->active()->where(fn ($rows) => $rows->whereIn('id', $candidate('crm_activities')->where('status', 'open')->where('scheduled_at', '<=', $until))
            ->orWhereIn('id', $candidate('crm_leads')->whereIn('status', ['new', 'contacted', 'qualified'])->whereBetween('follow_up_at', [$now, $until]))
            ->orWhereIn('id', $candidate('crm_opportunities')->whereNull('closed_at')->whereBetween('expected_on', [$day, $closing])));
        $count = 0;
        foreach ($tenants->select('id')->lazyById(100) as $candidate) {
            $count += DB::transaction(function () use ($candidate, $now, $until, $day, $closing): int {
                $tenant = Tenant::query()->active()->lockForUpdate()->find($candidate->id);
                if (! $tenant || ! $this->access->granted($tenant)) {
                    return 0;
                }
                $count = 0;
                $activities = $this->activeAssigned($tenant->id, 'crm_activities')->where('status', 'open')->where('scheduled_at', '<=', $until);
                foreach ($activities->lazyById(100) as $record) {
                    if ($record->due_at < $now->toDateTimeString()) {
                        $count += $this->add($record, 'activity', 'task_overdue', $record->due_at);
                    } elseif ($record->kind === 'follow_up') {
                        $count += $this->add($record, 'activity', 'follow_up_due', $record->scheduled_at);
                    }
                }
                $leads = $this->activeAssigned($tenant->id, 'crm_leads')->whereIn('status', ['new', 'contacted', 'qualified'])
                    ->whereBetween('follow_up_at', [$now, $until]);
                foreach ($leads->lazyById(100) as $record) {
                    $count += $this->add($record, 'lead', 'follow_up_due', $record->follow_up_at);
                }
                $opportunities = $this->activeAssigned($tenant->id, 'crm_opportunities')->whereNull('closed_at')->whereBetween('expected_on', [$day, $closing]);
                foreach ($opportunities->lazyById(100) as $record) {
                    $count += $this->add($record, 'opportunity', 'closing_due', $record->expected_on);
                }

                return $count;
            }, 3);
        }

        return $count;
    }

    private function activeAssigned(int $tenant, string $table): \Illuminate\Database\Query\Builder
    {
        $eligible = DB::table('tenant_memberships as member')->selectRaw('1')->where('member.tenant_id', $tenant)
            ->where('member.status', 'active')->whereColumn('member.user_id', $table.'.assigned_user_id')
            ->where(fn ($members) => $members->whereIn('member.role', ['owner', 'business_admin'])
                ->orWhere(fn ($managers) => $managers->where('member.role', 'manager')->whereExists(
                    fn ($branch) => $branch->selectRaw('1')->from('tenant_branch_memberships')->whereColumn('tenant_membership_id', 'member.id')
                        ->whereColumn('tenant_branch_id', $table.'.branch_id')
                )));

        return $this->access->business($tenant, $table)->whereExists($eligible)
            ->whereIn('branch_id', DB::table('tenant_branches')->where('tenant_id', $tenant)->where('status', 'active')->select('id'));
    }
}
