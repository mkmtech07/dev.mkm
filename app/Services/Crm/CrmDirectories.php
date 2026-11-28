<?php

namespace App\Services\Crm;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class CrmDirectories
{
    private const SOURCES = ['website' => 'Website inquiry', 'ecommerce' => 'E-commerce inquiry', 'walk_in' => 'Walk-in customer',
        'referral' => 'Referral', 'phone' => 'Phone inquiry', 'social' => 'Social media', 'customer' => 'Existing customer',
        'manual' => 'Manual entry', 'other' => 'Other'];

    private const STAGES = ['New Opportunity' => 10, 'Qualification' => 25, 'Requirement Analysis' => 40,
        'Proposal or Quotation' => 60, 'Negotiation' => 80];

    public function __construct(private readonly CrmAccess $access) {}

    public function initialize(int $tenant): void
    {
        foreach (self::SOURCES as $key => $name) {
            if (! $this->access->business($tenant, 'crm_lead_sources')->where('default_key', $key)->exists()) {
                DB::table('crm_lead_sources')->insert(['tenant_id' => $tenant, 'default_key' => $key, 'name' => $name,
                    'created_at' => now(), 'updated_at' => now()]);
            }
        }
        if (! $this->access->business($tenant, 'crm_pipelines')->where('default_key', 'sales')->exists()) {
            $this->createPipeline($tenant, ['name' => 'Sales Pipeline', 'description' => null], default: true);
        }
    }

    public function createPipeline(int $tenant, array $data, bool $default = false): int
    {
        $id = DB::table('crm_pipelines')->insertGetId(['tenant_id' => $tenant, ...$data, 'default_key' => $default ? 'sales' : null,
            'created_at' => now(), 'updated_at' => now()]);
        $stages = $default ? self::STAGES : ['New Opportunity' => 10];
        foreach ([...$stages, 'Won' => 100, 'Lost' => 0] as $name => $probability) {
            $kind = in_array($name, ['Won', 'Lost'], true) ? strtolower($name) : 'open';
            DB::table('crm_stages')->insert([
                'tenant_id' => $tenant, 'pipeline_id' => $id, 'name' => $name, 'probability' => $probability,
                'position' => $kind === 'open' ? (array_search($name, array_keys($stages), true) + 1) * 10 : ($kind === 'won' ? 10000 : 10001),
                'kind' => $kind, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    public function stages(int $tenant, int $pipeline): Builder
    {
        return $this->access->business($tenant, 'crm_stages')->where('pipeline_id', $pipeline);
    }

    public function firstStage(int $tenant, int $pipeline): stdClass
    {
        $record = $this->access->business($tenant, 'crm_pipelines')->where('active', true)->find($pipeline);
        $stage = $record ? $this->stages($tenant, $pipeline)->where('kind', 'open')->where('active', true)->orderBy('position')->orderBy('id')->first() : null;
        if (! $stage) {
            throw ValidationException::withMessages(['pipeline_id' => 'Select an active sales pipeline.']);
        }

        return $stage;
    }

    public function saveStage(int $tenant, int $pipeline, ?int $id, array $data): void
    {
        $record = $this->access->business($tenant, 'crm_pipelines')->find($pipeline) ?? abort(404);
        $stages = $this->stages($tenant, $record->id);
        $existing = $id ? (clone $stages)->find($id) ?? abort(404) : null;
        $kind = $existing?->kind ?? 'open';
        if ($kind !== 'open') {
            $data = ['name' => $data['name'], 'position' => $existing->position, 'probability' => $existing->probability, 'active' => true];
        } elseif ($data['position'] >= 10000) {
            throw ValidationException::withMessages(['position' => 'Open stages must be ordered before Won and Lost.']);
        } elseif (! $data['active'] && $existing?->active && (
            $this->access->business($tenant, 'crm_opportunities')->where('stage_id', $id)->whereNull('closed_at')->exists()
            || (clone $stages)->where('kind', 'open')->where('active', true)->where('id', '!=', $id)->doesntExist()
        )) {
            throw ValidationException::withMessages(['active' => 'Move open opportunities and keep at least one open stage before retiring a stage.']);
        }
        if ($existing) {
            $stages->where('id', $id)->update([...$data, 'updated_at' => now()]);
        } else {
            $stages->insert(['tenant_id' => $tenant, 'pipeline_id' => $pipeline, ...$data, 'kind' => $kind, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
