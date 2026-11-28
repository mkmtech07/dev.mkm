<?php

namespace App\Services\Crm;

use App\Services\Accounting\SupportingDocuments;
use App\Services\BusinessDataContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class CrmActivities
{
    public const KINDS = ['call' => 'Phone call', 'meeting' => 'Meeting', 'email' => 'Email record', 'inquiry' => 'Customer inquiry',
        'follow_up' => 'Follow-up', 'demo' => 'Product demonstration', 'visit' => 'Customer visit', 'note' => 'Internal note',
        'task' => 'Task', 'support' => 'Support activity'];

    public function __construct(private readonly CrmAccess $access, private readonly CrmSales $sales, private readonly CrmHistory $history) {}

    public function save(BusinessDataContext $context, array $data, ?UploadedFile $file): stdClass
    {
        $relations = array_filter(Arr::only($data, ['lead_id', 'opportunity_id', 'customer_id']));
        if (count($relations) !== 1) {
            throw ValidationException::withMessages(['related' => 'Select exactly one lead, opportunity or customer.']);
        }
        if (isset($relations['lead_id'])) {
            $this->sales->record($context, 'crm_leads', $relations['lead_id']);
        } elseif (isset($relations['opportunity_id'])) {
            $this->sales->record($context, 'crm_opportunities', $relations['opportunity_id']);
        } else {
            $this->sales->customer($context, $relations['customer_id']);
        }
        $this->access->requireAssignee($context, $data['assigned_user_id']);
        $scheduled = CrmSales::utc($data['scheduled_at']);
        $due = CrmSales::utc($data['due_at']);
        $this->checkTimes($scheduled, $due);
        $ownership = $this->sales->ownership($context);
        $attachment = $file ? SupportingDocuments::store($file, 'crm-activity/'.$ownership['tenant_id'].'/'.Str::uuid()) : null;
        $id = $this->access->records($context, 'crm_activities')->insertGetId([
            ...$ownership, ...$relations, ...Arr::only($data, ['kind', 'subject', 'description', 'direction', 'priority', 'assigned_user_id']),
            'scheduled_at' => $scheduled, 'due_at' => $due, 'attachment' => $attachment, 'status' => 'open', 'updated_at' => now(),
        ]);
        $activity = $this->sales->record($context, 'crm_activities', $id);
        $this->history->add($context, 'activity', $activity, 'created', ['assignee' => $activity->assigned_user_id]);

        return $activity;
    }

    public function change(BusinessDataContext $context, int $id, string $action, array $data): void
    {
        $activity = $this->sales->record($context, 'crm_activities', $id, lock: true);
        abort_unless($activity->status === 'open' && $activity->version === (int) $data['version'], 409,
            'This activity changed or was closed. Reload it before updating.');
        $changes = match ($action) {
            'complete' => ['status' => 'completed', 'completed_at' => now(), 'completed_by' => $context->membership->user_id, 'completion_note' => $data['note']],
            'cancel' => ['status' => 'cancelled'],
            'reschedule' => ['scheduled_at' => CrmSales::utc($data['scheduled_at']), 'due_at' => CrmSales::utc($data['due_at'])],
            'assign' => ['assigned_user_id' => (int) $data['assigned_user_id']],
        };
        if ($action === 'reschedule') {
            $this->checkTimes($changes['scheduled_at'], $changes['due_at']);
        } elseif ($action === 'assign') {
            $this->access->requireAssignee($context, $changes['assigned_user_id']);
        }
        $this->access->records($context, 'crm_activities')->where('id', $id)->update([
            ...$changes, 'version' => $activity->version + 1, 'updated_at' => now(),
        ]);
        $this->history->add($context, 'activity', $activity, $action, [
            ...Arr::only((array) $activity, ['assigned_user_id', 'scheduled_at', 'due_at', 'status']),
            'note' => $data['note'] ?? null, 'updates' => $changes,
        ]);
    }

    private function checkTimes(string $scheduled, string $due): void
    {
        if ($scheduled > $due) {
            throw ValidationException::withMessages(['due_at' => 'The due date must be on or after the scheduled time.']);
        }
    }
}
