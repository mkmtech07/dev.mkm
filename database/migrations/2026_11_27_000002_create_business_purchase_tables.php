<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_suppliers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('code', 24);
            $table->string('name');
            $table->string('business_name')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('pan', 10)->nullable();
            $table->string('billing_address', 500)->nullable();
            $table->char('state_code', 2)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('country', 120)->default('India');
            $table->string('payment_terms', 500)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'active', 'name']);
        });

        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->id();
            $this->document($table, 'po');
            $this->reference($table, 'supplier_id', 'purchase_suppliers', 'po_supplier');
            $table->date('ordered_on');
            $table->date('expected_on')->nullable();
            $table->char('place_of_supply', 2);
            $table->json('supplier_snapshot');
            $table->string('status', 24);
            $table->string('payment_terms', 500)->nullable();
            $this->amounts($table);
            $table->index(['tenant_id', 'branch_id', 'status']);
        });
        Schema::create('purchase_order_lines', function (Blueprint $table): void {
            $table->id();
            $this->line($table, 'po_line');
            $this->reference($table, 'order_id', 'purchase_orders', 'po_line_order');
            $table->unsignedInteger('received_milli')->default(0);
            $table->unique(['tenant_id', 'order_id', 'id'], 'pur_po_line_scope');
            $table->unique(['order_id', 'item_id']);
        });

        Schema::create('purchase_receipts', function (Blueprint $table): void {
            $table->id();
            $this->document($table, 'gr');
            $this->parent($table, 'order_id', 'purchase_orders', 'gr_order');
            $table->date('received_on');
            $table->unique(['tenant_id', 'order_id', 'id'], 'pur_gr_order_scope');
        });
        Schema::create('purchase_receipt_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('order_line_id');
            $table->unsignedInteger('quantity_milli');
            $this->amounts($table);
            $table->unique(['tenant_id', 'receipt_id', 'id'], 'pur_gr_line_scope');
            $table->unique(['tenant_id', 'id'], 'pur_gr_line_tenant_id');
            $table->unique(['receipt_id', 'order_line_id']);
            $table->foreign(['tenant_id', 'order_id', 'receipt_id'], 'pur_gr_line_receipt_fk')
                ->references(['tenant_id', 'order_id', 'id'])->on('purchase_receipts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'order_id', 'order_line_id'], 'pur_gr_line_order_fk')
                ->references(['tenant_id', 'order_id', 'id'])->on('purchase_order_lines')->restrictOnDelete();
        });

        Schema::create('purchase_invoices', function (Blueprint $table): void {
            $table->id();
            $this->document($table, 'pi');
            $this->reference($table, 'supplier_id', 'purchase_suppliers', 'pi_supplier');
            $this->parent($table, 'order_id', 'purchase_orders', 'pi_order', nullable: true);
            $table->unsignedBigInteger('receipt_id')->nullable()->unique();
            $table->foreign(['tenant_id', 'order_id', 'receipt_id'], 'pur_pi_receipt_fk')
                ->references(['tenant_id', 'order_id', 'id'])->on('purchase_receipts')->restrictOnDelete();
            $table->string('supplier_reference', 120);
            $table->date('invoice_date');
            $table->char('place_of_supply', 2);
            $table->json('supplier_snapshot');
            $this->amounts($table);
            $table->unsignedBigInteger('paid_minor')->default(0);
            $table->unsignedBigInteger('credited_minor')->default(0);
            $table->unsignedBigInteger('balance_minor');
            $table->string('payment_status', 12)->default('unpaid');
            $table->unique(['tenant_id', 'supplier_id', 'supplier_reference'], 'pur_pi_supplier_ref');
            $table->index(['tenant_id', 'branch_id', 'invoice_date']);
        });
        Schema::create('purchase_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $this->line($table, 'pi_line');
            $this->reference($table, 'invoice_id', 'purchase_invoices', 'pi_line_invoice');
            $this->reference($table, 'receipt_line_id', 'purchase_receipt_lines', 'pi_line_receipt', nullable: true);
        });
        Schema::create('purchase_payments', function (Blueprint $table): void {
            $table->id();
            $this->document($table, 'pp');
            $this->parent($table, 'invoice_id', 'purchase_invoices', 'pp_invoice');
            $table->unsignedBigInteger('amount_minor');
            $table->date('paid_on');
            $table->string('method', 16);
            $table->string('reference', 120)->nullable();
            $table->unique(['invoice_id', 'method', 'reference'], 'pur_pp_reference');
        });
        Schema::create('purchase_returns', function (Blueprint $table): void {
            $table->id();
            $this->document($table, 'pr');
            $this->parent($table, 'receipt_id', 'purchase_receipts', 'pr_receipt');
            $this->parent($table, 'invoice_id', 'purchase_invoices', 'pr_invoice', nullable: true);
            $table->date('returned_on');
            $this->amounts($table);
            $table->unsignedBigInteger('applied_minor')->default(0);
            $table->unique(['tenant_id', 'receipt_id', 'id'], 'pur_pr_receipt_scope');
        });
        Schema::create('purchase_return_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('return_id');
            $table->unsignedBigInteger('receipt_line_id');
            $table->unsignedInteger('quantity_milli');
            $this->amounts($table);
            $table->unique(['return_id', 'receipt_line_id']);
            $table->foreign(['tenant_id', 'receipt_id', 'return_id'], 'pur_pr_line_parent_fk')
                ->references(['tenant_id', 'receipt_id', 'id'])->on('purchase_returns')->restrictOnDelete();
            $table->foreign(['tenant_id', 'receipt_id', 'receipt_line_id'], 'pur_pr_line_receipt_fk')
                ->references(['tenant_id', 'receipt_id', 'id'])->on('purchase_receipt_lines')->restrictOnDelete();
        });
    }

    private function document(Blueprint $table, string $key): void
    {
        $table->unsignedBigInteger('tenant_id');
        $table->unsignedBigInteger('branch_id');
        $table->unsignedBigInteger('warehouse_id');
        $table->string('number', 24);
        $table->uuid('request_key');
        $table->string('notes', 1000)->nullable();
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamps();
        $table->unique(['tenant_id', 'id']);
        $table->unique(['tenant_id', 'branch_id', 'warehouse_id', 'id'], "pur_{$key}_scope");
        $table->unique(['tenant_id', 'number']);
        $table->unique(['tenant_id', 'request_key']);
        $table->foreign(['tenant_id', 'branch_id', 'warehouse_id'], "pur_{$key}_wh_fk")
            ->references(['tenant_id', 'branch_id', 'id'])->on('inventory_warehouses')->restrictOnDelete();
    }

    private function parent(Blueprint $table, string $column, string $parent, string $key, bool $nullable = false): void
    {
        $table->unsignedBigInteger($column)->nullable($nullable);
        $table->foreign(['tenant_id', 'branch_id', 'warehouse_id', $column], "pur_{$key}_fk")
            ->references(['tenant_id', 'branch_id', 'warehouse_id', 'id'])->on($parent)->restrictOnDelete();
    }

    private function reference(Blueprint $table, string $column, string $parent, string $key, bool $nullable = false): void
    {
        $table->unsignedBigInteger($column)->nullable($nullable);
        $table->foreign(['tenant_id', $column], "pur_{$key}_fk")->references(['tenant_id', 'id'])->on($parent)->restrictOnDelete();
    }

    private function line(Blueprint $table, string $key): void
    {
        $table->unsignedBigInteger('tenant_id');
        $this->reference($table, 'item_id', 'billing_items', $key.'_item');
        $table->json('item_snapshot');
        $table->unsignedInteger('quantity_milli');
        $table->unsignedBigInteger('unit_price_minor');
        $table->string('discount_type', 8);
        $table->unsignedBigInteger('discount_input');
        $table->string('tax_class', 12);
        $table->unsignedSmallInteger('tax_bps');
        $table->boolean('tax_inclusive');
        $this->amounts($table);
    }

    private function amounts(Blueprint $table): void
    {
        foreach (['gross', 'discount', 'taxable', 'cgst', 'sgst', 'utgst', 'igst', 'total'] as $amount) {
            $table->unsignedBigInteger($amount.'_minor');
        }
    }

    public function down(): void
    {
        foreach (['purchase_return_lines', 'purchase_returns', 'purchase_payments', 'purchase_invoice_lines', 'purchase_invoices',
            'purchase_receipt_lines', 'purchase_receipts', 'purchase_order_lines', 'purchase_orders', 'purchase_suppliers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
