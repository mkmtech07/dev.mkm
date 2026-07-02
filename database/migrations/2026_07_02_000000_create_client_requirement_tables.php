<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_requirements', function (Blueprint $table): void {
            $table->id();
            $table->string('requirement_no')->nullable()->unique();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('proposal_id')->nullable()->constrained('proposals')->nullOnDelete();
            $table->foreignId('service_package_id')->nullable()->constrained('service_packages')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('client_name');
            $table->string('client_business_name')->nullable();
            $table->string('client_phone', 30)->nullable();
            $table->string('client_email')->nullable();
            $table->string('business_type', 100)->nullable();
            $table->string('project_type', 100)->nullable();
            $table->string('package_name')->nullable();
            $table->string('project_budget', 100)->nullable();
            $table->string('expected_timeline', 100)->nullable();
            $table->string('public_token')->nullable()->unique();
            $table->boolean('is_public_enabled')->default(true)->index();
            $table->enum('status', ['draft', 'sent', 'submitted', 'reviewed', 'completed', 'cancelled'])->default('draft')->index();

            $table->string('business_name')->nullable();
            $table->longText('business_description')->nullable();
            $table->text('business_address')->nullable();
            $table->string('business_phone', 30)->nullable();
            $table->string('business_email')->nullable();
            $table->string('business_whatsapp', 30)->nullable();
            $table->string('business_website')->nullable();
            $table->text('google_map_link')->nullable();

            $table->json('preferred_colors')->nullable();
            $table->json('reference_websites')->nullable();
            $table->string('design_style', 100)->nullable();
            $table->text('logo_notes')->nullable();

            $table->json('required_pages')->nullable();
            $table->json('services_list')->nullable();
            $table->json('product_categories')->nullable();
            $table->json('social_links')->nullable();
            $table->json('special_features')->nullable();
            $table->longText('content_notes')->nullable();

            $table->string('domain_status', 100)->nullable();
            $table->string('domain_name')->nullable();
            $table->string('hosting_status', 100)->nullable();
            $table->string('hosting_provider')->nullable();
            $table->string('existing_website_url')->nullable();
            $table->text('admin_access_notes')->nullable();

            $table->json('uploaded_files')->nullable();
            $table->longText('additional_notes')->nullable();
            $table->longText('internal_notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_name', 'client_phone']);
            $table->index(['project_type', 'created_at']);
            $table->index(['tenant_id', 'status', 'created_at']);
        });

        Schema::create('client_requirement_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_requirement_id')->constrained('client_requirements')->cascadeOnDelete();
            $table->string('file_type', 100)->nullable();
            $table->string('original_name')->nullable();
            $table->string('file_path');
            $table->string('mime_type')->nullable();
            $table->unsignedInteger('size')->nullable();
            $table->boolean('uploaded_by_client')->default(false)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_requirement_id', 'file_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_requirement_files');
        Schema::dropIfExists('client_requirements');
    }
};
