<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_identities', function (Blueprint $table): void {
            $table->unsignedInteger('session_version')->default(1);
        });

        Schema::create('online_password_resets', function (Blueprint $table): void {
            $table->id();
            $this->identity($table, 'reset');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->unique(['tenant_id', 'identity_id'], 'on_reset_identity');
        });

        Schema::create('online_addresses', function (Blueprint $table): void {
            $table->id();
            $this->identity($table, 'address');
            $table->string('label', 80);
            $table->json('address');
            $table->boolean('default_billing')->default(false);
            $table->boolean('default_shipping')->default(false);
            $table->timestamps();
        });

        Schema::create('online_customer_link_events', function (Blueprint $table): void {
            $table->id();
            $this->identity($table, 'link');
            foreach (['customer_id', 'previous_customer_id'] as $column) {
                $table->unsignedBigInteger($column)->nullable($column === 'previous_customer_id');
                $table->foreign(['tenant_id', $column], 'on_link_'.$column.'_fk')
                    ->references(['tenant_id', 'id'])->on('tenant_customers')->restrictOnDelete();
            }
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('reason', 500);
            $table->timestamp('created_at');
        });

        Schema::create('online_payment_submissions', function (Blueprint $table): void {
            $table->id();
            $this->order($table, 'submission');
            $table->uuid('request_key');
            $table->string('method', 16);
            $table->string('reference', 120);
            $table->char('confirmed_reference_key', 64)->nullable();
            $table->string('evidence_path')->nullable();
            $table->unsignedBigInteger('submitted_minor');
            $table->unsignedBigInteger('confirmed_minor')->nullable();
            $table->string('status', 12);
            $table->string('verification_mode', 16)->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->date('receipt_date')->nullable();
            $table->unsignedBigInteger('settlement_account_id')->nullable();
            $table->foreign(['tenant_id', 'settlement_account_id'], 'on_submission_account_fk')
                ->references(['tenant_id', 'id'])->on('accounting_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('ledger_payment_id')->nullable()->unique();
            $table->foreign(['tenant_id', 'order_id', 'invoice_id'], 'on_pay_order_invoice_fk')
                ->references(['tenant_id', 'id', 'invoice_id'])->on('online_orders')->restrictOnDelete();
            $this->salePayment($table, 'ledger_payment_id', 'on_submission_billing_fk');
            $table->boolean('received_as_advance')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'order_id', 'id'], 'on_submission_scope');
            $table->unique(['tenant_id', 'order_id', 'request_key'], 'on_submission_request');
            $table->unique(['tenant_id', 'confirmed_reference_key'], 'on_submission_confirmed_ref');
            $table->index(['tenant_id', 'order_id', 'status'], 'on_submission_status');
        });

        Schema::table('online_return_requests', function (Blueprint $table): void {
            $table->dropUnique(['order_id']);
            $table->uuid('request_key')->nullable();
            $table->unique(['tenant_id', 'order_id', 'id'], 'on_return_scope');
            $table->unique(['tenant_id', 'order_id', 'request_key'], 'on_return_request');
        });

        Schema::create('online_payment_refunds', function (Blueprint $table): void {
            $table->id();
            $this->order($table, 'refund');
            foreach (['submission_id' => 'online_payment_submissions', 'return_id' => 'online_return_requests'] as $column => $parent) {
                $table->unsignedBigInteger($column)->nullable();
                $table->foreign(['tenant_id', 'order_id', $column], 'on_refund_'.$column.'_fk')
                    ->references(['tenant_id', 'order_id', 'id'])->on($parent)->restrictOnDelete();
            }
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->foreign(['tenant_id', 'order_id', 'invoice_id'], 'on_refund_order_invoice_fk')
                ->references(['tenant_id', 'id', 'invoice_id'])->on('online_orders')->restrictOnDelete();
            $table->unsignedBigInteger('original_payment_id')->nullable();
            $table->unsignedBigInteger('ledger_payment_id')->nullable()->unique();
            $this->salePayment($table, 'original_payment_id', 'on_refund_original_fk');
            $this->salePayment($table, 'ledger_payment_id', 'on_refund_billing_fk');
            $table->uuid('request_key');
            $table->string('method', 16);
            $table->string('reference', 120)->nullable();
            $table->char('reference_key', 64)->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->string('note', 500);
            $table->date('refund_date');
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'request_key'], 'on_refund_request');
            $table->unique(['tenant_id', 'reference_key'], 'on_refund_reference');
        });

        DB::table('online_return_requests as returns')->join('sales_payments as payment', 'payment.id', '=', 'returns.refund_payment_id')
            ->select('returns.id', 'returns.tenant_id', 'returns.order_id', 'returns.invoice_id', 'returns.original_payment_id',
                'returns.refund_payment_id', 'payment.request_key', 'payment.method', 'payment.amount_minor', 'payment.notes',
                'payment.payment_date', 'payment.created_by', 'payment.created_at')
            ->chunkById(200, function ($rows): void {
                DB::table('online_payment_refunds')->insert($rows->map(fn ($row) => [
                    'tenant_id' => $row->tenant_id, 'order_id' => $row->order_id, 'return_id' => $row->id,
                    'invoice_id' => $row->invoice_id, 'original_payment_id' => $row->original_payment_id,
                    'ledger_payment_id' => $row->refund_payment_id, 'request_key' => $row->request_key,
                    'method' => $row->method, 'amount_minor' => -$row->amount_minor, 'note' => $row->notes ?? 'Historical online refund',
                    'refund_date' => $row->payment_date, 'actor_id' => $row->created_by, 'created_at' => $row->created_at,
                ])->all());
            }, 'returns.id', 'id');
    }

    private function identity(Blueprint $table, string $key): void
    {
        $table->unsignedBigInteger('tenant_id');
        $table->unsignedBigInteger('identity_id');
        $table->foreign(['tenant_id', 'identity_id'], 'on_'.$key.'_identity_fk')
            ->references(['tenant_id', 'id'])->on('online_identities')->restrictOnDelete();
    }

    private function order(Blueprint $table, string $key): void
    {
        $table->unsignedBigInteger('tenant_id');
        $table->unsignedBigInteger('order_id');
        $table->foreign(['tenant_id', 'order_id'], 'on_'.$key.'_order_fk')
            ->references(['tenant_id', 'id'])->on('online_orders')->restrictOnDelete();
    }

    private function salePayment(Blueprint $table, string $column, string $key): void
    {
        $table->foreign(['tenant_id', 'invoice_id', $column], $key)
            ->references(['tenant_id', 'invoice_id', 'id'])->on('sales_payments')->restrictOnDelete();
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a pre-upgrade backup to roll back the online payment and return schema.');
    }
};
