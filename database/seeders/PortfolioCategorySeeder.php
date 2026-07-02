<?php

namespace Database\Seeders;

use App\Models\PortfolioCategory;
use App\Services\PortfolioService;
use Illuminate\Database\Seeder;

class PortfolioCategorySeeder extends Seeder
{
    public function run(): void
    {
        if (PortfolioCategory::query()->exists()) {
            return;
        }

        $categories = [
            'Business Website',
            'Ecommerce Website',
            'CMS',
            'Billing Software',
            'Landing Page',
            'School / Education',
            'Clinic / Healthcare',
            'Restaurant',
        ];

        $service = app(PortfolioService::class);

        foreach ($categories as $index => $name) {
            PortfolioCategory::create([
                'name' => $name,
                'slug' => $service->generateCategorySlug($name),
                'status' => true,
                'sort_order' => $index,
            ]);
        }
    }
}
