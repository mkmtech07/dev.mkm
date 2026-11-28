<?php

namespace App\Services\Billing;

use App\Models\Billing\BillingProfile;
use App\Models\Tenant;
use App\Models\TenantBranch;
use App\Services\BusinessDataContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BillingProfiles
{
    public function forBranch(BusinessDataContext $context): array
    {
        return $this->snapshot($context, $this->effectiveProfile($context));
    }

    public function effectiveProfile(BusinessDataContext $context): BillingProfile
    {
        return $this->forLocation($context->tenant(), $context->requireBranch());
    }

    public function forLocation(Tenant $tenant, TenantBranch $branch): BillingProfile
    {
        abort_unless((int) $branch->tenant_id === $tenant->id, 403);
        $profiles = BillingProfile::query()->where('tenant_id', $tenant->id);
        $profile = (clone $profiles)->where('scope_key', 'branch-'.$branch->id)->first();
        if (! $profile) {
            $profile = $profiles->where('scope_key', 'business')->first();
        }
        if (! $profile) {
            throw ValidationException::withMessages(['billing_profile' => 'Configure a business or branch billing profile before saving an invoice.']);
        }
        if (! Gst::matchesBranchState($branch->state, $profile->details['state_code'])) {
            throw ValidationException::withMessages(['billing_profile' => 'Configure a billing profile that matches this branch’s state.']);
        }

        return $profile;
    }

    public function snapshot(BusinessDataContext $context, BillingProfile $profile): array
    {
        return [...$profile->details, 'branch_name' => $context->requireBranch()->name];
    }

    public function registerGstin(int $tenantId, string $gstin): void
    {
        DB::table('billing_gst_registrations')->insertOrIgnore(['gstin' => $gstin, 'tenant_id' => $tenantId]);
        $owner = DB::table('billing_gst_registrations')->where('gstin', $gstin)->lockForUpdate()->value('tenant_id');
        if ((int) $owner !== $tenantId) {
            throw ValidationException::withMessages(['gstin' => 'This registration is already assigned to a different business.']);
        }
    }

    public function logo(int $tenantId, ?string $path): ?string
    {
        if (! $path || ! preg_match('~\Abilling-logos/'.$tenantId.'/[a-f0-9]{64}\.jpg\z~', $path)) {
            return null;
        }

        $contents = Storage::disk('local')->get($path);

        return $contents ? 'data:image/jpeg;base64,'.base64_encode($contents) : null;
    }
}
