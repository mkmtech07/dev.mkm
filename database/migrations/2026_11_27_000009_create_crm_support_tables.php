<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_support_settings', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained()->restrictOnDelete();
            $table->boolean('enabled')->default(false);
            $table->boolean('storefront_enabled')->default(false);
            $table->string('priority', 12)->default('normal');
            $this->member($table, 'default_user_id', 'default_user');
            $this->member($table, 'escalation_user_id', 'escalation_user');
            $table->timestamps();
        });
        Schema::create('crm_support_slas', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained('crm_support_settings', 'tenant_id')->restrictOnDelete();
            $table->string('priority', 12);
            $table->unsignedInteger('response_minutes');
            $table->unsignedInteger('resolution_minutes');
            $table->primary(['tenant_id', 'priority']);
        });
        Schema::create('crm_support_categories', function (Blueprint $table): void {
            $this->owned($table);
            $table->string('name', 80);
            $table->string('default_key', 40)->nullable();
            $table->boolean('active')->default(true);
            $table->unique(['tenant_id', 'name']);
            $table->unique(['tenant_id', 'default_key']);
        });
        Schema::create('crm_support_tickets', function (Blueprint $table): void {
            $this->owned($table);
            $this->reference($table, 'branch_id', 'tenant_branches', 'ticket_branch');
            $this->reference($table, 'category_id', 'crm_support_categories', 'ticket_category');
            $this->reference($table, 'customer_id', 'tenant_customers', 'ticket_customer', true);
            $this->reference($table, 'identity_id', 'online_identities', 'ticket_identity', true);
            $table->unsignedBigInteger('order_id')->nullable();
            $table->foreign(['tenant_id', 'order_id'], 'support_ticket_order_fk')->references(['tenant_id', 'id'])->on('online_orders')->restrictOnDelete();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->foreign(['tenant_id', 'branch_id', 'invoice_id'], 'support_ticket_invoice_fk')
                ->references(['tenant_id', 'branch_id', 'id'])->on('sales_invoices')->restrictOnDelete();
            $this->member($table, 'assigned_user_id', 'ticket_assignee');
            $this->member($table, 'created_by', 'ticket_creator');
            $table->string('reference', 32);
            $table->uuid('request_key');
            $table->char('request_hash', 64);
            $table->string('subject', 160);
            $table->string('priority', 12);
            $table->string('status', 24);
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('response_due_at');
            $table->dateTime('resolution_due_at');
            $table->dateTime('first_response_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->unique(['tenant_id', 'request_key'], 'support_ticket_request');
            $table->unique(['tenant_id', 'reference'], 'support_ticket_reference');
            $table->unique(['tenant_id', 'branch_id', 'id'], 'support_ticket_branch_scope');
            $table->index(['tenant_id', 'branch_id', 'status', 'created_at'], 'support_ticket_listing');
            $table->index(['tenant_id', 'identity_id', 'id'], 'support_ticket_identity_list');
            $table->index(['tenant_id', 'customer_id', 'id'], 'support_ticket_customer_list');
            $table->index(['tenant_id', 'assigned_user_id', 'status'], 'support_ticket_assignment');
            $table->index(['first_response_at', 'response_due_at', 'tenant_id'], 'support_ticket_response_due');
            $table->index(['resolved_at', 'resolution_due_at', 'tenant_id'], 'support_ticket_resolution_due');
        });
        Schema::create('crm_support_messages', function (Blueprint $table): void {
            $this->owned($table);
            $this->reference($table, 'ticket_id', 'crm_support_tickets', 'message_ticket');
            $this->member($table, 'staff_id', 'message_staff');
            $this->reference($table, 'identity_id', 'online_identities', 'message_identity', true);
            $table->string('kind', 16);
            $table->text('body');
            $table->string('attachment')->nullable();
            $table->index(['tenant_id', 'ticket_id', 'id'], 'support_message_thread');
        });
        Schema::create('crm_support_events', function (Blueprint $table): void {
            $this->owned($table);
            $this->reference($table, 'ticket_id', 'crm_support_tickets', 'event_ticket');
            $this->member($table, 'actor_id', 'event_actor');
            $table->string('action', 24);
            $table->string('threshold', 20)->nullable();
            $table->json('details');
            $table->unique(['tenant_id', 'ticket_id', 'threshold'], 'support_event_threshold');
            $table->index(['tenant_id', 'ticket_id', 'action'], 'support_event_history');
        });
        Schema::table('crm_reminders', function (Blueprint $table): void {
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->foreign(['tenant_id', 'branch_id', 'ticket_id'], 'support_reminder_ticket_fk')
                ->references(['tenant_id', 'branch_id', 'id'])->on('crm_support_tickets')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('crm_reminders', function (Blueprint $table): void {
            $table->dropForeign('support_reminder_ticket_fk');
        });
        Schema::table('crm_reminders', fn (Blueprint $table) => $table->dropColumn('ticket_id'));
        foreach (['events', 'messages', 'tickets', 'categories', 'slas', 'settings'] as $name) {
            Schema::dropIfExists('crm_support_'.$name);
        }
    }

    private function owned(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
        $table->unique(['tenant_id', 'id']);
        $table->timestamps();
    }

    private function reference(Blueprint $table, string $column, string $parent, string $key, bool $nullable = false): void
    {
        $table->unsignedBigInteger($column)->nullable($nullable);
        $table->foreign(['tenant_id', $column], 'support_'.$key.'_fk')->references(['tenant_id', 'id'])->on($parent)->restrictOnDelete();
    }

    private function member(Blueprint $table, string $column, string $key): void
    {
        $table->unsignedBigInteger($column)->nullable();
        $table->foreign(['tenant_id', $column], 'support_'.$key.'_fk')->references(['tenant_id', 'user_id'])->on('tenant_memberships')->restrictOnDelete();
    }
};
