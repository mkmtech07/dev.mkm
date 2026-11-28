<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Models\Billing\BillingProfile;
use App\Models\Tenant;
use App\Services\Billing\BillingAccess;
use App\Services\Billing\BillingProfiles;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Support\SafeMedia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BillingSettingsController extends Controller
{
    public function __construct(private readonly BillingAccess $access, private readonly BillingProfiles $profiles) {}

    public function edit(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'settings');
        $branchId = $request->validate(['branch_id' => ['nullable', 'integer', 'min:1']])['branch_id'] ?? null;
        $branches = $context->tenant()->branches()->active()->orderBy('name')->get(['id', 'name']);
        abort_if($branchId && ! $branches->contains('id', (int) $branchId), 404);
        $scope = $branchId ? 'branch-'.$branchId : 'business';
        $profiles = $context->businessRecords(BillingProfile::class);
        $profile = $profiles->where('scope_key', $scope)->first();
        $defaults = $branchId ? $context->businessRecords(BillingProfile::class)->where('scope_key', 'business')->first()?->details : [];
        $details = $profile?->details ?? $defaults;

        return view('admin.business.billing.settings', compact('tenant', 'branches', 'branchId', 'details'));
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $branchId = $this->access->write($request, 'settings', false, function (BusinessDataContext $context) use ($request): ?int {
            $data = $request->validate([
                'branch_id' => ['nullable', 'integer', 'min:1'], 'legal_name' => ['required', 'string', 'max:255'],
                'trade_name' => ['nullable', 'string', 'max:255'], 'registered' => ['required', 'boolean'],
                'gstin' => ['nullable', 'string', 'size:15'], 'address' => ['required', 'string', 'max:500'],
                'state_code' => ['required', 'string', Rule::in(array_keys(Gst::STATES))], 'phone' => ['nullable', 'string', 'max:40'],
                'email' => ['nullable', 'email', 'max:255'], 'fy_start_month' => ['required', 'integer', 'between:1,12'],
                'series' => ['required', 'string', 'regex:/\A[A-Za-z0-9]{1,4}\z/'], 'hsn_digits' => ['required', 'integer', Rule::in([4, 6])],
                'payment_terms' => ['nullable', 'string', 'max:1000'], 'bank_details' => ['nullable', 'string', 'max:500'],
                'invoice_notes' => ['nullable', 'string', 'max:1000'], 'signatory' => ['nullable', 'string', 'max:120'],
                'logo' => ['nullable', 'file', 'max:256', 'mimes:jpg,jpeg', 'extensions:jpg,jpeg'],
            ]);
            $branch = isset($data['branch_id']) ? $context->tenant()->branches()->active()->findOrFail($data['branch_id']) : null;
            $registered = (bool) $data['registered'];
            $gstin = isset($data['gstin']) ? strtoupper($data['gstin']) : null;
            if ($registered && (! $gstin || ! Gst::validRegistration($gstin, $data['state_code']))) {
                throw ValidationException::withMessages(['gstin' => 'Enter a regular GSTIN that matches the supplier state code.']);
            }
            if (! $registered && $gstin) {
                throw ValidationException::withMessages(['gstin' => 'Clear the GSTIN for an unregistered supplier.']);
            }
            if ($registered && (int) $data['fy_start_month'] !== 4) {
                throw ValidationException::withMessages(['fy_start_month' => 'Use April as the financial year start for GST registrations.']);
            }
            if ($branch && ! Gst::matchesBranchState($branch->state, $data['state_code'])) {
                throw ValidationException::withMessages(['state_code' => 'Use the branch state for its billing profile.']);
            }
            if ($registered) {
                $this->profiles->registerGstin($context->tenant()->id, $gstin);
            }

            $scope = $branch ? 'branch-'.$branch->id : 'business';
            $profiles = $context->businessRecords(BillingProfile::class);
            $profile = $profiles->firstOrNew(['scope_key' => $scope]);
            $logoPath = $profile->details['logo_path'] ?? null;
            if ($upload = $request->file('logo')) {
                $path = $upload->getRealPath();
                if (! SafeMedia::isSafeFile($path, 'jpg') || max(array_slice(getimagesize($path), 0, 2)) > 4096) {
                    throw ValidationException::withMessages(['logo' => 'Upload a valid JPEG up to 4096 pixels wide or high.']);
                }
                $bytes = $upload->get();
                $logoPath = 'billing-logos/'.$context->tenant()->id.'/'.hash('sha256', $bytes).'.jpg';
                abort_unless(Storage::disk('local')->put($logoPath, $bytes), 500, 'The billing logo could not be stored.');
            }

            unset($data['branch_id'], $data['logo']);
            $profile->fill(['branch_id' => $branch?->id, 'details' => [
                ...$data, 'registered' => $registered, 'gstin' => $gstin, 'series' => strtoupper($data['series']),
                'fy_start_month' => (int) $data['fy_start_month'], 'hsn_digits' => (int) $data['hsn_digits'],
                'currency' => 'INR', 'logo_path' => $logoPath,
            ]])->save();

            return $branch?->id;
        });

        return to_route('admin.business.billing.settings', [$tenant, 'branch_id' => $branchId])->with('success', 'Billing profile saved.');
    }
}
