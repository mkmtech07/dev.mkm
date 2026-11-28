<?php

namespace App\Services\Crm;

use App\Models\Quotations\Quotation;
use App\Services\BusinessDataContext;
use App\Services\Quotations\QuotationAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use stdClass;

class CrmQuotes
{
    public function __construct(private readonly CrmAccess $access, private readonly CrmSales $sales,
        private readonly CrmHistory $history, private readonly QuotationAccess $quotations) {}

    public function origin(BusinessDataContext $context, int $id): stdClass
    {
        abort_unless($this->access->allows($context) && $this->access->enabled($context)
            && $this->quotations->allows($context, 'manage') && $context->branch, 403);
        $opportunity = $this->sales->record($context, 'crm_opportunities', $id);
        if (! $opportunity->customer_id) {
            throw ValidationException::withMessages(['customer_id' => 'Link an active customer before quoting from an opportunity.']);
        }
        $this->sales->customer($context, $opportunity->customer_id);

        return $opportunity;
    }

    public function link(BusinessDataContext $context, int $id, Quotation $quote): void
    {
        $opportunity = $this->origin($context, $id);
        abort_unless($quote->tenant_id === $opportunity->tenant_id && $quote->branch_id === $opportunity->branch_id, 404);
        if ($quote->customer_id !== $opportunity->customer_id) {
            throw ValidationException::withMessages(['quotation_id' => 'Choose a quotation for this opportunity’s customer.']);
        }
        $root = $quote->original_id ?? $quote->id;
        $links = $this->access->business($opportunity->tenant_id, 'crm_opportunity_quotes')->where('quotation_id', $root);
        $existing = $links->first();
        if ($existing) {
            abort_unless($existing->opportunity_id === $opportunity->id, 409, 'This quotation family already has an opportunity.');

            return;
        }
        DB::table('crm_opportunity_quotes')->insert(['tenant_id' => $opportunity->tenant_id, 'branch_id' => $opportunity->branch_id,
            'opportunity_id' => $id, 'quotation_id' => $root, 'created_by' => $context->membership->user_id, 'created_at' => now()]);
        $this->history->add($context, 'opportunity', $opportunity, 'quotation_linked', ['quotation_id' => $root]);
    }

    public function related(BusinessDataContext $context, stdClass $opportunity): ?\Illuminate\Contracts\Pagination\Paginator
    {
        if (! $this->quotations->allows($context, 'read')) {
            return null;
        }
        $links = $this->access->business($opportunity->tenant_id, 'crm_opportunity_quotes')
            ->where('opportunity_id', $opportunity->id)->select('quotation_id');

        return $context->branchRecords(Quotation::class, includeInactiveForBusinessWide: true)
            ->where(fn ($quotes) => $quotes->whereIn('quotations.id', clone $links)->orWhereIn('original_id', clone $links))
            ->latest('quotations.id')->simplePaginate(10, ['*'], 'quotation_page')->withQueryString();
    }

    public function checkLinkedCustomer(Quotation $quote, int $customer): void
    {
        if ($quote->customer_id === $customer || ! Schema::hasTable('crm_opportunity_quotes')) {
            return;
        }
        if ($this->access->business($quote->tenant_id, 'crm_opportunity_quotes')->where('quotation_id', $quote->original_id ?? $quote->id)->exists()) {
            throw ValidationException::withMessages(['customer_id' => 'Keep the customer on a linked quotation. Create a new quotation for a different customer.']);
        }
    }
}
