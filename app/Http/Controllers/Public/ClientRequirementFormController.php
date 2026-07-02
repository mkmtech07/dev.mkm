<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublicClientRequirementSubmitRequest;
use App\Models\ClientRequirement;
use App\Models\WebsiteSetting;
use App\Services\ClientRequirementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ClientRequirementFormController extends Controller
{
    public function show(string $token): View
    {
        $requirement = $this->requirementForToken($token);

        return view('public.client-requirements.form', [
            'requirement' => $requirement,
            'websiteSettings' => $this->websiteSettingsFor($requirement),
            'submitted' => request()->boolean('submitted') || session()->has('success'),
        ]);
    }

    public function submit(
        PublicClientRequirementSubmitRequest $request,
        string $token,
        ClientRequirementService $service,
    ): RedirectResponse {
        $requirement = $this->requirementForToken($token);

        abort_if($requirement->isPublicLocked(), 403, 'This requirement form is no longer accepting changes.');

        $service->submitPublicRequirement($requirement, $request->validated());

        return to_route('client-requirements.public.show', ['token' => $token, 'submitted' => 1])
            ->with('success', 'Thank you. Your project requirements have been submitted successfully. We will review the details and contact you soon.');
    }

    private function requirementForToken(string $token): ClientRequirement
    {
        return ClientRequirement::withoutTenant()
            ->with(['servicePackage:id,name,price_label'])
            ->publiclyEnabled()
            ->where('public_token', $token)
            ->firstOrFail();
    }

    private function websiteSettingsFor(ClientRequirement $requirement): WebsiteSetting
    {
        if (! Schema::hasTable('website_settings')) {
            return new WebsiteSetting(['site_name' => config('app.name', 'CMS Website')]);
        }

        $query = WebsiteSetting::withoutTenant();
        if ($requirement->tenant_id) {
            $tenantSettings = (clone $query)->where('tenant_id', $requirement->tenant_id)->first();
            if ($tenantSettings) {
                return $tenantSettings;
            }
        }

        return $query->oldest('id')->first() ?? new WebsiteSetting(['site_name' => config('app.name', 'CMS Website')]);
    }
}
