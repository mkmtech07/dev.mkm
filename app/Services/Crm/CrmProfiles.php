<?php

namespace App\Services\Crm;

use App\Models\Billing\SalesInvoice;
use App\Models\TenantCustomer;
use App\Services\Accounting\AccountingAccess;
use App\Services\BusinessDataContext;
use App\Services\Ecommerce\StoreAccess;
use App\Services\Pos\PosAccess;

class CrmProfiles
{
    public function __construct(private readonly CrmAccess $access, private readonly PosAccess $pos,
        private readonly StoreAccess $store, private readonly AccountingAccess $accounting,
        private readonly CrmCustomers $customers, private readonly SupportAccess $support) {}

    public function forCustomer(BusinessDataContext $context, TenantCustomer $customer): ?array
    {
        if (! $this->access->visible($context, $this->access->allows($context) && $this->access->enabled($context))) {
            return null;
        }
        $leads = $this->access->records($context, 'crm_leads')->where('customer_id', $customer->id);
        $opportunities = $this->access->records($context, 'crm_opportunities')->where('customer_id', $customer->id);
        $activities = $this->access->records($context, 'crm_activities')->where(fn ($rows) => $rows->where('customer_id', $customer->id)
            ->orWhereIn('lead_id', (clone $leads)->select('id'))->orWhereIn('opportunity_id', (clone $opportunities)->select('id')));
        $pos = null;
        if ($this->pos->enabled($context) && $this->pos->allows($context, 'read')) {
            $invoices = $context->branchRecords(SalesInvoice::class, includeInactiveForBusinessWide: true)->where('status', 'issued')
                ->where('customer_id', $customer->id)->select('sales_invoices.id');
            $pos = $this->pos->cashierRecords($context, 'pos_transactions')->whereIn('pos_transactions.invoice_id', $invoices)
                ->latest('id')->simplePaginate(10, ['id', 'sale_date'], 'crm_pos_page')->withQueryString();
        }
        $online = $this->store->enabled($context) && $this->store->allows($context, 'read')
            ? $this->store->orders($context)->where('customer_id', $customer->id)->latest('id')
                ->simplePaginate(10, ['id', 'number', 'status'], 'crm_online_page')->withQueryString() : null;

        return [
            'leads' => $leads->latest('id')->simplePaginate(10, ['id', 'name', 'reference', 'converted_at'], 'crm_lead_page')->withQueryString(),
            'opportunities' => $opportunities->latest('id')->simplePaginate(10, ['id', 'name', 'reference'], 'crm_opportunity_page')->withQueryString(),
            'activities' => $activities->latest('scheduled_at')->simplePaginate(10, ['*'], 'crm_activity_page')->withQueryString(),
            'pos' => $pos, 'online' => $online, 'accounting' => $this->accounting->allows($context, 'read'),
            'write' => $context->branch && $this->access->enabled($context),
            'communications' => $this->customers->profile($context, $customer->id),
            'support' => $this->support->visible($context) ? $this->support->tickets($context)->where('customer_id', $customer->id)
                ->latest('id')->simplePaginate(10, ['id', 'reference', 'subject', 'status'], 'crm_support_page')->withQueryString() : null,
        ];
    }
}
