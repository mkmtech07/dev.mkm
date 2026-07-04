<?php

namespace Database\Seeders;

use App\Services\CustomErrorPageService;
use Illuminate\Database\Seeder;

class CustomErrorPageSeeder extends Seeder
{
    public function run(): void
    {
        app(CustomErrorPageService::class)->seedDefaultPages();
    }
}
