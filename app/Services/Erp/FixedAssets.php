<?php

namespace App\Services\Erp;

use App\Services\Accounting\AccountingAccess;
use App\Services\Accounting\Journals;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use stdClass;

final class FixedAssets
{
    public const CONDITIONS = ['new', 'good', 'fair', 'poor', 'unusable'];

    public const STATES = [
        'active' => ['maintenance', 'inactive', 'disposed'],
        'maintenance' => ['active', 'inactive', 'disposed'],
        'inactive' => ['active', 'maintenance', 'disposed'],
        'disposed' => [],
    ];

    public function __construct(
        private readonly OperationsAccess $access,
        private readonly EnterpriseAccess $enterprise,
        private readonly EnterpriseSettings $settings,
        private readonly PostedCosts $costs,
        private readonly AccountingAccess $accounting,
        private readonly Journals $journals,
    ) {}

    public function records(BusinessDataContext $context): Builder
    {
        abort_unless($this->access->allows($context, 'enterprise'), 403);

        return $this->access->records($context, 'erp_assets');
    }

    public function asset(BusinessDataContext $context, int $id): stdClass
    {
        return $this->records($context)->find($id) ?? abort(404);
    }

    public function category(BusinessDataContext $context, string $name): void
    {
        abort_unless($this->access->allows($context, 'operate'), 403);
        $data = validator(['name' => $name], [
            'name' => ['required', 'string', 'max:150', Rule::unique('erp_asset_categories')->where('tenant_id', $context->tenant()->id)],
        ])->validate();
        $this->access->saveNew($context, 'erp_asset_categories', $data);
    }

    public function register(BusinessDataContext $context, array $input): int
    {
        abort_unless($this->access->allows($context, 'finance'), 403);
        $branch = $context->requireBranch()->id;
        $prefs = $this->settings->get($context);
        $data = validator([...$input, 'life_months' => $input['life_months'] ?? $prefs['asset_life_months']], [
            'code' => ['nullable', 'alpha_dash:ascii', 'max:40', Rule::unique('erp_assets')->where('tenant_id', $context->tenant()->id)],
            'name' => 'required|string|max:150', 'description' => 'nullable|string|max:5000', 'category_id' => 'required|integer|min:1',
            'location' => 'required|string|max:150', 'serial_number' => 'nullable|string|max:100',
            'acquired_on' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:'.today(Gst::TIMEZONE)->toDateString(),
            'warranty_until' => 'nullable|date_format:Y-m-d|after_or_equal:acquired_on',
            'maintenance_on' => 'nullable|date_format:Y-m-d|after_or_equal:acquired_on',
            'condition' => ['required', Rule::in(self::CONDITIONS)], 'cost_minor' => 'required|integer|between:0,999999999999',
            'residual_minor' => 'required|integer|min:0|lte:cost_minor', 'life_months' => 'required|integer|between:1,600',
            'depreciates_on' => 'required|date_format:Y-m-d|after_or_equal:acquired_on|before:9900-01-01',
            'employee_id' => 'nullable|integer|min:1', 'supplier_id' => 'nullable|integer|min:1',
            'purchase_invoice_id' => 'nullable|integer|min:1', 'acquisition_journal_id' => 'nullable|integer|min:1',
        ])->validate();
        abort_unless($this->access->business($context, 'erp_asset_categories')->find($data['category_id']), 404);
        $sources = $this->enterprise->sources($context);
        $this->employee($context, $sources, $data['employee_id'] ?? null, $branch);
        if ($supplier = $data['supplier_id'] ?? null) {
            abort_unless($sources['purchases'] && $this->access->business($context, 'purchase_suppliers')->find($supplier), 404);
        }
        if ($invoice = $data['purchase_invoice_id'] ?? null) {
            abort_unless($sources['purchase_costs'] && $this->access->records($context, 'purchase_invoices')->where('branch_id', $branch)
                ->when($supplier ?? null, fn (Builder $rows) => $rows->where('supplier_id', $supplier))->find($invoice), 404);
        }
        if ($journal = $data['acquisition_journal_id'] ?? null) {
            abort_unless($sources['accounting'] && $this->costs->journals($context)->where('accounting_journals.branch_id', $branch)
                ->where('accounting_journals.id', $journal)
                ->join('accounting_lines as line', 'line.journal_id', '=', 'accounting_journals.id')
                ->join('accounting_accounts as account', 'account.id', '=', 'line.account_id')
                ->where('account.classification', 'asset')->where('account.subtype', 'fixed')->where('line.amount_minor', '>', 0)->exists(), 404);
        }
        $id = $this->access->saveNew($context, 'erp_assets', [
            ...$data, 'branch_id' => $branch, 'code' => $data['code'] ?? $this->settings->code($context, 'erp_assets', $prefs['asset_prefix']),
        ]);
        $this->event($context, $id, 'acquired', $data['acquired_on'], ['branch_id' => $branch, 'location' => $data['location']]);

        return $id;
    }

