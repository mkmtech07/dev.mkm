<?php

namespace App\Services\Crm;

use App\Models\Tenant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SupportSla
{
    public function __construct(private readonly CrmAccess $crm, private readonly SupportTickets $support) {}

    public function dispatch(): int
    {
        $now = now()->toDateTimeString();
        $soon = now()->addHour();
        $candidates = fn () => DB::table('crm_support_tickets')->whereNotIn('status', SupportTickets::FINISHED)
            ->where(fn (Builder $rows) => $rows->where('resolution_due_at', '<=', $soon)
                ->orWhere(fn (Builder $response) => $response->whereNull('first_response_at')->where('response_due_at', '<=', $soon)));
        $tenants = Tenant::query()->active()->whereIn('id', $candidates()->select('tenant_id'))->select('id');
        $count = 0;
        foreach ($tenants->lazyById(100) as $candidate) {
            $count += DB::transaction(function () use ($candidate, $candidates, $now, $soon): int {
                $tenant = Tenant::query()->active()->lockForUpdate()->find($candidate->id);
                $settings = $tenant ? $this->crm->business($tenant->id, 'crm_support_settings')->first() : null;
                if (! $settings?->enabled || ! $this->crm->granted($tenant)) {
                    return 0;
                }

                $count = 0;
                $branches = $tenant->branches()->active()->select('id');
                foreach ($candidates()->where('tenant_id', $tenant->id)->whereIn('branch_id', $branches)->lazyById(100) as $ticket) {
                    $assignee = $this->support->eligible($tenant->id, $ticket->branch_id, $ticket->assigned_user_id);
                    $escalate = $this->support->eligible($tenant->id, $ticket->branch_id, $settings->escalation_user_id);
                    foreach (['response' => $ticket->first_response_at ? null : $ticket->response_due_at, 'resolution' => $ticket->resolution_due_at] as $milestone => $due) {
                        if (! $due || $due > $soon->toDateTimeString()) {
                            continue;
                        }
                        $late = $due < $now;
                        $kind = $late ? 'overdue' : 'upcoming';
                        $threshold = $milestone.'_'.$kind;
                        $recipient = $assignee ?? $escalate;
                        if ($recipient) {
                            $count += $this->support->notify($ticket, $recipient, 'sla_'.$threshold, $due);
                        }
                        if ($late && $escalate && $this->crm->business($tenant->id, 'crm_support_events')->where('ticket_id', $ticket->id)
                            ->where('threshold', $threshold)->doesntExist()) {
                            $this->support->event($ticket, 'sla_escalated', null, ['recipient' => $escalate, 'due_at' => $due], $threshold);
                            if ($escalate !== $recipient) {
                                $count += $this->support->notify($ticket, $escalate, 'sla_'.$threshold, $due);
                            }
                        }
                    }
                }

                return $count;
            }, 3);
        }

        return $count;
    }
}
