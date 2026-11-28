<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        // Retained for compatibility; administrator provisioning is CLI-only.
        $this->call(RolePermissionSeeder::class);
    }
}