    public function change(BusinessDataContext $context, stdClass $asset, string $action, array $input): void
    {
        abort_unless($this->access->allows($context, 'operate') || $this->access->allows($context, 'finance'), 403);
        abort_if($asset->status === 'disposed', 409);
        $events = $this->access->business($context, 'erp_asset_events')->where('asset_id', $asset->id);
        $latest = $events->max('event_on') ?? $asset->acquired_on;
        $base = [
            'event_on' => 'required|date_format:Y-m-d|after_or_equal:'.$latest.'|before_or_equal:'.today(Gst::TIMEZONE)->toDateString(),
            'reason' => 'required|string|max:500',
        ];
        $rules = match ($action) {
            'transfer' => ['branch_id' => 'required|integer|min:1', 'location' => 'required|string|max:150'],
            'assignment' => ['employee_id' => 'nullable|integer|min:1'],
            'condition' => ['condition' => ['required', Rule::in(self::CONDITIONS)]],
            'status' => ['status' => 'required|in:active,maintenance,inactive'],
            'maintenance' => ['maintenance_on' => 'nullable|date_format:Y-m-d|after_or_equal:event_on'],
            'warranty' => ['warranty_until' => 'nullable|date_format:Y-m-d|after_or_equal:'.$asset->acquired_on],
            'disposal' => ['proceeds_minor' => 'required|integer|between:0,999999999999'],
            default => abort(404),
        };
        $data = validator($input, [...$base, ...$rules])->validate();
        $on = $data['event_on'];
        $reviewedThrough = $this->access->business($context, 'erp_depreciation_periods')->where('asset_id', $asset->id)->max('period_on');
        if (in_array($action, ['disposal', 'transfer'], true) && $reviewedThrough) {
            $this->access->ensure($on > Carbon::parse($reviewedThrough)->endOfMonth()->toDateString(), 'event_on',
                'Use a date after the last reviewed depreciation month.');
        }
        $changes = match ($action) {
            'transfer' => $this->transfer($context, $asset, $data),
            'assignment' => $this->employee($context, $this->enterprise->sources($context), $data['employee_id'] ?? null, $asset->branch_id),
            'condition' => ['condition' => $data['condition']],
            'status' => $this->status($asset, $data['status']),
            'maintenance' => ['maintenance_on' => $data['maintenance_on'] ?? null],
            'warranty' => ['warranty_until' => $data['warranty_until'] ?? null],
            'disposal' => $this->dispose($context, $asset, $data),
        };
        $previous = array_intersect_key((array) $asset, $changes);
        unset($previous['employee_id']);
        $details = array_diff_key($changes, ['employee_id' => true]);
        $this->records($context)->where('id', $asset->id)->update([...$changes, 'updated_at' => now()]);
        $this->event($context, $asset->id, $action, $on, ['before' => $previous, 'after' => $details, 'reason' => $data['reason']]);
        if (array_key_exists('employee_id', $changes)) {
            $this->access->audit($context, 'asset_assignment', $asset->id, $action, [
                'previous_employee_id' => $asset->employee_id, 'employee_id' => $changes['employee_id'],
            ]);
        }
    }

    public function schedule(stdClass $asset, string $through): array
    {
        $month = Carbon::parse($asset->depreciates_on);
        if ($month->day > 1) {
            $month->startOfMonth()->addMonth();
        }
        $available = (int) $asset->cost_minor - (int) $asset->residual_minor;
        $life = (int) $asset->life_months;
        $base = intdiv($available, $life);
        $remaining = $available % $life;
        $accumulated = 0;
        $rows = [];
        for ($i = 0; $i < $life; $i++, $month->addMonth()) {
            $end = $month->copy()->endOfMonth()->toDateString();
            if ($end > $through || ($asset->disposed_on && $end >= $asset->disposed_on)) {
                break;
            }
            $amount = $base + (int) ($i < $remaining);
            $accumulated += $amount;
            $rows[$month->toDateString()] = [
                'amount_minor' => $amount, 'accumulated_minor' => $accumulated,
                'book_minor' => (int) $asset->cost_minor - $accumulated,
            ];
        }

        return $rows;
    }

    public function review(BusinessDataContext $context, stdClass $asset, string $month): int
    {
        abort_unless($this->access->allows($context, 'finance'), 403);
        $amount = $this->schedule($asset, today(Gst::TIMEZONE)->subDay()->toDateString())[$month]['amount_minor'] ?? null;
        $this->access->ensure($amount !== null && $amount > 0, 'period_on', 'Choose a completed depreciation month with a nonzero charge.');
        $rows = $this->access->business($context, 'erp_depreciation_periods')->where('asset_id', $asset->id)->where('period_on', $month);
        if ($id = $rows->value('id')) {
            return (int) $id;
        }
        $branch = $this->branchAt($context, $asset, Carbon::parse($month)->endOfMonth()->toDateString());
        abort_unless(! $context->branch || $context->branch->id === $branch, 403, 'The depreciation month belongs to a different branch.');
        $id = $this->access->saveNew($context, 'erp_depreciation_periods', [
            'asset_id' => $asset->id, 'branch_id' => $branch, 'period_on' => $month, 'amount_minor' => $amount,
            'reviewed_by' => $context->membership->user_id,
        ]);
        $this->access->audit($context, 'asset', $asset->id, 'depreciation_reviewed', ['period_id' => $id]);

        return $id;
    }

