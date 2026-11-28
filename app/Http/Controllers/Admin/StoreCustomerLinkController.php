<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantCustomer;
use App\Services\BusinessDataContext;
use App\Services\Ecommerce\StoreAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StoreCustomerLinkController extends Controller
{
    public function __construct(private readonly StoreAccess $access) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $this->access->context($request, 'configure', true);
        $filter = $request->validate(['email' => ['nullable', 'email', 'max:255']]);
        $identities = DB::table('online_identities as identity')->where('identity.tenant_id', $tenant->id)
            ->leftJoin('tenant_customers as customer', fn ($join) => $join->on('customer.id', '=', 'identity.customer_id')->on('customer.tenant_id', '=', 'identity.tenant_id'))
            ->when(isset($filter['email']), fn ($rows) => $rows->where('identity.email', mb_strtolower($filter['email'])))
            ->orderByDesc('identity.id')->paginate(20, ['identity.id', 'identity.name', 'identity.email',
                'identity.customer_id', 'customer.code as customer_code'])->withQueryString();

        return view('admin.business.ecommerce.customer-links', compact('tenant', 'identities'));
    }

    public function link(Request $request, Tenant $tenant, int $record): RedirectResponse
    {
        $this->access->write($request, 'configure', true, function (BusinessDataContext $context) use ($request, $record): void {
            $data = $request->validate([
                'customer_code' => ['required', 'string', 'max:24'], 'previous_customer_id' => ['present', 'nullable', 'integer'],
                'verified' => ['required', 'accepted'], 'reason' => ['required', 'string', 'min:8', 'max:500'],
            ]);
            $tenant = $context->tenant();
            $identities = DB::table('online_identities')->where('tenant_id', $tenant->id);
            $identity = (clone $identities)->lockForUpdate()->find($record) ?? abort(404);
            $customer = $tenant->customers()->where('code', $data['customer_code'])->where('status', TenantCustomer::ACTIVE)
                ->whereNull('gstin')->first();
            if (! $customer) {
                throw ValidationException::withMessages(['customer_code' => 'Choose one active local customer by their exact customer code.']);
            }
            if ((int) $identity->customer_id !== (int) $data['previous_customer_id']) {
                throw ValidationException::withMessages(['customer_code' => 'The account link has changed. Reload and verify the current customer before continuing.']);
            }
            if ($identity->customer_id === $customer->id) {
                return;
            }
            if ((clone $identities)->where('customer_id', $customer->id)->exists()) {
                throw ValidationException::withMessages(['customer_code' => 'This customer already belongs to another storefront identity. Verify the conflict before proceeding.']);
            }
            $identities->where('id', $record)->update(['customer_id' => $customer->id, 'updated_at' => now()]);
            DB::table('online_customer_link_events')->insert([
                'tenant_id' => $tenant->id, 'identity_id' => $record, 'customer_id' => $customer->id,
                'previous_customer_id' => $identity->customer_id, 'actor_id' => $context->membership->user_id,
                'reason' => $data['reason'], 'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Verified customer link recorded for future orders.');
    }
}
