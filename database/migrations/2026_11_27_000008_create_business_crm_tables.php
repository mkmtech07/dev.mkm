<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_lead_sources', function (Blueprint $table): void {
            $this->business($table);
            $table->string('name', 100);
            $table->string('default_key', 24)->nullable();
            $table->boolean('active')->default(true);
            $table->unique(['tenant_id', 'name']);
            $table->unique(['tenant_id', 'default_key']);
        });
        Schema::create('crm_pipelines', function (Blueprint $table): void {
            $this->business($table);
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->string('default_key', 24)->nullable();
            $table->boolean('active')->default(true);
            $table->unique(['tenant_id', 'name']);
            $table->unique(['tenant_id', 'default_key']);
        });
        Schema::create('crm_stages', function (Blueprint $table): void {
            $this->business($table);
            $this->link($table, 'pipeline_id', 'crm_pipelines', 'stage_pipeline');
            $table->string('name', 100);
            $table->unsignedSmallInteger('position');
            $table->unsignedSmallInteger('probability');
            $table->string('kind', 8);
            $table->boolean('active')->default(true);
            $table->unique(['tenant_id', 'pipeline_id', 'id'], 'crm_stage_scope');
            $table->index(['pipeline_id', 'position']);
        });
        Schema::create('crm_leads', function (Blueprint $table): void {
            $this->branch($table, 'lead');
            $this->link($table, 'source_id', 'crm_lead_sources', 'lead_source');
            $this->link($table, 'customer_id', 'tenant_customers', 'lead_customer', nullable: true);
            $this->link($table, 'catalog_item_id', 'billing_items', 'lead_item', nullable: true);
            $table->string('reference', 30);
            $table->string('name', 160);
            foreach (['company', 'contact', 'email', 'phone', 'alternate_phone', 'address', 'interests', 'notes'] as $column) {
                $table->text($column)->nullable();
            }
            $table->string('email_key', 191)->nullable();
            $table->string('phone_key', 20)->nullable();
            $table->json('tags');
            $table->unsignedBigInteger('value_minor');
            $table->string('priority', 12);
            $table->string('status', 16);
            $table->dateTime('follow_up_at')->nullable();
            $table->uuid('conversion_key')->nullable();
            $table->char('conversion_hash', 64)->nullable();
            $table->dateTime('converted_at')->nullable();
            $table->foreignId('converted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'reference']);
            $table->index(['tenant_id', 'branch_id', 'status', 'created_at'], 'crm_lead_status');
            $table->index(['tenant_id', 'branch_id', 'assigned_user_id', 'created_at'], 'crm_lead_assigned');
            $table->index(['status', 'follow_up_at', 'tenant_id'], 'crm_lead_follow_up');
            $table->index(['tenant_id', 'email_key']);
            $table->index(['tenant_id', 'phone_key']);
            $table->index(['tenant_id', 'customer_id']);
        });
        Schema::create('crm_opportunities', function (Blueprint $table): void {
            $this->branch($table, 'opportunity');
            $this->link($table, 'customer_id', 'tenant_customers', 'opportunity_customer', nullable: true);
            $this->link($table, 'catalog_item_id', 'billing_items', 'opportunity_item', nullable: true);
            $this->branchLink($table, 'lead_id', 'crm_leads', 'opportunity_lead', nullable: true);
            $table->unique(['tenant_id', 'lead_id']);
            $this->link($table, 'pipeline_id', 'crm_pipelines', 'opportunity_pipeline');
            $table->unsignedBigInteger('stage_id');
            $table->foreign(['tenant_id', 'pipeline_id', 'stage_id'], 'crm_opportunity_stage_fk')
                ->references(['tenant_id', 'pipeline_id', 'id'])->on('crm_stages')->restrictOnDelete();
            $table->string('reference', 30);
            $table->string('name', 160);
            $table->unsignedBigInteger('value_minor');
            $table->date('expected_on')->nullable();
            $table->string('priority', 12);
            $table->text('interests')->nullable();
            $table->text('notes')->nullable();
            $table->string('next_action', 500)->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->string('lost_reason', 500)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unique(['tenant_id', 'reference']);
            $table->index(['tenant_id', 'branch_id', 'stage_id', 'id'], 'crm_opportunity_stage');
            $table->index(['tenant_id', 'branch_id', 'assigned_user_id', 'created_at'], 'crm_opportunity_assigned');
            $table->index(['tenant_id', 'branch_id', 'assigned_user_id', 'closed_at'], 'crm_opportunity_closed');
            $table->index(['closed_at', 'expected_on', 'tenant_id'], 'crm_opportunity_expected');
            $table->index(['tenant_id', 'customer_id']);
        });
        Schema::create('crm_opportunity_quotes', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $this->branchLink($table, 'opportunity_id', 'crm_opportunities', 'quote_opportunity');
            $this->branchLink($table, 'quotation_id', 'quotations', 'quote_source');
            $table->unique(['tenant_id', 'quotation_id'], 'crm_quote_once');
            $table->index('opportunity_id');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });
        Schema::create('crm_activities', function (Blueprint $table): void {
            $this->branch($table, 'activity');
            $this->link($table, 'customer_id', 'tenant_customers', 'activity_customer', nullable: true);
            $this->branchLink($table, 'lead_id', 'crm_leads', 'activity_lead', nullable: true);
            $this->branchLink($table, 'opportunity_id', 'crm_opportunities', 'activity_opportunity', nullable: true);
            $table->string('kind', 24);
            $table->string('subject', 160);
            $table->text('description')->nullable();
            $table->string('direction', 12)->nullable();
            $table->string('attachment', 255)->nullable();
            $table->string('priority', 12);
            $table->string('status', 12);
            $table->dateTime('scheduled_at');
            $table->dateTime('due_at');
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('completion_note', 500)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->index(['tenant_id', 'branch_id', 'status', 'due_at'], 'crm_activity_due');
            $table->index(['status', 'scheduled_at', 'tenant_id'], 'crm_activity_scheduled');
            $table->index(['tenant_id', 'assigned_user_id', 'status'], 'crm_activity_assignee');
        });
        foreach (['lead' => 'crm_leads', 'opportunity' => 'crm_opportunities', 'activity' => 'crm_activities'] as $kind => $parent) {
            Schema::create('crm_'.$kind.'_events', function (Blueprint $table) use ($kind, $parent): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('branch_id');
                $this->branchLink($table, 'record_id', $parent, $kind.'_event');
                $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
                $table->string('action', 24);
                $table->json('details');
                $table->timestamp('created_at');
                $table->index(['record_id', 'id']);
            });
        }
        Schema::create('crm_reminders', function (Blueprint $table): void {
            $this->branch($table, 'reminder');
            $table->string('kind', 24);
            $table->char('dedup_key', 64);
            $this->branchLink($table, 'lead_id', 'crm_leads', 'reminder_lead', nullable: true);
            $this->branchLink($table, 'opportunity_id', 'crm_opportunities', 'reminder_opportunity', nullable: true);
            $this->branchLink($table, 'activity_id', 'crm_activities', 'reminder_activity', nullable: true);
            $table->dateTime('read_at')->nullable();
            $table->unique(['tenant_id', 'dedup_key']);
            $table->index(['tenant_id', 'assigned_user_id', 'read_at'], 'crm_inbox');
        });
        Schema::create('crm_sales_targets', function (Blueprint $table): void {
            $this->branch($table, 'target');
            $table->string('period', 10);
            $table->dateTime('starts_at');
            $table->dateTime('ends_before');
            $table->unsignedBigInteger('target_minor');
            $table->unsignedInteger('lead_target')->nullable();
            $table->unsignedInteger('opportunity_target')->nullable();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'branch_id', 'assigned_user_id', 'period', 'starts_at'], 'crm_target_period');
        });
        Schema::create('crm_customer_tags', function (Blueprint $table): void {
            $this->business($table);
            $table->string('name', 80);
            $table->boolean('active')->default(true);
            $table->unique(['tenant_id', 'name']);
        });
        Schema::create('crm_tag_assignments', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id');
            $this->link($table, 'tag_id', 'crm_customer_tags', 'tag_assignment');
            $this->link($table, 'customer_id', 'tenant_customers', 'tag_customer');
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->primary(['tenant_id', 'tag_id', 'customer_id'], 'crm_tag_assignments_pk');
            $table->index(['tenant_id', 'customer_id', 'active']);
        });
        Schema::create('crm_customer_segments', function (Blueprint $table): void {
            $this->business($table);
            $table->string('name', 100);
            $table->string('rule', 24);
            $this->link($table, 'tag_id', 'crm_customer_tags', 'segment_tag', nullable: true);
            $this->link($table, 'source_id', 'crm_lead_sources', 'segment_source', nullable: true);
            $table->unsignedBigInteger('threshold_minor')->nullable();
            $table->string('match_text', 120)->nullable();
            $table->unique(['tenant_id', 'name']);
        });
        Schema::create('crm_communication_preferences', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id');
            $this->link($table, 'customer_id', 'tenant_customers', 'consent_customer');
            foreach (['email', 'sms', 'whatsapp', 'do_not_contact'] as $field) {
                $table->boolean($field)->default(false);
            }
            $table->string('source', 150);
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->primary(['tenant_id', 'customer_id'], 'crm_consent_customer_pk');
        });
        Schema::create('crm_consent_events', function (Blueprint $table): void {
            $this->business($table);
            $this->link($table, 'customer_id', 'tenant_customers', 'consent_event_customer');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->json('preferences');
            $table->string('source', 150);
            $table->index(['tenant_id', 'customer_id', 'id']);
        });
        Schema::create('crm_campaigns', function (Blueprint $table): void {
            $this->business($table);
            $this->link($table, 'segment_id', 'crm_customer_segments', 'campaign_segment');
            $table->unsignedBigInteger('assigned_user_id');
            $table->foreign(['tenant_id', 'assigned_user_id'], 'crm_campaign_assignee_fk')
                ->references(['tenant_id', 'user_id'])->on('tenant_memberships')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('channel', 12);
            $table->text('description')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('budget_minor');
            $table->string('status', 12);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
        });
        Schema::create('crm_campaign_links', function (Blueprint $table): void {
            $this->business($table);
            $this->link($table, 'campaign_id', 'crm_campaigns', 'association_campaign');
            $table->unsignedBigInteger('branch_id');
            $this->branchLink($table, 'lead_id', 'crm_leads', 'association_lead', nullable: true);
            $this->branchLink($table, 'opportunity_id', 'crm_opportunities', 'association_opportunity', nullable: true);
            $table->unique(['tenant_id', 'campaign_id', 'lead_id'], 'crm_campaign_lead_once');
            $table->unique(['tenant_id', 'campaign_id', 'opportunity_id'], 'crm_campaign_opportunity_once');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
        });
        Schema::create('crm_campaign_events', function (Blueprint $table): void {
            $this->business($table);
            $this->link($table, 'campaign_id', 'crm_campaigns', 'event_campaign');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 20);
            $table->json('details');
            $table->index(['campaign_id', 'id']);
        });
    }

    private function business(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
        $table->unique(['tenant_id', 'id']);
        $table->timestamps();
    }

    private function branch(Blueprint $table, string $kind): void
    {
        $this->business($table);
        $this->link($table, 'branch_id', 'tenant_branches', $kind.'_branch');
        $table->unique(['tenant_id', 'branch_id', 'id'], 'crm_'.$kind.'_branch_scope');
        $table->unsignedBigInteger('assigned_user_id');
        $table->foreign(['tenant_id', 'assigned_user_id'], 'crm_'.$kind.'_assignee_fk')
            ->references(['tenant_id', 'user_id'])->on('tenant_memberships')->restrictOnDelete();
        $table->foreignId('created_by')->nullable($kind === 'reminder')->constrained('users')->restrictOnDelete();
    }

    private function link(Blueprint $table, string $field, string $parent, string $key, bool $nullable = false): void
    {
        $table->unsignedBigInteger($field)->nullable($nullable);
        $table->foreign(['tenant_id', $field], 'crm_'.$key.'_fk')
            ->references(['tenant_id', 'id'])->on($parent)->restrictOnDelete();
    }

    private function branchLink(Blueprint $table, string $field, string $parent, string $key, bool $nullable = false): void
    {
        $table->unsignedBigInteger($field)->nullable($nullable);
        $table->foreign(['tenant_id', 'branch_id', $field], 'crm_'.$key.'_fk')
            ->references(['tenant_id', 'branch_id', 'id'])->on($parent)->restrictOnDelete();
    }

    public function down(): void
    {
        foreach (['campaign_events', 'campaign_links', 'campaigns', 'consent_events', 'communication_preferences', 'customer_segments',
            'tag_assignments', 'customer_tags', 'sales_targets', 'reminders', 'activity_events', 'opportunity_events', 'lead_events', 'activities', 'opportunity_quotes',
            'opportunities', 'leads', 'stages', 'pipelines', 'lead_sources'] as $table) {
            Schema::dropIfExists('crm_'.$table);
        }
    }
};