    public function post(BusinessDataContext $context, int $periodId, int $expenseId, int $accumulatedId): int
    {
        abort_unless($this->access->allows($context, 'finance') && $this->accounting->allows($context, 'post'), 403);
        $rows = $this->access->records($context, 'erp_depreciation_periods');
        $period = (clone $rows)->find($periodId) ?? abort(404);
        if ($period->journal_id) {
            return (int) $period->journal_id;
        }
        abort_if((int) $period->reviewed_by === $context->membership->user_id, 409, 'A different operator must post the reviewed depreciation.');
        $accounts = $this->access->business($context, 'accounting_accounts')->whereIn('id', [$expenseId, $accumulatedId])
            ->where('active', true)->where('postable', true)->where('controlled', false)
            ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $period->branch_id))->get()->keyBy('id');
        $this->access->ensure($accounts->get($expenseId)?->classification === 'expense'
            && $accounts->get($accumulatedId)?->classification === 'asset'
            && $accounts->get($accumulatedId)?->subtype === 'accumulated_depreciation',
            'expense_account_id', 'Select a depreciation expense account and a fixed-asset accumulated depreciation account.');
        $amount = (int) $period->amount_minor;
        $actor = $context->membership->user_id;
        $journal = $this->journals->source(
            $context->tenant()->id, $period->branch_id, $actor, Carbon::parse($period->period_on)->endOfMonth()->toDateString(),
            'erp_depreciation', $periodId, 'Fixed asset depreciation', [
                $this->journals->line($expenseId, $amount), $this->journals->line($accumulatedId, -$amount),
            ],
        );
        $rows->where('id', $periodId)->update(['journal_id' => $journal, 'posted_at' => now(), 'updated_at' => now()]);
        $this->access->audit($context, 'asset', $period->asset_id, 'depreciation_posted', ['period_id' => $periodId, 'journal_id' => $journal]);

        return $journal;
    }

    private function employee(BusinessDataContext $context, array $sources, ?int $employee, int $branch): array
    {
        if ($employee) {
            abort_unless($sources['hr'] && $this->access->business($context, 'hr_employees')->where('branch_id', $branch)
                ->where('status', 'active')->find($employee), 404);
        }

        return ['employee_id' => $employee];
    }

    private function transfer(BusinessDataContext $context, stdClass $asset, array $data): array
    {
        $branch = (int) $data['branch_id'];
        abort_unless($context->membership->hasBusinessWideAccess() || $branch === (int) $asset->branch_id, 403);
        abort_unless($context->tenant()->branches()->active()->find($branch), 404);

        return [
            'branch_id' => $branch, 'location' => $data['location'],
            'employee_id' => $branch === (int) $asset->branch_id ? $asset->employee_id : null,
        ];
    }

    private function status(stdClass $asset, string $status): array
    {
        abort_unless(in_array($status, self::STATES[$asset->status], true), 409);

        return ['status' => $status];
    }

    private function dispose(BusinessDataContext $context, stdClass $asset, array $data): array
    {
        abort_unless($this->access->allows($context, 'finance'), 403);
        $schedule = $this->schedule($asset, Carbon::parse($data['event_on'])->subDay()->toDateString());
        $last = end($schedule);

        return [
            'status' => 'disposed', 'disposed_on' => $data['event_on'], 'proceeds_minor' => $data['proceeds_minor'],
            'disposal_book_minor' => $last ? $last['book_minor'] : $asset->cost_minor,
        ];
    }

    private function event(BusinessDataContext $context, int $id, string $action, string $date, array $details): void
    {
        $this->access->saveNew($context, 'erp_asset_events', [
            'asset_id' => $id, 'action' => $action, 'event_on' => $date, 'actor_id' => $context->membership->user_id,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
        ]);
    }

    private function branchAt(BusinessDataContext $context, stdClass $asset, string $date): int
    {
        $event = $this->access->business($context, 'erp_asset_events')->where('asset_id', $asset->id)
            ->whereIn('action', ['acquired', 'transfer'])->where('event_on', '<=', $date)->orderByDesc('event_on')->orderByDesc('id')->first();
        $data = $event ? json_decode($event->details, true, flags: JSON_THROW_ON_ERROR) : [];

        return (int) ($data['after']['branch_id'] ?? $data['branch_id'] ?? $asset->branch_id);
    }
}
