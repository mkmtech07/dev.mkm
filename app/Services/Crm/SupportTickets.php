<?php

namespace App\Services\Crm;

use App\Services\Accounting\SupportingDocuments;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SupportTickets
{
    public const STATES = [
        'open' => ['in_progress', 'waiting_customer', 'resolved'],
        'assigned' => ['in_progress', 'waiting_customer', 'resolved'],
        'in_progress' => ['waiting_customer', 'resolved'],
        'waiting_customer' => ['in_progress', 'resolved'],
        'resolved' => ['closed', 'reopened'],
        'closed' => ['reopened'],
        'reopened' => ['in_progress', 'waiting_customer', 'resolved'],
    ];

    public const FINISHED = ['resolved', 'closed'];

    public const DEFAULT_SLAS = ['low' => [1440, 10080], 'normal' => [480, 2880], 'high' => [120, 1440], 'urgent' => [30, 240]];

    public const CATEGORIES = ['general' => 'General inquiry', 'product' => 'Product inquiry', 'order' => 'Order issue',
        'delivery' => 'Delivery issue', 'payment' => 'Payment issue', 'return' => 'Return or refund inquiry',
        'complaint' => 'Product complaint', 'technical' => 'Technical support', 'other' => 'Other'];

    public function __construct(private readonly CrmAccess $crm, private readonly CrmReminders $reminders) {}

    public static function label(string $status): string
    {
        return $status === 'waiting_customer' ? 'Waiting for Customer' : ucwords(str_replace('_', ' ', $status));
    }

    public function initialize(int $tenant): void
    {
        if ($this->crm->business($tenant, 'crm_support_settings')->exists()) {
            return;
        }
        DB::table('crm_support_settings')->insert(['tenant_id' => $tenant, 'created_at' => now(), 'updated_at' => now()]);
        foreach (self::DEFAULT_SLAS as $priority => [$response, $resolution]) {
            DB::table('crm_support_slas')->insert(['tenant_id' => $tenant, 'priority' => $priority,
                'response_minutes' => $response, 'resolution_minutes' => $resolution]);
        }
        foreach (self::CATEGORIES as $key => $name) {
            DB::table('crm_support_categories')->insert(['tenant_id' => $tenant, 'name' => $name, 'default_key' => $key,
                'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function create(stdClass $settings, int $branch, array $data, ?int $actor, ?int $identity, Closure $upload, ?string $digest): int
    {
        $tenant = $settings->tenant_id;
        $fields = [
            'tenant_id' => $tenant, 'branch_id' => $branch, 'created_by' => $actor, 'identity_id' => $identity,
            'category_id' => (int) $data['category_id'], 'customer_id' => $data['customer_id'] ?? null,
            'order_id' => $data['order_id'] ?? null, 'invoice_id' => $data['invoice_id'] ?? null,
            'subject' => $data['subject'], 'request_key' => strtolower($data['request_key']),
        ];
        // Customer linkage, default priority and default assignment may change between request attempts.
        $fingerprint = $fields;
        if ($identity && ! $actor) {
            unset($fingerprint['customer_id']);
        }
        $hash = hash('sha256', json_encode([$fingerprint, $data['description'], $data['priority'] ?? null,
            isset($data['assigned_user_id']) ? (int) $data['assigned_user_id'] : null, $digest], JSON_THROW_ON_ERROR));
        $existing = $this->crm->business($tenant, 'crm_support_tickets')->where('request_key', $fields['request_key'])->first();
        if ($existing) {
            abort_unless(hash_equals($existing->request_hash, $hash), 409, 'This request key was already used.');

            return $existing->id;
        }

        $category = $this->crm->business($tenant, 'crm_support_categories')->where('active', true)->find($fields['category_id']);
        if (! $category) {
            throw ValidationException::withMessages(['category_id' => 'Choose an active support category.']);
        }
        $priority = $data['priority'] ?? $settings->priority;
        $sla = $this->crm->business($tenant, 'crm_support_slas')->where('priority', $priority)->first();
        $assignee = isset($data['assigned_user_id']) ? (int) $data['assigned_user_id'] : $this->eligible($tenant, $branch, $settings->default_user_id);
        $this->checkUser($tenant, $branch, $assignee);
        $now = now();
        $id = DB::table('crm_support_tickets')->insertGetId([...$fields, 'request_hash' => $hash,
            'reference' => 'SUP-'.strtoupper(Str::random(20)), 'priority' => $priority, 'assigned_user_id' => $assignee,
            'status' => $assignee ? 'assigned' : 'open', 'response_due_at' => $now->copy()->addMinutes($sla->response_minutes),
            'resolution_due_at' => $now->copy()->addMinutes($sla->resolution_minutes), 'created_at' => $now, 'updated_at' => $now]);
        $ticket = $this->crm->business($tenant, 'crm_support_tickets')->find($id);
        $this->addMessage($ticket, 'opening', $data['description'], $upload($tenant), $actor, $identity);
        $this->event($ticket, 'created', $actor, ['assigned_user_id' => $assignee]);
        if ($assignee) {
            $this->notify($ticket, $assignee, 'support_assigned', '1', $actor);
        }

        return $id;
    }

    public function messages(stdClass $ticket, bool $public = false): Builder
    {
        return $this->crm->business($ticket->tenant_id, 'crm_support_messages')->where('ticket_id', $ticket->id)
            ->when($public, fn (Builder $rows) => $rows->whereIn('kind', ['opening', 'customer', 'public']));
    }

    public function reply(stdClass $ticket, string $kind, string $body, Closure $upload, ?int $actor, ?int $identity = null): void
    {
        abort_if(in_array($ticket->status, self::FINISHED, true), 409, 'This ticket must be reopened before additional replies.');
        $now = now();
        $fields = ['updated_at' => $now];
        if ($kind === 'public' && ! $ticket->first_response_at) {
            $fields['first_response_at'] = $now;
            $this->event($ticket, 'first_response', $actor, ['met_deadline' => $now->toDateTimeString() <= $ticket->response_due_at]);
        }
        if ($kind === 'customer' && $ticket->status === 'waiting_customer') {
            $fields['status'] = 'in_progress';
            $fields['version'] = $ticket->version + 1;
            $this->event($ticket, 'in_progress', null, ['from' => $ticket->status, 'reason' => 'customer_reply']);
        }
        $this->addMessage($ticket, $kind, $body, $upload($ticket->tenant_id), $actor, $identity);
        $this->update($ticket, $fields);
    }

    public function change(stdClass $ticket, string $action, array $data, int $actor, bool $active, stdClass $settings): void
    {
        abort_unless((int) $ticket->version === (int) $data['version'], 409, 'Reload the ticket before applying this change.');
        $fields = [];
        $details = [];
        $event = $action;
        $now = now();
        if ($action === 'status') {
            $next = $data['status'];
            if (! in_array($next, self::STATES[$ticket->status], true)) {
                throw ValidationException::withMessages(['status' => 'This ticket transition is unavailable.']);
            }
            abort_unless($active || in_array($next, ['in_progress', 'waiting_customer', 'resolved', 'closed'], true), 403);
            $event = $next;
            $details = ['from' => $ticket->status, 'reason' => $data['reason'] ?? null];
            $fields['status'] = $next;
            if ($next === 'resolved') {
                $fields['resolved_at'] = $now;
                $details['met_deadline'] = $now->toDateTimeString() <= $ticket->resolution_due_at;
                $details['resolved_at'] = $now->toDateTimeString();
            } elseif ($next === 'closed') {
                $fields['closed_at'] = $now;
            } elseif ($next === 'reopened') {
                $fields += ['closed_at' => null, 'resolved_at' => null];
            }
        } else {
            abort_if(in_array($ticket->status, self::FINISHED, true), 409);
            if ($action === 'assign') {
                $assignee = isset($data['assigned_user_id']) ? (int) $data['assigned_user_id'] : null;
                $this->checkUser($ticket->tenant_id, $ticket->branch_id, $assignee);
                if ($assignee === $ticket->assigned_user_id) {
                    return;
                }
                $fields = ['assigned_user_id' => $assignee];
                if (in_array($ticket->status, ['open', 'assigned'], true)) {
                    $fields['status'] = $assignee ? 'assigned' : 'open';
                }
                $details = ['from' => $ticket->assigned_user_id, 'to' => $assignee];
                if ($assignee && $active) {
                    $this->notify($ticket, $assignee, 'support_assigned', (string) ($ticket->version + 1), $actor);
                }
            } elseif ($action === 'priority') {
                abort_unless($active, 403);
                if ($ticket->priority === $data['priority']) {
                    return;
                }
                $fields['priority'] = $data['priority'];
                $details = ['from' => $ticket->priority, 'to' => $data['priority']];
            } else {
                abort_unless($active, 403);
                $recipient = $this->eligible($ticket->tenant_id, $ticket->branch_id, $settings->escalation_user_id);
                if (! $recipient) {
                    throw ValidationException::withMessages(['reason' => 'Configure an escalation recipient with access to this branch.']);
                }
                $details = ['recipient' => $recipient, 'reason' => $data['reason']];
                $this->notify($ticket, $recipient, 'support_escalated', 'manual-'.($ticket->version + 1), $actor);
            }
        }
        $this->update($ticket, [...$fields, 'version' => $ticket->version + 1, 'updated_at' => $now]);
        $this->event($ticket, $event, $actor, $details);
    }

    public function eligible(int $tenant, int $branch, ?int $id): ?int
    {
        return $id && $this->crm->assignees($tenant, $branch)->where('member.user_id', $id)->exists() ? $id : null;
    }

    public function notify(stdClass $ticket, int $user, string $kind, string $occurrence, ?int $actor = null): int
    {
        return $this->reminders->add((object) [...(array) $ticket, 'assigned_user_id' => $user], 'ticket', $kind, $occurrence, $actor);
    }

    public function event(stdClass $ticket, string $action, ?int $actor, array $details = [], ?string $threshold = null): void
    {
        DB::table('crm_support_events')->insert(['tenant_id' => $ticket->tenant_id, 'ticket_id' => $ticket->id,
            'action' => $action, 'actor_id' => $actor, 'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'threshold' => $threshold, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function withUpload(?UploadedFile $file, Closure $write): mixed
    {
        $directory = (string) Str::uuid();
        $path = null;
        $upload = function (int $tenant) use ($file, $directory, &$path): ?string {
            return $file ? $path ??= SupportingDocuments::store($file, 'crm-support/'.$tenant.'/'.$directory) : null;
        };
        try {
            return $write($upload, $file ? hash_file('sha256', $file->getRealPath()) : null);
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    public function download(stdClass $ticket, int $message, bool $public = false): StreamedResponse
    {
        $path = $this->messages($ticket, $public)->where('id', $message)->value('attachment');
        $directory = $path ? dirname($path) : '';
        abort_unless(preg_match('~\Acrm-support/'.$ticket->tenant_id.'/[a-f0-9-]{36}\z~', $directory) === 1, 404);

        return SupportingDocuments::download($path, $directory, $ticket->reference.'-'.$message);
    }

    private function checkUser(int $tenant, int $branch, ?int $id): void
    {
        if ($id && ! $this->eligible($tenant, $branch, $id)) {
            throw ValidationException::withMessages(['assigned_user_id' => 'Choose an active support user with access to this branch.']);
        }
    }

    private function addMessage(stdClass $ticket, string $kind, string $body, ?string $attachment, ?int $actor, ?int $identity): void
    {
        DB::table('crm_support_messages')->insert(['tenant_id' => $ticket->tenant_id, 'ticket_id' => $ticket->id, 'kind' => $kind,
            'body' => $body, 'staff_id' => $actor, 'identity_id' => $identity, 'attachment' => $attachment, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function update(stdClass $ticket, array $fields): void
    {
        $this->crm->business($ticket->tenant_id, 'crm_support_tickets')->where('id', $ticket->id)->update($fields);
    }
}
