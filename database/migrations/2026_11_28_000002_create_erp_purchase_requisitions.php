<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_purchase_requisitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('purchase_order_id')->nullable()->unique();
            $table->uuid('request_key');
            $table->char('request_hash', 64);
            $table->uuid('conversion_key')->unique();
            $table->char('place_of_supply', 2);
            $table->date('expected_on')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('converted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'branch_id', 'id'], 'erp_requisition_scope');
            $table->foreign(['tenant_id', 'branch_id', 'warehouse_id'], 'erp_req_warehouse_fk')
                ->references(['tenant_id', 'branch_id', 'id'])->on('inventory_warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'supplier_id'], 'erp_req_supplier_fk')
                ->references(['tenant_id', 'id'])->on('purchase_suppliers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id', 'warehouse_id', 'purchase_order_id'], 'erp_req_order_fk')
                ->references(['tenant_id', 'branch_id', 'warehouse_id', 'id'])->on('purchase_orders')->restrictOnDelete();
        });

        Schema::create('erp_purchase_requisition_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('requisition_id');
            $table->unsignedBigInteger('item_id');
            $table->unsignedInteger('quantity_milli');
            $table->unsignedBigInteger('unit_price_minor');
            $table->unique(['requisition_id', 'item_id'], 'erp_req_line_item_unique');
            $table->foreign(['tenant_id', 'requisition_id'], 'erp_req_line_parent_fk')
                ->references(['tenant_id', 'id'])->on('erp_purchase_requisitions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'item_id'], 'erp_req_line_item_fk')
                ->references(['tenant_id', 'id'])->on('billing_items')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_purchase_requisition_lines');
        Schema::dropIfExists('erp_purchase_requisitions');
    }
};
