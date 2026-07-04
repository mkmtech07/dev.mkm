<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'password' => Hash::make('password')]
        );

        $this->call(RolePermissionSeeder::class);
        $this->call(CustomErrorPageSeeder::class);
        $this->call(EmailTemplateSeeder::class);
        $this->call(ServicePackageSeeder::class);
        $this->call(FollowUpMessageTemplateSeeder::class);
        $this->call(SalesPagesSeeder::class);
    }
}
