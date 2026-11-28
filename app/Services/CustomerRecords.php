<?php

namespace App\Services;

use App\Enums\CustomerType;
use App\Models\TenantCustomer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerRecords
{
    private const PAN_PATTERN = '[A-Z]{3}[ABCFGHLJPT][A-Z](?!0000)[0-9]{4}[A-Z]';

    public function create(Request $request, BusinessDataContext $context, ?int $limit, bool $checkDuplicateContact = false): TenantCustomer
    {
        Gate::authorize('create', [TenantCustomer::class, $context]);
        $data = $this->validatedCustomer($request, $context);
        return $this->createNew($context->tenant()->id, $data, $limit, $checkDuplicateContact);
    }

    /** Allocate a new customer without matching an existing record. Call under the tenant lock. */
    public function createNew(int $tenantId, array $data, ?int $limit, bool $checkDuplicateContact = false): TenantCustomer
    {
        $customers = TenantCustomer::query()->where('tenant_id', $tenantId);
        if ($checkDuplicateContact && isset($data['mobile']) && (clone $customers)->where('name', $data['name'])
            ->where('mobile', $data['mobile'])->exists()) {
            throw ValidationException::withMessages(['mobile' => 'A customer with this name and phone already exists. Search for the existing record.']);
        }
        if ($limit !== null && $customers->count() >= $limit) {
            throw ValidationException::withMessages(['customer_limit' => 'This business has reached its customer record limit.']);
        }

        DB::table('tenant_customer_sequences')->insertOrIgnore(['tenant_id' => $tenantId, 'last_number' => 0]);
        $sequence = DB::table('tenant_customer_sequences')->where('tenant_id', $tenantId);
        $sequence->increment('last_number');

        $customer = $customers->make($data);
        $customer->tenant_id = $tenantId;
        $customer->code = sprintf('CUS-%06d', $sequence->value('last_number'));
        $customer->save();

        return $customer;
    }

    public function validatedCustomer(Request $request, BusinessDataContext $context, ?TenantCustomer $customer = null): array
    {
        $fullDetails = Gate::allows('viewFullDetails', [TenantCustomer::class, $context]);
        $phone = ['nullable', 'string', 'max:40', 'regex:/\A\+?(?=.*[0-9])[0-9(). \-]+\z/'];
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(CustomerType::class)],
            'company_name' => ['nullable', 'string', 'max:255'],
            'mobile' => $phone,
            'email' => ['nullable', 'string', 'email', 'max:255'],
        ];
        $privateRules = [
            'contact_person' => ['nullable', 'string', 'max:255'],
            'alternate_phone' => $phone,
            'gstin' => ['nullable', 'string', 'regex:/\A(?!00)[0-9]{2}(?:'.self::PAN_PATTERN.'|[A-Z]{4}[0-9]{5}[A-Z])[A-Z0-9]{3}\z/'],
            'pan' => ['nullable', 'string', 'regex:/\A'.self::PAN_PATTERN.'\z/'],
            'billing_address' => ['nullable', 'string', 'max:500'],
            'shipping_address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
        foreach (['gstin', 'pan'] as $field) {
            if ($fullDetails && is_string($request->input($field))) {
                $request->merge([$field => strtoupper($request->input($field))]);
            }
        }

        $data = $request->validate([...$rules, ...($fullDetails ? $privateRules : array_fill_keys(array_keys($privateRules), ['missing']))], [
            'gstin.regex' => 'Enter a valid 15-character GSTIN.',
            'pan.regex' => 'Enter a valid 10-character PAN.',
        ]);

        $gstin = array_key_exists('gstin', $data) ? $data['gstin'] : $customer?->gstin;
        $pan = array_key_exists('pan', $data) ? $data['pan'] : $customer?->pan;
        if ($gstin && $pan) {
            $embedded = substr($gstin, 2, 10);
            if (preg_match('/\A'.self::PAN_PATTERN.'\z/', $embedded) && $embedded !== $pan) {
                throw ValidationException::withMessages(['gstin' => 'The PAN in the GSTIN must match the supplied PAN.']);
            }
        }

        foreach (['mobile', 'alternate_phone'] as $field) {
            if (isset($data[$field])) {
                $prefix = str_starts_with($data[$field], '+') ? '+' : '';
                $data[$field] = $prefix.preg_replace('/\D/', '', $data[$field]);
            }
        }

        return $data;
    }
}
