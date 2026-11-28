<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreatePlatformAdmin extends Command
{
    protected $signature = 'platform-admin:create';

    protected $description = 'Create the first platform administrator interactively';

    public function handle(): int
    {
        if (PHP_SAPI !== 'cli' || ! $this->input->isInteractive()) {
            $this->error('This command requires an interactive CLI session.');

            return self::FAILURE;
        }

        if (User::query()->where('is_platform_admin', true)->exists()) {
            $this->error('A platform administrator already exists.');

            return self::FAILURE;
        }

        $data = [
            'name' => trim((string) $this->ask('Name')),
            'email' => strtolower(trim((string) $this->ask('Email'))),
            'password' => $this->secret('Password', false),
            'password_confirmation' => $this->secret('Confirm password', false),
        ];
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $hash = Hash::make($data['password']);
        unset($data['password'], $data['password_confirmation']);
        $created = DB::transaction(function () use ($data, $hash): bool {
            DB::table('platform_admin_lock')->where('id', 1)->lockForUpdate()->firstOrFail();
            if (User::query()->where('is_platform_admin', true)->exists()) {
                return false;
            }
            $user = new User;
            $user->forceFill(['name' => $data['name'], 'email' => $data['email'], 'password' => $hash, 'is_platform_admin' => true]);
            $user->save();

            return true;
        });

        if (! $created) {
            $this->error('A platform administrator already exists.');

            return self::FAILURE;
        }

        $this->info('Platform administrator created.');

        return self::SUCCESS;
    }
}
