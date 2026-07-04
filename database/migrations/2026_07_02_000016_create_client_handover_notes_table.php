<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_handover_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('handover_no')->nullable()->unique();
            $this->nullableForeign($table, 'client_project_id', 'client_projects');
            $this->nullableForeign($table, 'proposal_id', 'proposals');
            $this->nullableForeign($table, 'client_requirement_id', 'client_requirements');
            $this->nullableForeign($table, 'service_package_id', 'service_packages');
            $this->nullableForeign($table, 'tenant_id', 'tenants');
            $table->string('client_name');
            $table->string('client_business_name')->nullable();
            $table->string('client_phone', 30)->nullable();
            $table->string('client_email')->nullable();
            $table->string('project_title');
            $table->string('project_type', 100)->nullable();
            $table->string('website_url')->nullable();
            $table->string('admin_url')->nullable();
            $table->string('demo_url')->nullable();
            $table->string('final_url')->nullable();
            $table->string('domain_name')->nullable();
            $table->string('hosting_provider')->nullable();
            $table->string('admin_username')->nullable();
            $table->string('admin_email')->nullable();
            $table->text('password_note')->nullable();
            $table->boolean('password_sent_separately')->default(true);
            $table->json('delivered_features')->nullable();
            $table->json('delivered_pages')->nullable();
            $table->longText('login_instructions')->nullable();
            $table->longText('content_update_instructions')->nullable();
            $table->longText('backup_instructions')->nullable();
            $table->string('support_period', 100)->nullable();
            $table->date('support_start_date')->nullable();
            $table->date('support_end_date')->nullable();
            $table->string('maintenance_plan')->nullable();
            $table->longText('maintenance_terms')->nullable();
            $table->longText('payment_summary')->nullable();
            $table->json('pending_items')->nullable();
            $table->json('client_responsibilities')->nullable();
            $table->longText('security_notes')->nullable();
            $table->longText('final_notes')->nullable();
            $table->enum('status', ['draft', 'ready', 'delivered', 'accepted', 'archived'])->default('draft')->index();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->string('public_token')->nullable()->unique();
            $table->boolean('is_public_enabled')->default(false)->index();
            $this->nullableForeign($table, 'created_by', 'users');
            $this->nullableForeign($table, 'updated_by', 'users');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
            $table->index(['client_name', 'client_email']);
            $table->index(['project_type', 'support_end_date']);
            $table->index(['client_project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_handover_notes');
    }

    private function nullableForeign(Blueprint $table, string $column, string $foreignTable): void
    {
        if (Schema::hasTable($foreignTable)) {
            $table->foreignId($column)->nullable()->constrained($foreignTable)->nullOnDelete();

            return;
        }

        $table->unsignedBigInteger($column)->nullable()->index();
    }
};
