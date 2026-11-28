<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PlatformAdministratorGuard;
use Illuminate\Console\Command;

class RevokePlatformAdmin extends Command
{
    protected $signature = 'platform-admin:revoke {email}';

    protected $description = 'Revoke platform administrator access';

    public function handle(PlatformAdministratorGuard $guard): int
    {
        if (PHP_SAPI !== 'cli' || ! $this->input->isInteractive()) {
            $this->error('This command requires an interactive CLI session.');

            return self::FAILURE;
        }
        $email = strtolower(trim((string) $this->argument('email')));
        if (! User::query()->where('email', $email)->where('is_platform_admin', true)->exists()) {
            $this->error('Platform administrator not found.');

            return self::FAILURE;
        }
        if (! $this->confirm("Revoke platform administrator access from {$email}?", false)) {
            $this->warn('Cancelled.');

            return self::FAILURE;
        }
        $result = $guard->synchronized(function () use ($email, $guard): string {
            $user = User::query()->where('email', $email)->where('is_platform_admin', true)->lockForUpdate()->first();
            if (! $user) {
                return 'missing';
            }
            if (! $guard->canRemove($user)) {
                return 'last';
            }
            $user->is_platform_admin = false;
            $user->save();

            return 'revoked';
        });
        if ($result !== 'revoked') {
            $this->error($result === 'last' ? 'Cannot revoke the last platform administrator.' : 'Platform administrator not found.');

            return self::FAILURE;
        }
        $this->info('Platform administrator access revoked.');

        return self::SUCCESS;
    }
}
