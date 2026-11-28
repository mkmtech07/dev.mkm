<?php

namespace App\Services\Crm;

use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

class CrmHistory
{
    public function add(BusinessDataContext $context, string $kind, stdClass $record, string $action, array $details = []): int
    {
        return DB::table('crm_'.$kind.'_events')->insertGetId([
            'tenant_id' => $context->tenant()->id, 'branch_id' => $record->branch_id, 'record_id' => $record->id,
            'actor_id' => $context->membership->user_id, 'action' => $action,
            'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    public function rows(string $kind, stdClass $record): Builder
    {
        return DB::table('crm_'.$kind.'_events as event')->join('users as actor', 'actor.id', '=', 'event.actor_id')
            ->where('event.tenant_id', $record->tenant_id)->where('event.branch_id', $record->branch_id)->where('event.record_id', $record->id)
            ->select('event.action', 'event.details', 'event.created_at', 'actor.name as actor')->orderByDesc('event.id');
    }
}
