<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 32);
            $table->enum('type', ['head_office', 'retail_store', 'office', 'warehouse', 'other']);
            $table->string('address', 500)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('state', 120)->nullable();
            $table->string('country', 120)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('contact_person')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->boolean('is_primary')->default(false);
            $table->unsignedBigInteger('primary_tenant_id')->nullable()
                ->virtualAs('case when is_primary then tenant_id else null end');
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id']);
            $table->unique('primary_tenant_id');
            $table->index(['tenant_id', 'status']);
        });

        Schema::table('tenant_memberships', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('tenant_branch_memberships', function (Blueprint $table): void {
            $table->foreignId('tenant_id');
            $table->foreignId('tenant_membership_id');
            $table->foreignId('tenant_branch_id');
            $table->primary(['tenant_membership_id', 'tenant_branch_id'], 'branch_memberships_pk');
            $table->index(['tenant_branch_id', 'tenant_membership_id'], 'branch_memberships_branch_index');
            $table->index(['tenant_id', 'tenant_membership_id'], 'branch_memberships_tenant_member_index');
            $table->index(['tenant_id', 'tenant_branch_id'], 'branch_memberships_tenant_branch_index');
            $table->foreign(['tenant_id', 'tenant_membership_id'], 'branch_memberships_tenant_member_fk')
                ->references(['tenant_id', 'id'])->on('tenant_memberships')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'tenant_branch_id'], 'branch_memberships_tenant_branch_fk')
                ->references(['tenant_id', 'id'])->on('tenant_branches')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_branch_memberships');

        Schema::table('tenant_memberships', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'id']);
        });

        Schema::dropIfExists('tenant_branches');
    }
};
