<?php

namespace App\Console\Commands;

use App\Models\DemoSetupLog;
use App\Services\DemoContentService;
use Illuminate\Console\Command;

class SeedDemoContentCommand extends Command
{
    protected $signature = 'cms:seed-demo
        {--type=business : Demo type: business, software, restaurant, clinic, school, or portfolio}
        {--tenant= : Target tenant id or slug}
        {--mode=append : append or replace}
        {--module=* : Optional module key to seed, repeatable}
        {--force : Required for replace mode}';

    protected $description = 'Seed safe public demo website content for client presentations.';

    public function handle(DemoContentService $demoContent): int
    {
        $type = (string) $this->option('type');
        $tenant = $this->option('tenant');
        $mode = (string) $this->option('mode');
        $modules = (array) $this->option('module');

        if (! in_array($mode, DemoSetupLog::MODES, true)) {
            $this->error('Invalid mode. Use append or replace.');

            return self::FAILURE;
        }

        if ($mode === DemoSetupLog::MODE_REPLACE && ! $this->option('force')) {
            $this->error('Replace mode can remove selected public content and requires --force.');

            return self::FAILURE;
        }

        if (! array_key_exists($type, $demoContent->getDemoTypes())) {
            $this->error('Invalid demo type. Available types: '.implode(', ', array_keys($demoContent->getDemoTypes())).'.');

            return self::FAILURE;
        }

        $this->info("Running {$type} demo setup in {$mode} mode...");

        $log = $demoContent->setupDemo($type, is_string($tenant) && $tenant !== '' ? $tenant : null, $mode, $modules);

        if ($log->status === DemoSetupLog::STATUS_COMPLETED) {
            $this->info($log->message ?: 'Demo setup completed.');
        } else {
            $this->error($log->message ?: 'Demo setup failed.');
        }

        $this->line('Log ID: '.$log->id);
        $this->line('Tenant: '.($log->targetTenant?->name ?: 'Default / Global'));
        $this->line('Modules: '.implode(', ', $log->selected_modules ?: []));

        foreach (($log->seeded_counts ?: []) as $module => $counts) {
            $tableCounts = collect($counts)
                ->map(fn ($count, $table) => "{$table}: {$count}")
                ->implode(', ');
            $this->line(" - {$module}: {$tableCounts}");
        }

        if ($log->skipped_modules) {
            $this->warn('Skipped:');
            foreach ($log->skipped_modules as $module => $message) {
                $this->line(" - {$module}: {$message}");
            }
        }

        return $log->status === DemoSetupLog::STATUS_COMPLETED ? self::SUCCESS : self::FAILURE;
    }
}
