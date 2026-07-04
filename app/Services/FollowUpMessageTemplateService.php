<?php

namespace App\Services;

use App\Models\FollowUpMessageTemplate;
use App\Models\ClientProject;
use App\Models\ClientHandoverNote;
use App\Models\ClientRequirement;
use App\Models\Lead;
use App\Models\Proposal;
use App\Models\ServicePackage;
use App\Models\WebsiteSetting;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class FollowUpMessageTemplateService
{
    public function generateSlug(string $name, ?FollowUpMessageTemplate $ignore = null): string
    {
        $base = Str::slug($name) ?: 'follow-up-template';
        $slug = $base;
        $counter = 2;

        while (FollowUpMessageTemplate::withTrashed()
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }

    /** @param array<string, mixed> $data */
    public function createTemplate(array $data): FollowUpMessageTemplate
    {
        return DB::transaction(function () use ($data): FollowUpMessageTemplate {
            $template = FollowUpMessageTemplate::create([
                ...$data,
                'slug' => data_get($data, 'slug') ?: $this->generateSlug((string) data_get($data, 'name')),
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);

            return $template->fresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function updateTemplate(FollowUpMessageTemplate $template, array $data): FollowUpMessageTemplate
    {
        return DB::transaction(function () use ($template, $data): FollowUpMessageTemplate {
            $template->update([
                ...$data,
                'slug' => data_get($data, 'slug') ?: $this->generateSlug((string) data_get($data, 'name'), $template),
                'updated_by' => Auth::id(),
            ]);

            return $template->fresh();
        });
    }

    public function duplicateTemplate(FollowUpMessageTemplate $template): FollowUpMessageTemplate
    {
        return DB::transaction(function () use ($template): FollowUpMessageTemplate {
            $copy = $template->replicate(['slug', 'created_by', 'updated_by']);
            $copy->name = Str::limit($template->name.' Copy', 255, '');
            $copy->slug = $this->generateSlug($copy->name);
            $copy->status = false;
            $copy->created_by = Auth::id();
            $copy->updated_by = Auth::id();
            $copy->save();

            return $copy->fresh();
        });
    }

    public function toggleStatus(FollowUpMessageTemplate $template): FollowUpMessageTemplate
    {
        $template->update([
            'status' => ! $template->status,
            'updated_by' => Auth::id(),
        ]);

        return $template->fresh();
    }

    public function activeTemplates(?string $type = null): Collection
    {
        return FollowUpMessageTemplate::query()
            ->active()
            ->when($type && in_array($type, FollowUpMessageTemplate::TYPES, true), fn ($query) => $query->where('type', $type))
            ->ordered()
            ->get();
    }

    /** @param array<string, mixed> $data */
    public function renderTemplate(string $message, array $data): string
    {
        $values = [...$this->defaultData(), ...$data];

        foreach ($values as $key => $value) {
            $message = str_replace('{'.$key.'}', (string) $value, $message);
        }

        return $message;
    }

    /**
     * @return array<string, string>
     */
    public function availableVariables(): array
    {
        return [
            'site_name' => 'Website or company name',
            'site_url' => 'Website URL',
            'client_name' => 'Client name',
            'business_name' => 'Business or company name',
            'client_phone' => 'Client phone number',
            'client_email' => 'Client email address',
            'business_type' => 'Business type or project category',
            'requirement' => 'Requested service or package',
            'package_name' => 'Selected service package',
            'package_price' => 'Package price label',
            'package_features' => 'Package feature summary',
            'package_timeline' => 'Package timeline',
            'proposal_no' => 'Proposal number',
            'proposal_title' => 'Proposal title',
            'proposal_total' => 'Proposal total amount',
            'proposal_validity_date' => 'Proposal validity date',
            'requirement_link' => 'Client requirement collection form link',
            'project_no' => 'Project delivery tracker number',
            'handover_no' => 'Handover note number',
            'handover_link' => 'Secure handover note public link',
            'website_url' => 'Delivered website URL',
            'admin_url' => 'Delivered admin URL',
            'support_end_date' => 'Support period end date',
            'project_title' => 'Project title',
            'project_stage' => 'Current project delivery stage',
            'demo_url' => 'Project demo URL',
            'final_url' => 'Final delivery URL',
            'expected_delivery_date' => 'Expected project delivery date',
            'due_amount' => 'Project pending payment amount',
            'demo_link' => 'Demo page link',
            'pricing_link' => 'Pricing page link',
            'contact_phone' => 'Business contact phone',
            'whatsapp_number' => 'Business WhatsApp number',
            'support_email' => 'Business support email',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function defaultData(): array
    {
        $settings = $this->websiteSettings();

        return [
            'site_name' => $settings?->site_name ?: config('app.name', 'CMS Website'),
            'site_url' => url('/'),
            'client_name' => '',
            'business_name' => '',
            'client_phone' => '',
            'client_email' => '',
            'business_type' => '',
            'requirement' => '',
            'package_name' => '',
            'package_price' => '',
            'package_features' => '',
            'package_timeline' => '',
            'proposal_no' => '',
            'proposal_title' => '',
            'proposal_total' => '',
            'proposal_validity_date' => '',
            'requirement_link' => '',
            'project_no' => '',
            'handover_no' => '',
            'handover_link' => '',
            'website_url' => '',
            'admin_url' => '',
            'support_end_date' => '',
            'project_title' => '',
            'project_stage' => '',
            'demo_url' => '',
            'final_url' => '',
            'expected_delivery_date' => '',
            'due_amount' => '',
            'demo_link' => url('/book-demo'),
            'pricing_link' => url('/pricing'),
            'contact_phone' => $settings?->phone ?: '',
            'whatsapp_number' => $settings?->whatsapp ?: '',
            'support_email' => $settings?->email ?: config('mail.from.address', ''),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function sampleData(): array
    {
        return [
            ...$this->defaultData(),
            'client_name' => 'Rahul Sharma',
            'business_name' => 'Sharma Traders',
            'client_phone' => '+91 98765 43210',
            'client_email' => 'rahul@example.com',
            'business_type' => 'Retail Shop',
            'requirement' => 'Business website with enquiry form',
            'package_name' => 'Business Website Package',
            'package_price' => 'Rs. 14,999',
            'package_features' => 'Admin panel, SEO setup, lead enquiry system',
            'package_timeline' => '7-10 days',
            'proposal_no' => 'PROP-202607-0001',
            'proposal_title' => 'Business Website Proposal',
            'proposal_total' => 'Rs. 14,999',
            'proposal_validity_date' => now()->addDays(15)->format('d M Y'),
            'requirement_link' => url('/client-requirement/sample-token'),
            'project_no' => 'PRJ-202607-0001',
            'handover_no' => 'HND-202607-0001',
            'handover_link' => url('/handover/HND-202607-0001/sample-token'),
            'website_url' => 'https://sharma-traders.example.com',
            'admin_url' => 'https://sharma-traders.example.com/admin',
            'support_end_date' => now()->addMonth()->format('d M Y'),
            'project_title' => 'Business Website Delivery',
            'project_stage' => 'Demo Sent',
            'demo_url' => url('/demo/sharma-traders'),
            'final_url' => url('/sharma-traders'),
            'expected_delivery_date' => now()->addDays(7)->format('d M Y'),
            'due_amount' => 'INR 7,500.00',
            'demo_link' => url('/demos'),
            'pricing_link' => url('/pricing'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getTemplateDataFromLead(Lead $lead): array
    {
        $lead->loadMissing(['service:id,title', 'package:id,name,price_label,features,timeline']);
        $packageData = $lead->package ? $this->packageData($lead->package) : [];

        return [
            ...$this->defaultData(),
            ...$packageData,
            'client_name' => $lead->name ?: '',
            'business_name' => $lead->company_name ?: '',
            'client_phone' => $lead->whatsapp ?: ($lead->phone ?: ''),
            'client_email' => $lead->email ?: '',
            'business_type' => $lead->source ? Lead::label($lead->source) : '',
            'requirement' => $lead->package?->name ?: ($lead->service?->title ?: ($lead->subject ?: '')),
            'requirement_link' => $this->latestRequirementLink(['lead_id' => $lead->id]),
            ...$this->latestProjectData(['lead_id' => $lead->id]),
            ...$this->latestHandoverData(['client_email' => $lead->email]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getTemplateDataFromProposal(Proposal $proposal): array
    {
        $proposal->loadMissing(['items.package', 'lead.package', 'tenant']);
        $package = $proposal->items->first(fn ($item) => $item->package)?->package ?: $proposal->lead?->package;
        $packageData = $package ? $this->packageData($package) : [];

        return [
            ...$this->defaultData(),
            ...$packageData,
            'client_name' => $proposal->client_name ?: '',
            'business_name' => $proposal->client_business_name ?: ($proposal->tenant?->name ?: ''),
            'client_phone' => $proposal->client_phone ?: ($proposal->lead?->whatsapp ?: ($proposal->lead?->phone ?: ($proposal->tenant?->client_phone ?: ''))),
            'client_email' => $proposal->client_email ?: ($proposal->lead?->email ?: ($proposal->tenant?->client_email ?: '')),
            'business_type' => $proposal->business_type ?: ($proposal->project_type ?: ''),
            'requirement' => $package?->name ?: ($proposal->project_type ?: $proposal->title),
            'proposal_no' => $proposal->proposal_no ?: '',
            'proposal_title' => $proposal->title ?: '',
            'proposal_total' => $this->formatMoney((float) $proposal->total_amount, $proposal->currency ?: 'INR'),
            'proposal_validity_date' => $proposal->validity_date?->format('d M Y') ?: '',
            'requirement_link' => $this->latestRequirementLink(['proposal_id' => $proposal->id]),
            ...$this->latestProjectData(['proposal_id' => $proposal->id]),
            ...$this->latestHandoverData(['proposal_id' => $proposal->id]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getTemplateDataFromHandover(ClientHandoverNote $note): array
    {
        return [
            ...$this->defaultData(),
            'client_name' => $note->client_name ?: '',
            'business_name' => $note->client_business_name ?: '',
            'client_phone' => $note->client_phone ?: '',
            'client_email' => $note->client_email ?: '',
            'business_type' => $note->project_type ?: '',
            'requirement' => $note->project_title ?: '',
            'project_title' => $note->project_title ?: '',
            'handover_no' => $note->handover_no ?: '',
            'handover_link' => $note->publicUrl() ?: '',
            'website_url' => $note->website_url ?: ($note->final_url ?: ($note->demo_url ?: '')),
            'admin_url' => $note->admin_url ?: '',
            'support_end_date' => $note->support_end_date?->format('d M Y') ?: '',
        ];
    }

    public function generateWhatsAppLink(?string $phone, string $message): ?string
    {
        $number = $this->cleanPhoneNumber($phone);
        if ($number === null) {
            return null;
        }

        return 'https://wa.me/'.$number.'?text='.rawurlencode($message);
    }

    public function cleanPhoneNumber(?string $phone): ?string
    {
        $number = preg_replace('/\D+/', '', (string) $phone) ?: '';
        $number = ltrim($number, '0');

        if ($number === '') {
            return null;
        }

        if (strlen($number) === 10) {
            $number = '91'.$number;
        }

        return $number;
    }

    private function formatMoney(float $value, string $currency = 'INR'): string
    {
        return $currency.' '.number_format($value, 2);
    }

    /**
     * @return array<string, string>
     */
    private function packageData(ServicePackage $package): array
    {
        return [
            'package_name' => $package->name ?: '',
            'package_price' => $package->price_label ?: app(ServicePackageService::class)->formatPriceLabel($package) ?: '',
            'package_features' => implode(', ', $package->featureTexts()),
            'package_timeline' => $package->timeline ?: '',
        ];
    }

    private function websiteSettings(): ?WebsiteSetting
    {
        if (! Schema::hasTable('website_settings')) {
            return null;
        }

        return WebsiteSetting::withoutTenant()->oldest('id')->first();
    }

    /**
     * @param array<string, mixed> $where
     */
    private function latestRequirementLink(array $where): string
    {
        if (! Schema::hasTable('client_requirements')) {
            return '';
        }

        $requirement = ClientRequirement::withoutTenant()
            ->publiclyEnabled()
            ->where($where)
            ->latest()
            ->first();

        return $requirement?->publicUrl() ?: '';
    }

    /**
     * @param array<string, mixed> $where
     * @return array<string, string>
     */
    private function latestHandoverData(array $where): array
    {
        $empty = [
            'handover_no' => '',
            'handover_link' => '',
            'website_url' => '',
            'admin_url' => '',
            'support_end_date' => '',
        ];

        if (! Schema::hasTable('client_handover_notes')) {
            return $empty;
        }

        $where = collect($where)
            ->filter(fn ($value) => filled($value))
            ->all();

        if ($where === []) {
            return $empty;
        }

        $note = ClientHandoverNote::withoutTenant()
            ->where($where)
            ->latest()
            ->first();

        if (! $note) {
            return $empty;
        }

        return [
            'handover_no' => $note->handover_no ?: '',
            'handover_link' => $note->publicUrl() ?: '',
            'website_url' => $note->website_url ?: ($note->final_url ?: ($note->demo_url ?: '')),
            'admin_url' => $note->admin_url ?: '',
            'support_end_date' => $note->support_end_date?->format('d M Y') ?: '',
        ];
    }

    /**
     * @param array<string, mixed> $where
     * @return array<string, string>
     */
    private function latestProjectData(array $where): array
    {
        $empty = [
            'project_no' => '',
            'handover_no' => '',
            'handover_link' => '',
            'website_url' => '',
            'admin_url' => '',
            'support_end_date' => '',
            'project_title' => '',
            'project_stage' => '',
            'demo_url' => '',
            'final_url' => '',
            'expected_delivery_date' => '',
            'due_amount' => '',
        ];

        if (! Schema::hasTable('client_projects')) {
            return $empty;
        }

        $project = ClientProject::withoutTenant()
            ->where($where)
            ->latest()
            ->first();

        if (! $project) {
            return $empty;
        }

        return [
            'project_no' => $project->project_no ?: '',
            'project_title' => $project->project_title ?: '',
            'project_stage' => ClientProject::label($project->current_stage),
            'website_url' => $project->final_url ?: ($project->demo_url ?: ''),
            'admin_url' => $project->admin_url ?: '',
            'support_end_date' => $project->maintenance_end_date?->format('d M Y') ?: '',
            'demo_url' => $project->demo_url ?: '',
            'final_url' => $project->final_url ?: '',
            'expected_delivery_date' => $project->expected_delivery_date?->format('d M Y') ?: '',
            'due_amount' => $this->formatMoney((float) $project->due_amount, 'INR'),
        ];
    }
}
