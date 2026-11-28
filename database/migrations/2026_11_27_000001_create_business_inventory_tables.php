<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_items', function (Blueprint $table): void {
            $table->boolean('track_inventory')->default(false);
            $table->unsignedInteger('reorder_milli')->default(0);
            $table->index(['tenant_id', 'track_inventory', 'active'], 'billing_items_inventory_index');
        });

        Schema::create('inventory_warehouses', function (Blueprint $table): void {
            $table->id();
            $this->branch($table, 'wh');
            $table->string('code', 32);
            $table->string('name');
            $table->string('type', 24);
            $table->string('address', 500)->nullable();
            $table->string('contact_person')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedBigInteger('default_branch_id')->nullable()
                ->virtualAs('case when is_default then branch_id else null end');
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'branch_id', 'id'], 'inv_wh_scope');
            $table->unique(['tenant_id', 'default_branch_id'], 'inv_wh_default');
        });

        Schema::create('inventory_sequences', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('kind', 8);
            $table->unsignedInteger('last_number');
            $table->primary(['tenant_id', 'kind']);
        });

        Schema::create('inventory_balances', function (Blueprint $table): void {
            $table->id();
            $this->warehouse($table, 'bal');
            $this->item($table, 'bal');
            $table->unsignedBigInteger('quantity_milli');
            $table->unsignedBigInteger('value_minor');
            $table->unique(['tenant_id', 'warehouse_id', 'item_id'], 'inv_bal_item');
        });

        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->id();
            $this->warehouse($table, 'mov');
            $this->item($table, 'mov');
            $table->string('kind', 24);
            $table->string('reference_type', 24);
            $table->unsignedBigInteger('reference_id');
            $table->unsignedBigInteger('reference_line_id');
            $table->unsignedBigInteger('corrects_movement_id')->nullable();
            $table->bigInteger('quantity_milli');
            $table->unsignedBigInteger('before_milli');
            $table->unsignedBigInteger('after_milli');
            $table->unsignedBigInteger('unit_cost_minor');
            $table->bigInteger('value_minor');
            $table->date('movement_date');
            $table->string('notes', 1000)->nullable();
            $this->actor($table);
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'kind', 'reference_type', 'reference_id', 'reference_line_id'], 'inv_mov_post_once');
            $table->unique(['tenant_id', 'branch_id', 'warehouse_id', 'item_id', 'id'], 'inv_mov_scope');
            $table->foreign(['tenant_id', 'branch_id', 'warehouse_id', 'item_id', 'corrects_movement_id'], 'inv_mov_correction_fk')
                ->references(['tenant_id', 'branch_id', 'warehouse_id', 'item_id', 'id'])->on('inventory_movements')->restrictOnDelete();
            $table->index(['tenant_id', 'branch_id', 'movement_date'], 'inv_mov_date');
        });

        Schema::create('inventory_adjustments', function (Blueprint $table): void {
            $table->id();
            $this->warehouse($table, 'adj');
            $this->item($table, 'adj');
            $table->uuid('request_key');
            $table->string('reason', 24);
            $table->string('notes', 1000);
            $this->actor($table);
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'request_key']);
        });

        Schema::create('inventory_transfers', function (Blueprint $table): void {
            $table->id();
            $this->warehouse($table, 'tr');
            $table->unsignedBigInteger('destination_branch_id');
            $table->unsignedBigInteger('destination_warehouse_id');
            $table->foreign(['tenant_id', 'destination_branch_id', 'destination_warehouse_id'], 'inv_tr_dst_fk')
                ->references(['tenant_id', 'branch_id', 'id'])->on('inventory_warehouses')->restrictOnDelete();
            $table->string('number', 24);
            $table->uuid('request_key');
            $table->string('status', 16);
            $table->string('notes', 1000)->nullable();
            $this->actor($table);
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'number']);
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'branch_id', 'status']);
            $table->index(['tenant_id', 'destination_branch_id', 'status'], 'inv_tr_dst_status');
        });

        Schema::create('inventory_transfer_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('transfer_id');
            $this->item($table, 'tr_line');
            $table->unsignedInteger('quantity_milli');
            $table->unsignedBigInteger('dispatched_value_minor')->nullable();
            $table->unique(['transfer_id', 'item_id']);
            $table->foreign(['tenant_id', 'transfer_id'], 'inv_tr_line_parent_fk')
                ->references(['tenant_id', 'id'])->on('inventory_transfers')->restrictOnDelete();
        });

        Schema::create('inventory_sales_returns', function (Blueprint $table): void {
            $table->id();
            $this->warehouse($table, 'sr');
            $table->unsignedBigInteger('invoice_id');
            $table->uuid('request_key');
            $table->string('number', 24);
            $table->string('notes', 1000);
            $this->actor($table);
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'invoice_id', 'id'], 'inv_sr_scope');
            $table->unique(['tenant_id', 'number']);
            $table->unique(['tenant_id', 'request_key']);
            $table->foreign(['tenant_id', 'branch_id', 'invoice_id'], 'inv_sr_invoice_fk')
                ->references(['tenant_id', 'branch_id', 'id'])->on('sales_invoices')->restrictOnDelete();
        });

        Schema::create('inventory_sales_return_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('return_id');
            $table->unsignedBigInteger('invoice_line_id');
            $table->unsignedInteger('quantity_milli');
            $table->unsignedBigInteger('value_minor');
            $table->unique(['return_id', 'invoice_line_id']);
            $table->foreign(['tenant_id', 'invoice_id', 'return_id'], 'inv_sr_line_parent_fk')
                ->references(['tenant_id', 'invoice_id', 'id'])->on('inventory_sales_returns')->restrictOnDelete();
            $table->foreign(['tenant_id', 'invoice_id', 'invoice_line_id'], 'inv_sr_line_invoice_fk')
                ->references(['tenant_id', 'invoice_id', 'id'])->on('sales_invoice_lines')->restrictOnDelete();
        });
    }

    private function branch(Blueprint $table, string $key): void
    {
        $table->unsignedBigInteger('tenant_id');
        $table->unsignedBigInteger('branch_id');
        $table->foreign(['tenant_id', 'branch_id'], "inv_{$key}_branch_fk")
            ->references(['tenant_id', 'id'])->on('tenant_branches')->restrictOnDelete();
    }

    private function warehouse(Blueprint $table, string $key): void
    {
        $table->unsignedBigInteger('tenant_id');
        $table->unsignedBigInteger('branch_id');
        $table->unsignedBigInteger('warehouse_id');
        $table->foreign(['tenant_id', 'branch_id', 'warehouse_id'], "inv_{$key}_wh_fk")
            ->references(['tenant_id', 'branch_id', 'id'])->on('inventory_warehouses')->restrictOnDelete();
    }

    private function item(Blueprint $table, string $key): void
    {
        $table->unsignedBigInteger('item_id');
        $table->foreign(['tenant_id', 'item_id'], "inv_{$key}_item_fk")
            ->references(['tenant_id', 'id'])->on('billing_items')->restrictOnDelete();
    }

    private function actor(Blueprint $table): void
    {
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
    }

    public function down(): void
    {
        foreach (['inventory_sales_return_lines', 'inventory_sales_returns', 'inventory_transfer_lines', 'inventory_transfers',
            'inventory_adjustments', 'inventory_movements', 'inventory_balances', 'inventory_sequences', 'inventory_warehouses'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('billing_items', function (Blueprint $table): void {
            $table->dropIndex('billing_items_inventory_index');
            $table->dropColumn(['track_inventory', 'reorder_milli']);
        });
    }
};
