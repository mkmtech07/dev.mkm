<?php

namespace App\Services\Crm;

use App\Models\Billing\BillingItem;
use App\Models\TenantCustomer;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\CustomerRecords;
use App\Services\ModuleEntitlements;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class CrmSales
{
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];
    public const LEAD_STATES = [
        'new' => ['contacted', 'unqualified', 'lost', 'archived'],
        'contacted' => ['qualified', 'unqualified', 'lost', 'archived'],
        'qualified' => ['contacted', 'unqualified', 'lost', 'archived'],
        'unqualified' => ['contacted', 'archived'],
        'lost' => ['contacted', 'archived'],
        'archived' => [],
        'converted' => [],
    ];

    public function __construct(private readonly CrmAccess $access, private readonly CrmDirectories $directories,
        private readonly CrmHistory $history, private readonly CrmReminders $reminders, private readonly ModuleEntitlements $modules,
        private readonly CustomerRecords $customers) {}

    public static function utc(string $local): string
    {
        return Carbon::createFromFormat('Y-m-d\TH:i', $local, Gst::TIMEZONE)->setSecond(0)->utc()->toDateTimeString();
    }

    public static function local(?string $value): string
    {
        return $value ? Carbon::parse($value, 'UTC')->setTimezone(Gst::TIMEZONE)->format('Y-m-d\TH:i') : '';
    }

    public function record(BusinessDataContext $context, string $table, int $id, bool $lock = false): stdClass
    {
        return $this->access->records($context, $table)->when($lock, fn ($rows) => $rows->lockForUpdate())->find($id) ?? abort(404);
    }

    public function saveLead(BusinessDataContext $context, array $data, ?int $id): stdClass
    {
        $tenant = $context->tenant()->id;
        $records = $this->access->records($context, 'crm_leads');
        $lead = $id ? $this->record($context, 'crm_leads', $id, lock: true) : null;
        if ($lead && in_array($lead->status, ['converted', 'archived'], true)) {
            throw ValidationException::withMessages(['lead' => 'Converted and archived leads retain their original details.']);
        }
        $source = $this->access->business($tenant, 'crm_lead_sources')->find($data['source_id']);
        if (! $source || (! $source->active && (int) $source->id !== (int) $lead?->source_id)) {
            throw ValidationException::withMessages(['source_id' => 'Choose a lead source for this business.']);
        }
        $this->access->requireAssignee($context, $data['assigned_user_id']);
        $email = isset($data['email']) ? hash('sha256', mb_strtolower($data['email'])) : null;
        $phone = isset($data['phone']) ? preg_replace('/\D/', '', $data['phone']) : null;
        if (($email || $phone) && ($email !== $lead?->email_key || $phone !== $lead?->phone_key)
            && (clone $records)->when($id, fn ($rows) => $rows->where('id', '!=', $id))
                ->where(fn ($rows) => $rows->when($email, fn ($query) => $query->where('email_key', $email))
                    ->when($phone, fn ($query) => $query->orWhere('phone_key', $phone)))->exists()
            && ! ($data['confirm_duplicate'] ?? false)) {
            throw ValidationException::withMessages(['confirm_duplicate' => 'A visible lead has this email or phone. Review the matching contacts or confirm that this lead is separate.']);
        }
        $optional = ['company', 'contact', 'email', 'phone', 'alternate_phone', 'address', 'interests', 'notes'];
        $values = [
            ...array_fill_keys($optional, null), ...Arr::only($data, [...$optional, 'name', 'source_id', 'priority']),
            'assigned_user_id' => (int) $data['assigned_user_id'], 'catalog_item_id' => $this->item($context, $data['catalog_item_id'] ?? null, $lead?->catalog_item_id),
            'value_minor' => BillingAmounts::input($data['value'], 2, 'value'),
            'email_key' => $email, 'phone_key' => $phone,
            'tags' => json_encode(array_values(array_unique(array_filter(array_map('trim', explode(',', $data['tags'] ?? ''))))), JSON_THROW_ON_ERROR),
            'follow_up_at' => isset($data['follow_up_at']) ? self::utc($data['follow_up_at']) : null, 'updated_at' => now(),
        ];
        if ($lead) {
            $records->where('id', $id)->update($values);
        } else {
            $id = $records->insertGetId([...$this->ownership($context), ...$values, 'reference' => 'LD-'.Str::ulid(), 'status' => 'new']);
        }
        $result = $this->record($context, 'crm_leads', $id);
        $this->edited($context, 'lead', $result, $lead);

        return $result;
    }

    public function changeLead(BusinessDataContext $context, int $id, string $status, ?string $reason): void
    {
        $lead = $this->record($context, 'crm_leads', $id, lock: true);
        if (! in_array($status, self::LEAD_STATES[$lead->status], true)) {
            throw ValidationException::withMessages(['status' => 'This lead cannot move to the requested state.']);
        }
        $this->access->records($context, 'crm_leads')->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);
        $this->history->add($context, 'lead', $lead, 'state_changed', ['from' => $lead->status, 'to' => $status, 'reason' => $reason]);
    }

    public function convert(BusinessDataContext $context, int $id, array $data): stdClass
    {
        $lead = $this->record($context, 'crm_leads', $id, lock: true);
        $target = (int) ($data['customer_id'] ?? 0);
        $pipeline = (int) ($data['pipeline_id'] ?? 0);
        $hash = hash('sha256', json_encode([$target, $pipeline], JSON_THROW_ON_ERROR));
        if ($lead->status === 'converted') {
            abort_unless($lead->conversion_key === $data['request_key'] && hash_equals($lead->conversion_hash, $hash), 409,
                'This lead already has a recorded conversion.');

            return $lead;
        }
        if ($lead->status !== 'qualified') {
            throw ValidationException::withMessages(['status' => 'Qualify the lead before conversion.']);
        }
        Gate::authorize('create', [TenantCustomer::class, $context]);
        $tenant = $context->tenant()->id;
        $opportunity = $this->access->records($context, 'crm_opportunities')->where('lead_id', $id)->lockForUpdate()->first();
        if ($pipeline && ! $opportunity) {
            $this->directories->firstStage($tenant, $pipeline);
        }
        $customer = $target ? $this->customer($context, $target) : $this->customers->createNew($tenant, [
            'name' => $lead->name, 'type' => filled($lead->company) ? 'business' : 'individual',
            'company_name' => $lead->company, 'contact_person' => $lead->contact, 'email' => $lead->email,
            'mobile' => $this->normalPhone($lead->phone), 'alternate_phone' => $this->normalPhone($lead->alternate_phone),
            'billing_address' => $lead->address,
        ], $this->modules->forContext($context)['customers']['limit'] ?? null);
        $this->access->records($context, 'crm_leads')->where('id', $id)->update([
            'status' => 'converted', 'customer_id' => $customer->id, 'converted_by' => $context->membership->user_id,
            'converted_at' => now(), 'conversion_key' => $data['request_key'], 'conversion_hash' => $hash, 'updated_at' => now(),
        ]);
        if ($opportunity) {
            if ($opportunity->customer_id && (int) $opportunity->customer_id !== $customer->id) {
                throw ValidationException::withMessages(['customer_id' => 'The related opportunity already belongs to a different customer.']);
            }
            $this->access->records($context, 'crm_opportunities')->where('id', $opportunity->id)
                ->update(['customer_id' => $customer->id, 'version' => $opportunity->version + 1, 'updated_at' => now()]);
            $this->history->add($context, 'opportunity', $opportunity, 'customer_linked', ['customer_id' => $customer->id]);
        } elseif ($pipeline) {
            $opportunity = $this->saveOpportunity($context, [
                'lead_id' => $id, 'pipeline_id' => $pipeline, 'assigned_user_id' => $lead->assigned_user_id,
                'name' => $lead->name, 'priority' => $lead->priority, 'interests' => $lead->interests,
                'catalog_item_id' => $lead->catalog_item_id, 'value' => BillingAmounts::format($lead->value_minor),
            ], null);
        }
        $this->history->add($context, 'lead', $lead, 'converted', ['customer_id' => $customer->id, 'opportunity_id' => $opportunity?->id]);

        return $this->record($context, 'crm_leads', $id);
    }

    public function saveOpportunity(BusinessDataContext $context, array $data, ?int $id): stdClass
    {
        $existing = $id ? $this->record($context, 'crm_opportunities', $id, lock: true) : null;
        if ($existing && ($existing->closed_at || $existing->version !== (int) $data['version'])) {
            abort(409, 'This opportunity was changed or closed. Reload it before saving.');
        }
        $this->access->requireAssignee($context, $data['assigned_user_id']);
        $values = [
            ...array_fill_keys(['expected_on', 'interests', 'notes', 'next_action'], null),
            ...Arr::only($data, ['name', 'priority', 'expected_on', 'interests', 'notes', 'next_action']),
            'assigned_user_id' => (int) $data['assigned_user_id'], 'value_minor' => BillingAmounts::input($data['value'], 2, 'value'),
            'catalog_item_id' => $this->item($context, $data['catalog_item_id'] ?? null, $existing?->catalog_item_id), 'updated_at' => now(),
        ];
        $records = $this->access->records($context, 'crm_opportunities');
        if ($existing) {
            $records->where('id', $id)->update([...$values, 'version' => $existing->version + 1]);
        } else {
            $lead = isset($data['lead_id']) ? $this->record($context, 'crm_leads', $data['lead_id']) : null;
            if ($lead && (! in_array($lead->status, ['qualified', 'converted'], true)
                || (clone $records)->where('lead_id', $lead->id)->exists())) {
                throw ValidationException::withMessages(['lead_id' => 'Use a qualified or converted lead with no existing opportunity.']);
            }
            $customer = isset($data['customer_id']) ? $this->customer($context, $data['customer_id'])->id : $lead?->customer_id;
            if ((! $lead && ! $customer) || ($lead && $customer !== $lead->customer_id)) {
                throw ValidationException::withMessages(['customer_id' => 'Select an active customer or a lead. Convert the lead before linking it to a customer.']);
            }
            $stage = $this->directories->firstStage($context->tenant()->id, $data['pipeline_id']);
            $id = $records->insertGetId([
                ...$this->ownership($context), ...$values, 'reference' => 'OP-'.Str::ulid(),
                'lead_id' => $lead?->id, 'customer_id' => $customer, 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id,
            ]);
        }
        $result = $this->record($context, 'crm_opportunities', $id);
        $this->edited($context, 'opportunity', $result, $existing);

        return $result;
    }

    public function move(BusinessDataContext $context, int $id, int $target, int $version, ?string $reason): stdClass
    {
        $record = $this->record($context, 'crm_opportunities', $id, lock: true);
        abort_unless($record->version === $version, 409, 'This opportunity has changed. Reload before moving it.');
        $stages = $this->directories->stages($record->tenant_id, $record->pipeline_id);
        $from = (clone $stages)->find($record->stage_id);
        $stage = $stages->where('active', true)->find($target) ?? abort(404);
        if ($record->stage_id === $target) {
            return $record;
        }
        if ($record->closed_at) {
            abort_unless($context->membership->hasBusinessWideAccess(), 403, 'Only business administrators can reopen a closed opportunity.');
            if (! $this->access->business($record->tenant_id, 'crm_pipelines')->where('active', true)->find($record->pipeline_id)) {
                throw ValidationException::withMessages(['stage_id' => 'Reactivate the pipeline before reopening this opportunity.']);
            }
        }
        if (($record->closed_at && ($stage->kind !== 'open' || ! $reason)) || ($stage->kind === 'lost' && ! $reason)) {
            throw ValidationException::withMessages(['reason' => 'Provide a reason for loss or reopening and select an eligible stage.']);
        }
        $this->access->records($context, 'crm_opportunities')->where('id', $id)->update([
            'stage_id' => $stage->id, 'closed_at' => $stage->kind === 'open' ? null : now(),
            'lost_reason' => $stage->kind === 'lost' ? $reason : null, 'version' => $record->version + 1, 'updated_at' => now(),
        ]);
        $this->history->add($context, 'opportunity', $record, 'stage_changed', [
            'from' => $from->name, 'to' => $stage->name, 'from_stage_id' => $from->id, 'to_stage_id' => $stage->id,
            'kind' => $stage->kind, 'probability' => $stage->probability, 'reason' => $reason,
        ]);

        return $this->record($context, 'crm_opportunities', $id);
    }

    private function normalPhone(?string $phone): ?string
    {
        return $phone ? (str_starts_with($phone, '+') ? '+' : '').preg_replace('/\D/', '', $phone) : null;
    }

    public function customer(BusinessDataContext $context, int $id): TenantCustomer
    {
        return $context->businessRecords(TenantCustomer::class)->where('status', TenantCustomer::ACTIVE)->find($id) ?? abort(404);
    }

    private function item(BusinessDataContext $context, ?int $id, ?int $existing): ?int
    {
        if ($id === null || $id === $existing) {
            return $id;
        }
        abort_unless(($this->modules->forContext($context)['billing']['enabled'] ?? false)
            && $context->businessRecords(BillingItem::class)->whereKey($id)->where('active', true)->exists(), 404);

        return $id;
    }

    public function ownership(BusinessDataContext $context): array
    {
        return ['tenant_id' => $context->tenant()->id, 'branch_id' => $context->requireBranch()->id,
            'created_by' => $context->membership->user_id, 'created_at' => now()];
    }

    private function edited(BusinessDataContext $context, string $kind, stdClass $record, ?stdClass $previous): void
    {
        $details = ['from_assignee' => $previous?->assigned_user_id, 'to_assignee' => $record->assigned_user_id];
        $event = $this->history->add($context, $kind, $record, $previous ? 'updated' : 'created', $details);
        if ($previous?->assigned_user_id !== $record->assigned_user_id) {
            $this->reminders->add($record, $kind, $kind.'_assigned', (string) $event, $context->membership->user_id);
        }
    }
}
