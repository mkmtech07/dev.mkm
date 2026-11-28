<?php

namespace App\Services\Payroll;

use App\Services\BusinessDataContext;
use App\Services\Hr\HrAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalaryConfiguration
{
    public const CATEGORIES = [
        'basic' => 'earning', 'hra' => 'earning', 'da' => 'earning', 'conveyance' => 'earning',
        'special' => 'earning', 'overtime' => 'earning', 'bonus' => 'earning', 'commission' => 'earning',
        'other_earning' => 'earning', 'other_deduction' => 'deduction', 'epf_employee' => 'deduction',
        'esi_employee' => 'deduction', 'professional_tax' => 'deduction', 'tds' => 'deduction',
        'other_statutory' => 'deduction', 'epf_employer' => 'employer', 'esi_employer' => 'employer',
        'other_employer' => 'employer',
    ];

    public const STATUTORY = ['epf_employee', 'esi_employee', 'professional_tax', 'tds', 'other_statutory', 'epf_employer', 'esi_employer'];

    public const REVIEWED = ['bonus', 'other_deduction'];

    public function __construct(private readonly PayrollAccess $access, private readonly HrAccess $hr) {}

    public function settings(BusinessDataContext $context): object
    {
        return $this->access->business($context, 'payroll_settings')->first()
            ?? (object) ['proration' => 'calendar', 'separate_approval' => true, 'allow_upi' => false];
    }

    public function saveSettings(BusinessDataContext $context, array $values): void
    {
        DB::table('payroll_settings')->upsert([[
            'tenant_id' => $context->tenant()->id, ...$values, 'created_at' => now(), 'updated_at' => now(),
        ]], ['tenant_id'], [...array_keys($values), 'updated_at']);
        $this->access->audit($context, 'settings', $context->tenant()->id, 'saved', $values);
    }

    public function component(BusinessDataContext $context, array $data, ?int $id = null): int
    {
        $records = $this->access->business($context, 'payroll_components');
        $old = $id ? ((clone $records)->find($id) ?? abort(404)) : null;
        $code = strtoupper($data['code']);
        $this->require(! in_array($code, ['UNPAID_LEAVE', 'LOAN_RECOVERY', 'ADVANCE_RECOVERY'], true), 'code', 'This code is reserved for payroll calculation.');
        $this->require(! (clone $records)->where('code', $code)->when($id, fn ($query) => $query->where('id', '!=', $id))->exists(),
            'code', 'The component code is already in use.');
        $this->require(! $old || ($old->code === $code && $old->category === $data['category']),
            'category', 'A component retains its original code and category.');
        $this->require(! $old || ! array_key_exists('effective_on', $data) || $data['effective_on'] === $old->effective_on,
            'effective_on', 'A component retains its original effective date.');
        if (! in_array($data['category'], ['other_earning', 'other_deduction', 'other_statutory', 'other_employer'], true)) {
            $this->require(! (clone $records)->where('category', $data['category'])->when($id, fn ($query) => $query->where('id', '!=', $id))->exists(),
                'category', 'This category already has a component.');
        }
        $values = [...$data, 'code' => $code, 'kind' => self::CATEGORIES[$data['category']]];
        if ($id) {
            $records->where('id', $id)->update([...$values, 'updated_at' => now()]);
        } else {
            $id = $this->access->insert($context, 'payroll_components', $values);
        }
        $this->access->audit($context, 'component', $id, 'saved', $values);

        return $id;
    }

    public function structure(BusinessDataContext $context, array $data): int
    {
        $components = $this->access->business($context, 'payroll_components')->where('active', true)
            ->whereIn('id', array_column($data['lines'], 'component_id'))->get()->keyBy('id');
        $this->require($components->count() === count($data['lines']), 'lines', 'Select distinct active components.');
        $this->require($components->contains('category', 'basic'), 'lines', 'A salary structure requires basic salary.');
        $this->require(! $components->contains(fn ($component) => $component->effective_on && $component->effective_on > $data['effective_on']),
            'effective_on', 'The template must start on or after its component effective dates.');
        $this->require(! $this->access->business($context, 'payroll_structures')->where('name', $data['name'])
            ->where('effective_on', $data['effective_on'])->exists(), 'effective_on', 'This template revision already exists.');
        $id = $this->access->insert($context, 'payroll_structures', [
            'name' => $data['name'], 'effective_on' => $data['effective_on'], 'actor_id' => $context->membership->user_id,
        ]);
        foreach ($data['lines'] as $index => $line) {
            $component = $components[$line['component_id']];
            $valid = match (true) {
                $component->category === 'basic' => $line['basis'] === 'fixed',
                $component->category === 'overtime' => $line['basis'] === 'hourly',
                in_array($component->category, ['commission', 'bonus', ...self::STATUTORY], true) => false,
                default => in_array($line['basis'], ['fixed', 'basic'], true)
                    || ($line['basis'] === 'gross' && $component->kind !== 'earning'),
            };
            $this->require($valid, "lines.$index.basis", 'Choose a supported, non-circular basis for this component.');
            $this->require(! in_array($line['basis'], ['basic', 'gross'], true) || $line['value'] <= 10000,
                "lines.$index.value", 'Enter a rate from 0 to 10,000 basis points.');
            $this->access->insert($context, 'payroll_structure_lines', [...$line, 'structure_id' => $id]);
        }
        $this->access->audit($context, 'structure', $id, 'created');

        return $id;
    }

    public function structureState(BusinessDataContext $context, int $id, bool $active): void
    {
        $rows = $this->access->business($context, 'payroll_structures')->where('id', $id);
        abort_unless((clone $rows)->exists(), 404);
        $rows->update(['active' => $active, 'updated_at' => now()]);
        $this->access->audit($context, 'structure', $id, 'state', ['active' => $active]);
    }

    public function assign(BusinessDataContext $context, array $data): int
    {
        $employee = $this->hr->employee($context, $data['employee_id']);
        $structure = $this->access->business($context, 'payroll_structures')->where('active', true)->find($data['structure_id']) ?? abort(404);
        $retired = $this->access->business($context, 'payroll_structure_lines')->where('structure_id', $structure->id)
            ->join('payroll_components as component', 'component.id', '=', 'payroll_structure_lines.component_id')
            ->where('component.active', false)->exists();
        $this->require(! $retired, 'structure_id', 'Create a new template revision before assigning a template with retired components.');
        $latest = $this->access->business($context, 'payroll_assignments')->where('employee_id', $employee->id)->max('effective_on');
        $this->require($data['effective_on'] >= max($employee->joined_on, $structure->effective_on)
            && (! $latest || $data['effective_on'] > $latest), 'effective_on', 'Use a date in employment and after the preceding salary assignment.');
        $id = $this->access->insert($context, 'payroll_assignments', [...$data, 'actor_id' => $context->membership->user_id]);
        $this->access->audit($context, 'assignment', $id, 'assigned');

        return $id;
    }

    public function statutoryRule(BusinessDataContext $context, array $data): int
    {
        $this->hr->employee($context, $data['employee_id']);
        $this->access->business($context, 'payroll_components')->whereIn('category', self::STATUTORY)
            ->where('active', true)->find($data['component_id']) ?? abort(404);
        $latest = $this->access->business($context, 'payroll_statutory_rules')->where('employee_id', $data['employee_id'])
            ->where('component_id', $data['component_id'])->max('effective_on');
        $this->require(! $latest || $data['effective_on'] > $latest, 'effective_on', 'Add an eligibility revision after the previous effective date.');
        $id = $this->access->insert($context, 'payroll_statutory_rules', [...$data, 'actor_id' => $context->membership->user_id]);
        $this->access->audit($context, 'statutory_rule', $id, 'configured');

        return $id;
    }

    private function require(bool $valid, string $field, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
