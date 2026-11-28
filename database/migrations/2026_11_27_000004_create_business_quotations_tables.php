<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_profiles', fn (Blueprint $table) => $table->unique(['tenant_id', 'id'], 'quotation_profile_identity'));
        Schema::create('quotation_settings', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('validity_days');
            $table->string('series', 4);
            $table->string('title', 12);
            foreach (['terms', 'payment_terms', 'delivery_terms', 'customer_notes', 'signatory'] as $field) {
                $table->text($field)->nullable();
            }
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('quotation_sequences', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('registration', 15);
            $table->unsignedSmallInteger('financial_year');
            $table->string('series', 4);
            $table->unsignedInteger('last_number')->default(0);
            $table->primary(['tenant_id', 'registration', 'financial_year', 'series'], 'quotation_sequences_pk');
        });
        Schema::create('quotations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('billing_profile_id');
            $table->unsignedBigInteger('original_id')->nullable();
            $table->unsignedBigInteger('previous_id')->nullable()->unique();
            $table->unsignedBigInteger('invoice_id')->nullable()->unique();
            $table->uuid('draft_key');
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('revision_number')->default(0);
            $table->string('number', 16)->nullable();
            $table->string('series', 4);
            $table->string('registration', 15)->nullable();
            $table->unsignedSmallInteger('financial_year')->nullable();
            $table->string('status', 12)->default('draft');
            $table->date('quotation_date');
            $table->date('valid_until');
            $table->date('delivery_date')->nullable();
            $table->string('subject', 255)->nullable();
            $table->string('title', 12);
            $table->char('place_of_supply', 2);
            $table->json('supplier');
            $table->json('recipient');
            $table->json('address_overrides');
            $table->string('document_type', 16);
            foreach (['terms', 'payment_terms', 'delivery_terms', 'customer_notes', 'internal_notes', 'signatory'] as $field) {
                $table->text($field)->nullable();
            }
            $this->amounts($table);
            $table->smallInteger('rounding_minor')->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'branch_id', 'id'], 'quotation_branch_identity');
            $table->unique(['tenant_id', 'draft_key']);
            $table->unique(['tenant_id', 'original_id', 'revision_number'], 'quotation_revision_unique');
            $table->unique(['tenant_id', 'registration', 'financial_year', 'number'], 'quotation_number_unique');
            $table->index(['tenant_id', 'branch_id', 'quotation_date'], 'quotation_branch_date');
            $table->index(['tenant_id', 'status', 'valid_until'], 'quotation_validity');
            $table->index(['tenant_id', 'customer_id', 'quotation_date'], 'quotation_customer_date');
            $table->foreign(['tenant_id', 'branch_id'], 'quotation_branch_fk')->references(['tenant_id', 'id'])->on('tenant_branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id'], 'quotation_customer_fk')->references(['tenant_id', 'id'])->on('tenant_customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'billing_profile_id'], 'quotation_profile_fk')->references(['tenant_id', 'id'])->on('billing_profiles')->restrictOnDelete();
            foreach (['original', 'previous'] as $link) {
                $table->foreign(['tenant_id', 'branch_id', $link.'_id'], "quotation_{$link}_fk")
                    ->references(['tenant_id', 'branch_id', 'id'])->on('quotations')->restrictOnDelete();
            }
            $table->foreign(['tenant_id', 'branch_id', 'invoice_id'], 'quotation_invoice_fk')
                ->references(['tenant_id', 'branch_id', 'id'])->on('sales_invoices')->restrictOnDelete();
        });
        Schema::create('quotation_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('quotation_id');
            $table->unsignedBigInteger('item_id');
            $table->json('item_snapshot');
            $table->unsignedInteger('quantity_milli');
            $table->unsignedBigInteger('unit_price_minor');
            $table->string('discount_type', 7);
            $table->unsignedBigInteger('discount_input');
            $table->string('tax_class', 12);
            $table->unsignedSmallInteger('tax_bps');
            $table->boolean('tax_inclusive');
            $this->amounts($table);
            $table->index('quotation_id');
            $table->foreign(['tenant_id', 'quotation_id'], 'quotation_line_parent_fk')->references(['tenant_id', 'id'])->on('quotations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'item_id'], 'quotation_line_item_fk')->references(['tenant_id', 'id'])->on('billing_items')->restrictOnDelete();
        });
        Schema::create('quotation_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('quotation_id');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 24);
            $table->string('from_status', 12)->nullable();
            $table->string('to_status', 12);
            $table->json('details');
            $table->timestamp('created_at');
            $table->index(['quotation_id', 'id']);
            $table->foreign(['tenant_id', 'quotation_id'], 'quotation_event_parent_fk')->references(['tenant_id', 'id'])->on('quotations')->restrictOnDelete();
        });
        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->json('quotation_terms')->nullable();
        });
    }

    private function amounts(Blueprint $table): void
    {
        foreach (['gross', 'discount', 'taxable', 'cgst', 'sgst', 'utgst', 'igst', 'total'] as $amount) {
            $table->unsignedBigInteger($amount.'_minor');
        }
    }

    public function down(): void
    {
        Schema::table('sales_invoices', fn (Blueprint $table) => $table->dropColumn('quotation_terms'));
        foreach (['quotation_events', 'quotation_lines', 'quotations', 'quotation_sequences', 'quotation_settings'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('billing_profiles', fn (Blueprint $table) => $table->dropUnique('quotation_profile_identity'));
    }
};
