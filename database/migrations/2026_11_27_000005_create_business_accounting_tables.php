<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_settings', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained()->restrictOnDelete();
            $table->date('starts_on')->nullable();
            $table->unsignedTinyInteger('year_start_month')->default(4);
            $table->unsignedBigInteger('manager_approval_minor')->default(0);
            $table->text('opening_evidence')->nullable();
            $table->timestamp('initialized_at')->nullable();
            $table->foreignId('initialized_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('accounting_accounts', function (Blueprint $table): void {
            $this->identity($table);
            $this->branch($table, 'acct_account');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('code', 24);
            $table->string('name', 120);
            $table->string('classification', 12);
            $table->string('subtype', 24);
            $table->string('normal_side', 6);
            $table->string('system_key', 30)->nullable();
            $table->string('description', 500)->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('postable')->default(true);
            $table->boolean('controlled')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'system_key']);
            $this->owned($table, 'parent_id', 'accounting_accounts', 'acct_account_parent_fk');
        });

        Schema::create('accounting_mappings', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('scope_id')->default(0);
            $this->branch($table, 'acct_mapping');
            $table->string('method', 20);
            $table->unsignedBigInteger('account_id');
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('updated_at');
            $table->primary(['tenant_id', 'scope_id', 'method'], 'acct_mapping_pk');
            $this->owned($table, 'account_id', 'accounting_accounts', 'acct_mapping_account_fk');
        });

        Schema::create('accounting_years', function (Blueprint $table): void {
            $this->identity($table);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'starts_on']);
        });

        Schema::create('accounting_periods', function (Blueprint $table): void {
            $this->identity($table);
            $table->unsignedBigInteger('year_id');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 8)->default('open');
            $table->unique(['tenant_id', 'starts_on']);
            $this->owned($table, 'year_id', 'accounting_years', 'acct_period_year_fk');
        });

        Schema::create('accounting_period_events', function (Blueprint $table): void {
            $this->identity($table);
            $table->unsignedBigInteger('period_id');
            $table->string('from_status', 8);
            $table->string('to_status', 8);
            $table->string('reason', 500);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $this->owned($table, 'period_id', 'accounting_periods', 'acct_period_event_fk');
        });

        Schema::create('accounting_sequences', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('year_id');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->primary(['tenant_id', 'year_id']);
            $this->owned($table, 'year_id', 'accounting_years', 'acct_sequence_year_fk');
        });

        Schema::create('accounting_journals', function (Blueprint $table): void {
            $this->identity($table);
            $this->branch($table, 'acct_journal');
            $table->unsignedBigInteger('period_id')->nullable();
            $table->unsignedBigInteger('reverses_id')->nullable()->unique();
            $table->uuid('request_key')->nullable();
            $table->string('source_type', 32)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('number', 30)->nullable();
            $table->date('journal_date');
            $table->string('kind', 16);
            $table->string('status', 8)->default('draft');
            $table->string('narration', 500);
            $table->string('reference', 160)->nullable();
            $table->string('attachment_path')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_key']);
            $table->unique(['tenant_id', 'source_type', 'source_id'], 'acct_journal_source_unique');
            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'branch_id', 'status', 'journal_date'], 'acct_journal_scope_date');
            $this->owned($table, 'period_id', 'accounting_periods', 'acct_journal_period_fk');
            $this->owned($table, 'reverses_id', 'accounting_journals', 'acct_journal_reversal_fk');
        });

        Schema::create('accounting_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('journal_id');
            $table->unsignedBigInteger('account_id');
            $table->bigInteger('amount_minor');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->index(['journal_id', 'id']);
            $table->unique(['tenant_id', 'id'], 'acct_line_identity');
            $table->index(['tenant_id', 'account_id', 'journal_id'], 'acct_line_account');
            $this->owned($table, 'journal_id', 'accounting_journals', 'acct_line_journal_fk');
            $this->owned($table, 'account_id', 'accounting_accounts', 'acct_line_account_fk');
            $this->owned($table, 'customer_id', 'tenant_customers', 'acct_line_customer_fk');
            $this->owned($table, 'supplier_id', 'purchase_suppliers', 'acct_line_supplier_fk');
        });

        Schema::create('accounting_sources', function (Blueprint $table): void {
            $this->identity($table);
            $this->branch($table, 'acct_source');
            $table->string('source_type', 32);
            $table->unsignedBigInteger('source_id');
            $table->date('source_date');
            $table->json('payload');
            $table->string('status', 10);
            $table->string('error', 500)->nullable();
            $table->unsignedBigInteger('journal_id')->nullable()->unique();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'source_type', 'source_id'], 'acct_source_unique');
            $table->index(['tenant_id', 'status', 'id'], 'acct_source_status');
            $this->owned($table, 'journal_id', 'accounting_journals', 'acct_source_journal_fk');
        });

        Schema::create('accounting_categories', function (Blueprint $table): void {
            $this->identity($table);
            $table->string('kind', 8);
            $table->string('name', 120);
            $table->unsignedBigInteger('account_id');
            $table->boolean('active')->default(true);
            $table->unique(['tenant_id', 'kind', 'name']);
            $this->owned($table, 'account_id', 'accounting_accounts', 'acct_category_account_fk');
        });

        Schema::create('accounting_documents', function (Blueprint $table): void {
            $this->identity($table);
            $this->branch($table, 'acct_document');
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('settlement_id')->nullable();
            $table->unsignedBigInteger('journal_id')->nullable()->unique();
            $table->uuid('request_key');
            $table->string('kind', 8);
            $table->string('status', 10);
            $table->date('document_date');
            $table->date('due_on')->nullable();
            $table->string('reference', 160)->nullable();
            $table->string('payee', 160)->nullable();
            $table->string('description', 500);
            $table->string('notes', 1000)->nullable();
            $table->string('payment_method', 20)->nullable();
            $table->string('attachment_path', 180)->nullable();
            foreach (['base', 'cgst', 'sgst', 'utgst', 'igst', 'total', 'paid'] as $component) {
                $table->unsignedBigInteger($component.'_minor')->default(0);
            }
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'branch_id', 'kind', 'status'], 'acct_documents_scope');
            foreach (['category_id' => 'accounting_categories', 'account_id' => 'accounting_accounts', 'supplier_id' => 'purchase_suppliers',
                'settlement_id' => 'accounting_accounts', 'journal_id' => 'accounting_journals'] as $column => $target) {
                $this->owned($table, $column, $target, 'acct_doc_'.$column.'_fk');
            }
        });

        Schema::create('accounting_expense_payments', function (Blueprint $table): void {
            $this->identity($table);
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('journal_id')->nullable()->unique();
            $table->unsignedBigInteger('settlement_id');
            $table->uuid('request_key');
            $table->date('paid_on');
            $table->unsignedBigInteger('amount_minor');
            $table->string('method', 20);
            $table->string('reference', 160)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'request_key']);
            $this->owned($table, 'document_id', 'accounting_documents', 'acct_exp_pay_document_fk');
            $this->owned($table, 'journal_id', 'accounting_journals', 'acct_exp_pay_journal_fk');
            $this->owned($table, 'settlement_id', 'accounting_accounts', 'acct_exp_pay_account_fk');
        });

        Schema::create('accounting_reconciliations', function (Blueprint $table): void {
            $this->identity($table);
            $table->unsignedBigInteger('line_id')->unique();
            $table->string('reference', 160);
            $table->date('cleared_on');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $this->owned($table, 'line_id', 'accounting_lines', 'acct_reconciliation_line_fk');
        });
    }

    private function identity(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
        $table->unique(['tenant_id', 'id'], $table->getTable().'_identity');
    }

    private function branch(Blueprint $table, string $key): void
    {
        $table->unsignedBigInteger('branch_id')->nullable();
        $this->owned($table, 'branch_id', 'tenant_branches', $key.'_branch_fk');
    }

    private function owned(Blueprint $table, string $column, string $target, string $key): void
    {
        $table->foreign(['tenant_id', $column], $key)->references(['tenant_id', 'id'])->on($target)->restrictOnDelete();
    }

    public function down(): void
    {
        foreach (['accounting_reconciliations', 'accounting_expense_payments', 'accounting_documents', 'accounting_categories',
            'accounting_sources', 'accounting_lines', 'accounting_journals', 'accounting_sequences', 'accounting_period_events',
            'accounting_periods', 'accounting_years', 'accounting_mappings', 'accounting_accounts', 'accounting_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
