<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GrantPlatformAdmin extends Command
{
    protected $signature = 'platform-admin:grant {email} {--force : Skip confirmation for controlled automation}';

    protected $description = 'Grant an existing user platform administrator access';

    public function handle(): int
    {
        if (PHP_SAPI !== 'cli' || (! $this->option('force') && ! $this->input->isInteractive())) {
            $this->error('Use an interactive CLI session or explicitly supply --force.');

            return self::FAILURE;
        }
        $email = strtolower(trim((string) $this->argument('email')));
        if (! User::query()->where('email', $email)->exists()) {
            $this->error('User not found.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm("Grant platform administrator access to {$email}?", false)) {
            $this->warn('Cancelled.');

            return self::FAILURE;
        }
        $granted = DB::transaction(function () use ($email): bool {
            DB::table('platform_admin_lock')->where('id', 1)->lockForUpdate()->firstOrFail();
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            if (! $user) {
                return false;
            }
            $user->is_platform_admin = true;
            $user->save();

            return true;
        });
        if (! $granted) {
            $this->error('User not found.');

            return self::FAILURE;
        }
        $this->info('Platform administrator access granted.');

        return self::SUCCESS;
    }
}
