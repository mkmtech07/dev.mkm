<?php

namespace App\Services\Crm;

use App\Models\Billing\SalesInvoice;
use App\Models\TenantCustomer;
use App\Services\Billing\BillingAccess;
use App\Services\BusinessDataContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

class CrmCustomers
{
    public const RULES = ['new' => 'New in the last 30 days', 'existing' => 'Established customer', 'inactive' => 'Inactive customer',
        'repeat' => 'Repeat buyer', 'high_value' => 'High-value buyer', 'tag' => 'Assigned tag', 'open_opportunity' => 'Open opportunity',
        'follow_up' => 'Open follow-up', 'location' => 'Customer state', 'type' => 'Customer type', 'source' => 'Converted lead source'];

    public const CHANNELS = ['email' => 'Email', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'];

    public function __construct(private readonly CrmAccess $access, private readonly BillingAccess $billing) {}

    public function finance(BusinessDataContext $context): bool
    {
        return $this->billing->allows($context, 'history') && $this->billing->entitled($context);
    }

    public function segment(BusinessDataContext $context, stdClass $segment): Builder
    {
        $rows = $context->businessRecords(TenantCustomer::class)->getQuery();
        $tenant = $context->tenant()->id;

        return match ($segment->rule) {
            'new' => $rows->where('tenant_customers.created_at', '>=', now()->subDays(30)),
            'existing' => $rows->where('tenant_customers.created_at', '<', now()->subDays(30)),
            'inactive' => $rows->where('tenant_customers.status', TenantCustomer::INACTIVE),
            'tag' => $rows->whereIn('tenant_customers.id', $this->access->business($tenant, 'crm_tag_assignments')
                ->join('crm_customer_tags as tag', 'tag.id', '=', 'crm_tag_assignments.tag_id')
                ->where('tag_id', $segment->tag_id)->where('crm_tag_assignments.active', true)->where('tag.active', true)->select('customer_id')),
            'open_opportunity' => $rows->whereIn('tenant_customers.id', $this->access->records($context, 'crm_opportunities')
                ->whereNull('closed_at')->select('customer_id')),
            'follow_up' => $rows->whereIn('tenant_customers.id', $this->followUps($context)),
            'location' => $rows->where('state', $segment->match_text),
            'type' => $rows->where('type', $segment->match_text),
            'source' => $rows->whereIn('tenant_customers.id', $this->access->records($context, 'crm_leads')
                ->where('source_id', $segment->source_id)->where('status', 'converted')->select('customer_id')),
            'repeat', 'high_value' => $rows->whereIn('tenant_customers.id', $this->invoiceCustomers($context, $segment)),
        };
    }

    private function followUps(BusinessDataContext $context): \Illuminate\Database\Query\Builder
    {
        $activity = $this->access->records($context, 'crm_activities')->where('kind', 'follow_up')->where('status', 'open');
        $leads = $this->access->records($context, 'crm_leads')->where(fn ($rows) => $rows
            ->whereIn('id', (clone $activity)->select('lead_id'))
            ->orWhere(fn ($lead) => $lead->whereNotNull('follow_up_at')->whereIn('status', ['new', 'contacted', 'qualified'])));
        $opportunities = $this->access->records($context, 'crm_opportunities')->whereIn('id', (clone $activity)->select('opportunity_id'));

        return $activity->select('customer_id')->union($leads->select('customer_id'))->union($opportunities->select('customer_id'));
    }

    private function invoiceCustomers(BusinessDataContext $context, stdClass $segment): Builder
    {
        abort_unless($this->finance($context), 403, 'This segment requires authorized Billing history.');
        $invoices = $context->branchRecords(SalesInvoice::class, includeInactiveForBusinessWide: true)
            ->where('sales_invoices.status', 'issued')->whereNotNull('sales_invoices.customer_id')
            ->groupBy('sales_invoices.customer_id')->select('sales_invoices.customer_id');
        if ($segment->rule === 'repeat') {
            return $invoices->havingRaw('COUNT(*) >= 2');
        }
        $credits = $this->access->business($context->tenant()->id, 'sales_credit_notes')->groupBy('invoice_id')
            ->selectRaw('invoice_id, SUM(taxable_minor) AS credited_minor');

        return $invoices->leftJoinSub($credits, 'credits', 'credits.invoice_id', '=', 'sales_invoices.id')
            ->havingRaw('SUM(sales_invoices.taxable_minor - COALESCE(credits.credited_minor, 0)) >= ?', [$segment->threshold_minor]);
    }

    public function consent(BusinessDataContext $context, int $customer, array $data): void
    {
        $tenant = $context->tenant()->id;
        $scope = ['tenant_id' => $tenant, 'customer_id' => $customer];
        $rows = DB::table('crm_communication_preferences')->where($scope);
        $state = [];
        foreach (array_keys(self::CHANNELS) as $channel) {
            $state[$channel] = ! $data['do_not_contact'] && (bool) $data[$channel];
        }
        $state['do_not_contact'] = (bool) $data['do_not_contact'];
        $fields = [...$state, 'source' => $data['source'], 'updated_by' => $context->membership->user_id, 'updated_at' => now()];
        if ($rows->exists()) {
            $rows->update($fields);
        } else {
            $rows->insert([...$scope, ...$fields, 'created_at' => now()]);
        }
        DB::table('crm_consent_events')->insert([...$scope, 'actor_id' => $context->membership->user_id, 'source' => $data['source'],
            'preferences' => json_encode($state, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function profile(BusinessDataContext $context, int $customer): array
    {
        $tenant = $context->tenant()->id;
        $tagIds = $this->access->business($tenant, 'crm_tag_assignments')->where('customer_id', $customer)->where('active', true)->select('tag_id');
        $manage = $this->access->allows($context, 'configure') && $this->access->enabled($context);
        $tags = $this->access->business($tenant, 'crm_customer_tags')->where('active', true)->orderBy('name');

        return [
            'preferences' => $this->access->business($tenant, 'crm_communication_preferences')->where('customer_id', $customer)->first(),
            'tags' => (clone $tags)->whereIn('id', $tagIds)->pluck('name', 'id'),
            'availableTags' => $manage ? $tags->pluck('name', 'id') : collect(),
            'manage' => $manage,
        ];
    }
}
