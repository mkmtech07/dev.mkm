<?php

namespace App\Services\Crm;

use App\Models\TenantCustomer;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class CrmCampaigns
{
    public const TRANSITIONS = ['draft' => ['scheduled', 'active', 'cancelled'], 'scheduled' => ['active', 'cancelled'],
        'active' => ['completed', 'cancelled'], 'completed' => [], 'cancelled' => []];

    public function __construct(private readonly CrmAccess $access, private readonly CrmCustomers $customers, private readonly CrmSales $sales) {}

    public function create(BusinessDataContext $context, array $data): int
    {
        $tenant = $context->tenant()->id;
        $segment = $this->access->business($tenant, 'crm_customer_segments')->find($data['segment_id']) ?? abort(404);
        abort_if(in_array($segment->rule, ['repeat', 'high_value'], true) && ! $this->customers->finance($context), 403);
        if (! $context->tenant()->memberships()->active()->whereIn('role', ['owner', 'business_admin', 'manager'])->where('user_id', $data['assigned_user_id'])->exists()) {
            throw ValidationException::withMessages(['assigned_user_id' => 'Choose an active CRM team member.']);
        }
        $id = $this->access->business($tenant, 'crm_campaigns')->insertGetId([
            ...Arr::except($data, ['budget']), 'tenant_id' => $tenant, 'budget_minor' => BillingAmounts::input($data['budget'], 2, 'budget'),
            'status' => 'draft', 'created_by' => $context->membership->user_id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->event($context, $id, 'created');

        return $id;
    }

    public function change(BusinessDataContext $context, stdClass $campaign, string $next): void
    {
        $day = today(Gst::TIMEZONE)->toDateString();
        if (! in_array($next, self::TRANSITIONS[$campaign->status], true)
            || ($next === 'scheduled' && $day > $campaign->starts_on)
            || ($next === 'active' && ($day < $campaign->starts_on || $day > $campaign->ends_on))) {
            throw ValidationException::withMessages(['status' => 'Choose a valid campaign transition within its scheduled dates.']);
        }
        $this->access->business($campaign->tenant_id, 'crm_campaigns')->where('id', $campaign->id)->update(['status' => $next, 'updated_at' => now()]);
        $this->event($context, $campaign->id, 'state_changed', ['from' => $campaign->status, 'to' => $next]);
    }

    public function link(BusinessDataContext $context, stdClass $campaign, string $kind, int $id): void
    {
        if (! in_array($campaign->status, ['draft', 'scheduled', 'active'], true)) {
            throw ValidationException::withMessages(['related' => 'Choose an open campaign for attribution.']);
        }
        $record = $this->sales->record($context, $kind === 'lead' ? 'crm_leads' : 'crm_opportunities', $id);
        $scope = ['tenant_id' => $campaign->tenant_id, 'campaign_id' => $campaign->id, $kind.'_id' => $id];
        if (DB::table('crm_campaign_links')->where($scope)->doesntExist()) {
            DB::table('crm_campaign_links')->insert([...$scope, 'branch_id' => $record->branch_id, 'created_by' => $context->membership->user_id,
                'created_at' => now(), 'updated_at' => now()]);
            $this->event($context, $campaign->id, 'record_linked', ['kind' => $kind, 'id' => $id, 'branch_id' => $record->branch_id]);
        }
    }

    public function recipients(BusinessDataContext $context, stdClass $campaign): Builder
    {
        $segment = $this->access->business($campaign->tenant_id, 'crm_customer_segments')->find($campaign->segment_id) ?? abort(404);
        $contact = $campaign->channel === 'email' ? 'email' : 'mobile';

        return $this->customers->segment($context, $segment)
            ->join('crm_communication_preferences as consent', fn ($join) => $join->on('consent.customer_id', '=', 'tenant_customers.id')
                ->on('consent.tenant_id', '=', 'tenant_customers.tenant_id'))
            ->where('tenant_customers.status', TenantCustomer::ACTIVE)->where('consent.do_not_contact', false)->where('consent.'.$campaign->channel, true)
            ->whereNotNull('tenant_customers.'.$contact)->where('tenant_customers.'.$contact, '!=', '')
            ->select('tenant_customers.id', 'tenant_customers.code', 'tenant_customers.name', 'tenant_customers.'.$contact.' as contact');
    }

    private function event(BusinessDataContext $context, int $id, string $action, array $details = []): void
    {
        DB::table('crm_campaign_events')->insert(['tenant_id' => $context->tenant()->id, 'campaign_id' => $id, 'actor_id' => $context->membership->user_id,
            'action' => $action, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
    }
}
