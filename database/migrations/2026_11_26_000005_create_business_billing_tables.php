<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('code', 48);
            $table->enum('type', ['product', 'service']);
            $table->string('name');
            $table->string('description', 1000)->nullable();
            $table->string('barcode', 64)->nullable();
            $table->string('category', 100)->nullable();
            $table->string('unit', 24);
            $table->string('hsn_sac', 8)->nullable();
            $table->unsignedBigInteger('selling_minor');
            $table->unsignedBigInteger('purchase_minor')->nullable();
            $table->enum('tax_class', ['taxable', 'nil_rated', 'exempt', 'non_gst']);
            $table->unsignedSmallInteger('tax_bps')->default(0);
            $table->boolean('tax_inclusive')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'active', 'type']);
            $table->index(['tenant_id', 'barcode']);
        });

        Schema::create('billing_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('scope_key', 32);
            $table->json('details');
            $table->timestamps();
            $table->unique(['tenant_id', 'scope_key']);
            $table->foreign(['tenant_id', 'branch_id'], 'billing_profile_branch_fk')->references(['tenant_id', 'id'])->on('tenant_branches')->restrictOnDelete();
        });

        Schema::create('billing_gst_registrations', function (Blueprint $table): void {
            $table->string('gstin', 15)->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
        });

        Schema::create('billing_sequences', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('registration', 15);
            $table->unsignedSmallInteger('financial_year');
            $table->char('kind', 1);
            $table->string('series', 4);
            $table->unsignedInteger('last_number')->default(0);
            $table->primary(['tenant_id', 'registration', 'financial_year', 'kind', 'series'], 'billing_sequences_pk');
        });

        Schema::create('sales_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->uuid('draft_key');
            $table->string('number', 16)->nullable();
            $table->string('registration', 15)->nullable();
            $table->unsignedSmallInteger('financial_year')->nullable();
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->enum('status', ['draft', 'issued'])->default('draft');
            $table->enum('payment_status', ['unpaid', 'partial', 'paid'])->default('unpaid');
            $table->enum('document_type', ['invoice', 'tax_invoice', 'bill_of_supply']);
            $table->char('place_of_supply', 2);
            $table->json('supplier');
            $table->json('recipient');
            $table->string('notes', 2000)->nullable();
            $table->string('payment_terms', 1000)->nullable();
            $this->amounts($table);
            $table->smallInteger('rounding_minor')->default(0);
            $table->unsignedBigInteger('paid_minor')->default(0);
            $table->unsignedBigInteger('credited_minor')->default(0);
            $table->unsignedBigInteger('balance_minor')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'draft_key']);
            $table->unique(['tenant_id', 'registration', 'financial_year', 'number'], 'sales_invoice_number_unique');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'branch_id', 'id']);
            $table->index(['tenant_id', 'branch_id', 'status', 'invoice_date'], 'sales_invoices_branch_date');
            $table->index(['tenant_id', 'customer_id', 'invoice_date']);
            $table->foreign(['tenant_id', 'branch_id'], 'sales_invoice_branch_fk')->references(['tenant_id', 'id'])->on('tenant_branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id'], 'sales_invoice_customer_fk')->references(['tenant_id', 'id'])->on('tenant_customers')->restrictOnDelete();
        });

        Schema::create('sales_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('item_id');
            $table->json('item_snapshot');
            $table->unsignedInteger('quantity_milli');
            $table->unsignedBigInteger('unit_price_minor');
            $table->enum('discount_type', ['none', 'fixed', 'percent']);
            $table->unsignedBigInteger('discount_input');
            $table->string('tax_class', 12);
            $table->unsignedSmallInteger('tax_bps');
            $table->boolean('tax_inclusive');
            $this->amounts($table);
            $table->unique(['tenant_id', 'invoice_id', 'id']);
            $table->index('invoice_id');
            $table->foreign(['tenant_id', 'invoice_id'], 'sales_line_invoice_fk')->references(['tenant_id', 'id'])->on('sales_invoices')->restrictOnDelete();
            $table->foreign(['tenant_id', 'item_id'], 'sales_line_item_fk')->references(['tenant_id', 'id'])->on('billing_items')->restrictOnDelete();
        });

        Schema::create('sales_payments', function (Blueprint $table): void {
            $table->id();
            $this->invoiceReference($table, 'sales_payment');
            $table->uuid('request_key');
            $table->unsignedBigInteger('reverses_id')->nullable()->unique();
            $table->bigInteger('amount_minor');
            $table->string('method', 14);
            $table->date('payment_date');
            $table->string('reference', 120)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_key']);
            $table->unique(['tenant_id', 'invoice_id', 'method', 'reference'], 'sales_payment_reference_unique');
            $table->unique(['tenant_id', 'invoice_id', 'id']);
            $table->index(['tenant_id', 'branch_id', 'payment_date']);
            $table->index('invoice_id');
            $table->foreign(['tenant_id', 'invoice_id', 'reverses_id'], 'sales_payment_reverses_fk')->references(['tenant_id', 'invoice_id', 'id'])->on('sales_payments')->restrictOnDelete();
        });

        Schema::create('sales_credit_notes', function (Blueprint $table): void {
            $table->id();
            $this->invoiceReference($table, 'sales_credit');
            $table->uuid('request_key');
            $table->string('number', 16);
            $table->string('registration', 15);
            $table->unsignedSmallInteger('financial_year');
            $table->date('credit_date');
            $table->string('reason', 500);
            $this->amounts($table);
            $table->smallInteger('rounding_minor')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_key']);
            $table->unique(['tenant_id', 'registration', 'financial_year', 'number'], 'sales_credit_number_unique');
            $table->unique(['tenant_id', 'invoice_id', 'id']);
            $table->index(['tenant_id', 'branch_id', 'credit_date']);
            $table->index('invoice_id');
        });

        Schema::create('sales_credit_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('credit_note_id');
            $table->unsignedBigInteger('invoice_line_id');
            $table->unsignedInteger('quantity_milli');
            $this->amounts($table);
            $table->unique(['credit_note_id', 'invoice_line_id']);
            $table->index('invoice_line_id');
            $table->foreign(['tenant_id', 'invoice_id', 'credit_note_id'], 'sales_credit_line_note_fk')->references(['tenant_id', 'invoice_id', 'id'])->on('sales_credit_notes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'invoice_id', 'invoice_line_id'], 'sales_credit_line_invoice_fk')->references(['tenant_id', 'invoice_id', 'id'])->on('sales_invoice_lines')->restrictOnDelete();
        });
    }

    private function amounts(Blueprint $table): void
    {
        foreach (['gross', 'discount', 'taxable', 'cgst', 'sgst', 'utgst', 'igst', 'total'] as $amount) {
            $table->unsignedBigInteger($amount.'_minor');
        }
    }

    private function invoiceReference(Blueprint $table, string $name): void
    {
        $table->unsignedBigInteger('tenant_id');
        $table->unsignedBigInteger('branch_id');
        $table->unsignedBigInteger('invoice_id');
        $table->foreign(['tenant_id', 'branch_id', 'invoice_id'], $name.'_invoice_fk')->references(['tenant_id', 'branch_id', 'id'])->on('sales_invoices')->restrictOnDelete();
    }

    public function down(): void
    {
        foreach (['sales_credit_lines', 'sales_credit_notes', 'sales_payments', 'sales_invoice_lines', 'sales_invoices', 'billing_sequences', 'billing_gst_registrations', 'billing_profiles', 'billing_items'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
