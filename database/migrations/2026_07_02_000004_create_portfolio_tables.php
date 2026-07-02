<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portfolio_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('status')->default(true)->index();
            $table->integer('sort_order')->default(0)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('portfolios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('portfolio_category_id')->nullable()->constrained('portfolio_categories')->nullOnDelete();
            $table->foreignId('client_project_id')->nullable()->constrained('client_projects')->nullOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('client_name')->nullable();
            $table->string('business_name')->nullable();
            $table->string('business_type', 100)->nullable();
            $table->string('project_type', 100)->nullable()->index();
            $table->text('short_description')->nullable();
            $table->longText('description')->nullable();
            $table->longText('problem')->nullable();
            $table->longText('solution')->nullable();
            $table->json('features')->nullable();
            $table->json('technologies')->nullable();
            $table->json('services_delivered')->nullable();
            $table->string('project_duration', 100)->nullable();
            $table->string('project_budget_label', 100)->nullable();
            $table->longText('result_summary')->nullable();
            $table->text('testimonial_text')->nullable();
            $table->string('testimonial_author')->nullable();
            $table->string('thumbnail')->nullable();
            $table->json('images')->nullable();
            $table->string('demo_url')->nullable();
            $table->string('live_url')->nullable();
            $table->string('case_study_url')->nullable();
            $table->date('completion_date')->nullable()->index();
            $table->boolean('is_featured')->default(false)->index();
            $table->enum('status', ['draft', 'published', 'hidden'])->default('draft')->index();
            $table->integer('sort_order')->default(0)->index();
            $table->string('meta_title')->nullable();
            $table->text('meta_description')->nullable();
            $table->string('og_image')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'is_featured', 'sort_order']);
            $table->index(['title', 'client_name', 'business_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolios');
        Schema::dropIfExists('portfolio_categories');
    }
};
