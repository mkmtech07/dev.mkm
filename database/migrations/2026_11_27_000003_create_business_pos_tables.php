<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CATALOG_INDEXES = [
        'pos_catalog_name' => ['tenant_id', 'active', 'name', 'id'],
        'pos_catalog_category' => ['tenant_id', 'active', 'category', 'name', 'id'],
    ];

    public function up(): void
    {
        foreach (self::CATALOG_INDEXES as $name => $columns) {
            Schema::whenTableDoesntHaveIndex('billing_items', $name, fn (Blueprint $table) => $table->index($columns, $name));
        }

        $this->createTable('pos_settings', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('cashier_discount_bps')->default(0);
            $table->string('return_policy', 500)->nullable();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        $this->createTable('pos_counters', function (Blueprint $table): void {
            $table->id();
            $this->location($table);
            $this->warehouse($table, 'counter');
            $table->string('code', 32);
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->unsignedTinyInteger('paper_mm')->default(80);
            $table->string('receipt_header', 500)->nullable();
            $table->string('receipt_footer', 500)->nullable();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'branch_id', 'id'], 'pos_counter_scope');
            $table->index(['tenant_id', 'branch_id', 'active']);
        });

        $this->createTable('pos_counter_assignments', function (Blueprint $table): void {
            $this->counter($table, 'assignment');
            $table->unsignedBigInteger('membership_id');
            $table->foreign(['tenant_id', 'membership_id'], 'pos_assignment_member_fk')
                ->references(['tenant_id', 'id'])->on('tenant_memberships')->cascadeOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->primary(['counter_id', 'membership_id']);
        });

        $this->createTable('pos_shifts', function (Blueprint $table): void {
            $table->id();
            $this->counter($table, 'shift');
            $this->warehouse($table, 'shift');
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('opening_minor');
            $table->bigInteger('expected_minor')->nullable();
            $table->unsignedBigInteger('counted_minor')->nullable();
            $table->bigInteger('difference_minor')->nullable();
            $table->string('closing_notes', 500)->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('open_counter_id')->nullable()->virtualAs('case when closed_at is null then counter_id else null end');
            $table->unsignedBigInteger('open_cashier_id')->nullable()->virtualAs('case when closed_at is null then cashier_id else null end');
            $table->unique(['tenant_id', 'open_counter_id']);
            $table->unique(['tenant_id', 'open_cashier_id']);
            $table->unique(['tenant_id', 'branch_id', 'counter_id', 'id'], 'pos_shift_scope');
            $table->index(['tenant_id', 'branch_id', 'closed_at']);
            $table->index(['tenant_id', 'cashier_id', 'opened_at']);
        });

        $this->createTable('pos_holds', function (Blueprint $table): void {
            $table->id();
            $this->counter($table, 'hold');
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $this->customer($table, 'hold');
            $table->char('place_of_supply', 2)->nullable();
            $table->uuid('request_key');
            $table->char('request_hash', 64);
            $table->string('reference', 24);
            $table->enum('status', ['held', 'cancelled', 'sold'])->default('held');
            $table->string('label', 120)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_key']);
            $table->unique(['tenant_id', 'reference']);
            $table->unique(['tenant_id', 'branch_id', 'counter_id', 'id'], 'pos_hold_scope');
            $table->index(['tenant_id', 'branch_id', 'counter_id', 'status']);
        });

        $this->createTable('pos_hold_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('counter_id');
            $table->unsignedBigInteger('hold_id');
            $table->unsignedBigInteger('item_id');
            $table->unsignedInteger('quantity_milli');
            $table->enum('discount_type', ['none', 'fixed', 'percent']);
            $table->unsignedBigInteger('discount_input');
            $table->unique(['hold_id', 'item_id']);
            $table->foreign(['tenant_id', 'branch_id', 'counter_id', 'hold_id'], 'pos_hold_line_parent_fk')
                ->references(['tenant_id', 'branch_id', 'counter_id', 'id'])->on('pos_holds')->restrictOnDelete();
            $table->foreign(['tenant_id', 'item_id'], 'pos_hold_line_item_fk')
                ->references(['tenant_id', 'id'])->on('billing_items')->restrictOnDelete();
        });

        $this->createTable('pos_discount_approvals', function (Blueprint $table): void {
            $table->id();
            $this->shift($table, 'approval');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reason', 500);
            $table->char('quote_hash', 64);
            $table->unsignedBigInteger('discount_minor');
            $table->unsignedBigInteger('total_minor');
            $table->json('lines');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['shift_id', 'quote_hash']);
            $table->unique(['tenant_id', 'branch_id', 'counter_id', 'shift_id', 'id'], 'pos_approval_scope');
        });

        $this->createTable('pos_transactions', function (Blueprint $table): void {
            $table->id();
            $this->shift($table, 'transaction');
            $this->warehouse($table, 'transaction');
            $table->unsignedBigInteger('invoice_id')->unique();
            $table->unsignedBigInteger('hold_id')->nullable()->unique();
            $table->unsignedBigInteger('approval_id')->nullable()->unique();
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $table->uuid('request_key');
            $table->char('request_hash', 64);
            $table->date('sale_date');
            $table->unsignedBigInteger('cash_tendered_minor');
            $table->unsignedBigInteger('cash_change_minor');
            $table->json('receipt_settings');
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'request_key']);
            $table->unique(['tenant_id', 'branch_id', 'invoice_id'], 'pos_tx_scope');
            $table->index(['tenant_id', 'branch_id', 'sale_date']);
            $table->index(['tenant_id', 'counter_id', 'sale_date']);
            $table->index(['tenant_id', 'cashier_id', 'sale_date']);
            $this->invoice($table, 'transaction');
            $table->foreign(['tenant_id', 'branch_id', 'counter_id', 'hold_id'], 'pos_tx_hold_fk')
                ->references(['tenant_id', 'branch_id', 'counter_id', 'id'])->on('pos_holds')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id', 'counter_id', 'shift_id', 'approval_id'], 'pos_tx_approval_fk')
                ->references(['tenant_id', 'branch_id', 'counter_id', 'shift_id', 'id'])->on('pos_discount_approvals')->restrictOnDelete();
        });

        $this->createTable('pos_refunds', function (Blueprint $table): void {
            $table->id();
            $this->shift($table, 'refund', nullable: true);
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('original_payment_id');
            $table->unsignedBigInteger('ledger_payment_id')->unique();
            $table->unsignedBigInteger('credit_note_id');
            $table->foreignId('approved_by')->constrained('users')->restrictOnDelete();
            $table->uuid('request_key');
            $table->char('request_hash', 64);
            $table->unsignedBigInteger('amount_minor');
            $table->string('method', 14);
            $table->string('reason', 500);
            $table->date('refund_date');
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'branch_id', 'refund_date']);
            $table->unique(['tenant_id', 'branch_id', 'counter_id', 'shift_id', 'id'], 'pos_refund_scope');
            $table->foreign(['tenant_id', 'branch_id', 'invoice_id'], 'pos_refund_transaction_fk')
                ->references(['tenant_id', 'branch_id', 'invoice_id'])->on('pos_transactions')->restrictOnDelete();
            foreach (['original_payment_id' => 'original', 'ledger_payment_id' => 'ledger'] as $column => $key) {
                $table->foreign(['tenant_id', 'invoice_id', $column], "pos_refund_{$key}_fk")
                    ->references(['tenant_id', 'invoice_id', 'id'])->on('sales_payments')->restrictOnDelete();
            }
            $table->foreign(['tenant_id', 'invoice_id', 'credit_note_id'], 'pos_refund_credit_fk')
                ->references(['tenant_id', 'invoice_id', 'id'])->on('sales_credit_notes')->restrictOnDelete();
        });

        $this->createTable('pos_cash_movements', function (Blueprint $table): void {
            $table->id();
            $this->shift($table, 'cash');
            $table->enum('kind', ['sale', 'refund', 'cash_in', 'cash_out']);
            $table->bigInteger('amount_minor');
            $table->unsignedBigInteger('invoice_id')->nullable()->unique();
            $this->invoice($table, 'cash');
            $table->unsignedBigInteger('refund_id')->nullable()->unique();
            $table->foreign(['tenant_id', 'branch_id', 'counter_id', 'shift_id', 'refund_id'], 'pos_cash_refund_fk')
                ->references(['tenant_id', 'branch_id', 'counter_id', 'shift_id', 'id'])->on('pos_refunds')->restrictOnDelete();
            $table->uuid('request_key')->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['shift_id', 'kind']);
        });

        $this->createTable('pos_returns', function (Blueprint $table): void {
            $table->id();
            $this->counter($table, 'return');
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('credit_note_id')->nullable()->unique();
            $table->unsignedBigInteger('inventory_return_id')->nullable()->unique();
            $table->uuid('request_key');
            $table->char('request_hash', 64);
            $table->enum('disposition', ['financial', 'received', 'restock']);
            $table->string('reason', 500);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'request_key']);
            $table->unique(['tenant_id', 'invoice_id', 'id']);
            $table->foreign(['tenant_id', 'branch_id', 'invoice_id'], 'pos_return_tx_fk')
                ->references(['tenant_id', 'branch_id', 'invoice_id'])->on('pos_transactions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'invoice_id', 'credit_note_id'], 'pos_return_credit_fk')
                ->references(['tenant_id', 'invoice_id', 'id'])->on('sales_credit_notes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'invoice_id', 'inventory_return_id'], 'pos_return_inventory_fk')
                ->references(['tenant_id', 'invoice_id', 'id'])->on('inventory_sales_returns')->restrictOnDelete();
        });

        $this->createTable('pos_return_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('return_id');
            $table->unsignedBigInteger('invoice_line_id');
            $table->unsignedInteger('quantity_milli');
            $table->primary(['return_id', 'invoice_line_id']);
            $table->foreign(['tenant_id', 'invoice_id', 'return_id'], 'pos_return_line_parent_fk')
                ->references(['tenant_id', 'invoice_id', 'id'])->on('pos_returns')->restrictOnDelete();
            $table->foreign(['tenant_id', 'invoice_id', 'invoice_line_id'], 'pos_return_line_invoice_fk')
                ->references(['tenant_id', 'invoice_id', 'id'])->on('sales_invoice_lines')->restrictOnDelete();
        });
    }

    private function createTable(string $name, Closure $define): void
    {
        if (! Schema::hasTable($name)) {
            Schema::create($name, $define);

            return;
        }

        // MySQL can commit CREATE TABLE before its indexes and foreign keys are added.
        $blueprint = new Blueprint(Schema::getConnection(), $name);
        $blueprint->create();
        $define($blueprint);

        // Compiling the blueprint resolves the indexes declared fluently on columns.
        $blueprint->toSql();

        $indexes = Schema::getIndexListing($name);
        $foreignKeys = array_column(Schema::getForeignKeys($name), 'name');

        foreach ($blueprint->getCommands() as $command) {
            $command->shouldBeSkipped = match ($command->name) {
                'index', 'unique' => in_array($command->index, $indexes, true),
                'foreign' => in_array($command->index, $foreignKeys, true),
                default => true,
            };
        }

        $blueprint->build();
    }

    private function location(Blueprint $table): void
    {
        $table->unsignedBigInteger('tenant_id');
        $table->unsignedBigInteger('branch_id');
    }

    private function warehouse(Blueprint $table, string $key): void
    {
        $table->unsignedBigInteger('warehouse_id');
        $table->foreign(['tenant_id', 'branch_id', 'warehouse_id'], "pos_{$key}_warehouse_fk")
            ->references(['tenant_id', 'branch_id', 'id'])->on('inventory_warehouses')->restrictOnDelete();
    }

    private function counter(Blueprint $table, string $key): void
    {
        $this->location($table);
        $table->unsignedBigInteger('counter_id');
        $table->foreign(['tenant_id', 'branch_id', 'counter_id'], "pos_{$key}_counter_fk")
            ->references(['tenant_id', 'branch_id', 'id'])->on('pos_counters')->restrictOnDelete();
    }

    private function shift(Blueprint $table, string $key, bool $nullable = false): void
    {
        $this->counter($table, $key);
        $table->unsignedBigInteger('shift_id')->nullable($nullable);
        $table->foreign(['tenant_id', 'branch_id', 'counter_id', 'shift_id'], "pos_{$key}_shift_fk")
            ->references(['tenant_id', 'branch_id', 'counter_id', 'id'])->on('pos_shifts')->restrictOnDelete();
    }

    private function customer(Blueprint $table, string $key): void
    {
        $table->foreign(['tenant_id', 'customer_id'], "pos_{$key}_customer_fk")
            ->references(['tenant_id', 'id'])->on('tenant_customers')->restrictOnDelete();
    }

    private function invoice(Blueprint $table, string $key): void
    {
        $table->foreign(['tenant_id', 'branch_id', 'invoice_id'], "pos_{$key}_invoice_fk")
            ->references(['tenant_id', 'branch_id', 'id'])->on('sales_invoices')->restrictOnDelete();
    }

    public function down(): void
    {
        foreach (['pos_return_lines', 'pos_returns', 'pos_cash_movements', 'pos_refunds', 'pos_transactions', 'pos_discount_approvals', 'pos_hold_lines',
            'pos_holds', 'pos_shifts', 'pos_counter_assignments', 'pos_counters', 'pos_settings'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (array_keys(self::CATALOG_INDEXES) as $name) {
            Schema::whenTableHasIndex('billing_items', $name, fn (Blueprint $table) => $table->dropIndex($name));
        }
    }
};
