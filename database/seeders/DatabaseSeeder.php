<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);
        $this->call(CustomErrorPageSeeder::class);
        $this->call(EmailTemplateSeeder::class);
        $this->call(ServicePackageSeeder::class);
        $this->call(FollowUpMessageTemplateSeeder::class);
        $this->call(SalesPagesSeeder::class);
    }
}
