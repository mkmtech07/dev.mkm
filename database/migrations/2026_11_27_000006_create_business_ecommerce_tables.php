<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_stores', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained()->restrictOnDelete();
            $this->location($table, 'store');
            $table->string('slug', 80)->unique();
            $table->string('name', 160);
            $table->boolean('published')->default(false);
            $table->boolean('maintenance')->default(false);
            $table->unsignedSmallInteger('reservation_minutes');
            $table->json('appearance');
            $table->timestamps();
        });

        foreach (['categories', 'brands', 'groups'] as $kind) {
            Schema::create('online_'.$kind, function (Blueprint $table) use ($kind): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->string('slug', 80);
                $table->string('name', 160);
                $table->boolean('active')->default(true);
                $table->unique(['tenant_id', 'id'], "on_{$kind}_scope");
                $table->unique(['tenant_id', 'slug'], "on_{$kind}_slug");
                $table->foreign('tenant_id')->references('tenant_id')->on('online_stores')->restrictOnDelete();
                if ($kind === 'categories') {
                    $this->reference($table, 'parent_id', 'online_categories', 'category_parent', true);
                    $table->unsignedInteger('display_order')->default(0);
                    $table->boolean('featured')->default(false);
                    $table->string('image')->nullable();
                }
                $table->timestamps();
            });
        }

        Schema::create('online_products', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $this->reference($table, 'item_id', 'billing_items', 'product_item');
            $this->reference($table, 'category_id', 'online_categories', 'product_category', true);
            $this->reference($table, 'brand_id', 'online_brands', 'product_brand', true);
            $this->reference($table, 'group_id', 'online_groups', 'product_group', true);
            $table->string('slug', 80);
            $table->string('title', 160);
            $table->string('summary', 300)->nullable();
            $table->text('description')->nullable();
            $table->string('variant', 100)->nullable();
            $table->unsignedBigInteger('price_minor')->nullable();
            $table->unsignedBigInteger('compare_minor')->nullable();
            $table->json('images');
            $table->boolean('published')->default(false);
            $table->boolean('featured')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'slug']);
            $table->unique(['tenant_id', 'item_id']);
            $table->index(['tenant_id', 'published', 'featured', 'id'], 'on_product_list');
            $table->index(['tenant_id', 'category_id', 'published'], 'on_product_category');
            $table->index(['tenant_id', 'brand_id', 'published'], 'on_product_brand');
            $table->foreign('tenant_id')->references('tenant_id')->on('online_stores')->restrictOnDelete();
        });

        Schema::create('online_identities', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $this->reference($table, 'customer_id', 'tenant_customers', 'identity_customer', true);
            $table->string('name', 160);
            $table->string('email');
            $table->string('password');
            $table->timestamps();
            $table->unique(['tenant_id', 'email']);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'customer_id']);
            $table->foreign('tenant_id')->references('tenant_id')->on('online_stores')->restrictOnDelete();
        });

        Schema::create('online_carts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $this->reference($table, 'identity_id', 'online_identities', 'cart_identity', true);
            $table->string('owner_key', 64);
            $table->string('coupon_code', 40)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'owner_key']);
            $table->unique(['tenant_id', 'identity_id']);
            $table->foreign('tenant_id')->references('tenant_id')->on('online_stores')->restrictOnDelete();
        });

        Schema::create('online_cart_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id');
            $this->reference($table, 'cart_id', 'online_carts', 'cart_line_cart');
            $this->reference($table, 'item_id', 'billing_items', 'cart_line_item');
            $table->unsignedInteger('quantity_milli');
            $table->primary(['cart_id', 'item_id']);
        });

        Schema::create('online_shipping_methods', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $this->reference($table, 'charge_item_id', 'billing_items', 'shipping_item', true);
            $table->string('name', 100);
            $table->string('kind', 16);
            $table->boolean('active')->default(true);
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->unsignedBigInteger('free_from_minor')->nullable();
            $table->json('states');
            $table->json('pins');
            $table->timestamps();
            $table->foreign('tenant_id')->references('tenant_id')->on('online_stores')->restrictOnDelete();
        });

        Schema::create('online_coupons', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $this->reference($table, 'category_id', 'online_categories', 'coupon_category', true);
            $this->reference($table, 'item_id', 'billing_items', 'coupon_item', true);
            $table->string('code', 40);
            $table->string('kind', 8);
            $table->unsignedBigInteger('value');
            $table->unsignedBigInteger('minimum_minor')->default(0);
            $table->unsignedBigInteger('cap_minor')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id']);
            $table->foreign('tenant_id')->references('tenant_id')->on('online_stores')->restrictOnDelete();
        });

        Schema::create('online_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $this->location($table, 'order');
            $this->reference($table, 'cart_id', 'online_carts', 'order_cart');
            $this->reference($table, 'identity_id', 'online_identities', 'order_identity', true);
            $this->reference($table, 'customer_id', 'tenant_customers', 'order_customer');
            $this->reference($table, 'coupon_id', 'online_coupons', 'order_coupon', true);
            $table->unsignedBigInteger('invoice_id')->nullable()->unique();
            $table->foreign(['tenant_id', 'branch_id', 'invoice_id'], 'on_order_invoice_fk')
                ->references(['tenant_id', 'branch_id', 'id'])->on('sales_invoices')->restrictOnDelete();
            $table->string('number', 32)->unique();
            $table->uuid('request_key');
            $table->char('request_hash', 64);
            $table->char('tracking_hash', 64);
            $table->string('status', 16);
            $table->string('payment_method', 16);
            $table->string('payment_status', 16);
            $table->string('fulfillment_status', 16);
            $table->unsignedBigInteger('total_minor');
            $table->unsignedBigInteger('shipping_minor');
            $table->json('snapshot');
            $table->timestamp('expires_at')->nullable();
            $table->string('carrier', 120)->nullable();
            $table->string('tracking_reference', 120)->nullable();
            $table->timestamps();
            $table->unique(['cart_id', 'request_key']);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'id', 'invoice_id'], 'on_order_invoice_scope');
            $table->unique(['tenant_id', 'branch_id', 'warehouse_id', 'id'], 'on_order_location');
            $table->index(['tenant_id', 'branch_id', 'status', 'created_at'], 'on_order_status');
            $table->index(['tenant_id', 'coupon_id']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('online_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $this->reference($table, 'order_id', 'online_orders', 'order_line_order');
            $this->reference($table, 'item_id', 'billing_items', 'order_line_item');
            $table->unsignedInteger('quantity_milli');
            $table->json('snapshot');
            $table->boolean('is_shipping');
            $table->boolean('tracked');
        });

        Schema::create('online_order_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $this->reference($table, 'order_id', 'online_orders', 'event_order');
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('kind', 32);
            $table->text('note')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('online_stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('order_id');
            $table->foreign(['tenant_id', 'branch_id', 'warehouse_id', 'order_id'], 'on_reservation_location_fk')
                ->references(['tenant_id', 'branch_id', 'warehouse_id', 'id'])->on('online_orders')->restrictOnDelete();
            $this->reference($table, 'item_id', 'billing_items', 'reservation_item');
            $table->unsignedInteger('quantity_milli');
            $table->string('status', 12);
            $table->timestamps();
            $table->unique(['order_id', 'item_id']);
            $table->index(['tenant_id', 'warehouse_id', 'item_id', 'status'], 'on_reserved_quantity');
        });

        Schema::create('online_return_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('invoice_id');
            $table->foreign(['tenant_id', 'order_id', 'invoice_id'], 'on_return_order_invoice_fk')
                ->references(['tenant_id', 'id', 'invoice_id'])->on('online_orders')->restrictOnDelete();
            foreach (['inventory_return_id' => 'inventory_sales_returns', 'credit_id' => 'sales_credit_notes',
                'refund_payment_id' => 'sales_payments', 'original_payment_id' => 'sales_payments'] as $column => $target) {
                $table->unsignedBigInteger($column)->nullable()->unique();
                $table->foreign(['tenant_id', 'invoice_id', $column], 'on_return_'.$column.'_fk')
                    ->references(['tenant_id', 'invoice_id', 'id'])->on($target)->restrictOnDelete();
            }
            $table->string('status', 16);
            $table->string('reason', 500);
            $table->json('quantities');
            $table->timestamps();
            $table->unique('order_id');
            $table->index(['tenant_id', 'status']);
        });
    }

    private function location(Blueprint $table, string $name): void
    {
        $table->unsignedBigInteger('branch_id');
        $table->unsignedBigInteger('warehouse_id');
        $table->foreign(['tenant_id', 'branch_id', 'warehouse_id'], "on_{$name}_warehouse_fk")
            ->references(['tenant_id', 'branch_id', 'id'])->on('inventory_warehouses')->restrictOnDelete();
    }

    private function reference(Blueprint $table, string $column, string $target, string $name, bool $nullable = false): void
    {
        $table->unsignedBigInteger($column)->nullable($nullable);
        $table->foreign(['tenant_id', $column], "on_{$name}_fk")
            ->references(['tenant_id', 'id'])->on($target)->restrictOnDelete();
    }

    public function down(): void
    {
        foreach (['return_requests', 'stock_reservations', 'order_events', 'order_lines', 'orders', 'coupons', 'shipping_methods',
            'cart_lines', 'carts', 'identities', 'products', 'groups', 'brands', 'categories', 'stores'] as $name) {
            Schema::dropIfExists('online_'.$name);
        }
    }
};
