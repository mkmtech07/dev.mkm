<?php

namespace Tests\Feature\Admin;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantInvoice;
use App\Models\TenantPayment;
use App\Models\TenantSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_create_update_and_delete_recalculate_subscription_totals(): void
    {
        $admin = User::factory()->create();
        [$tenant, $subscription] = $this->subscriptionFixture();

        $this->actingAs($admin)->post(route('admin.tenant-payments.store'), [
            'tenant_id' => $tenant->id,
            'tenant_subscription_id' => $subscription->id,
            'amount' => 400,
            'payment_method' => 'cash',
            'payment_date' => today()->toDateString(),
            'payment_status' => 'completed',
        ])->assertSessionHasNoErrors();

        $payment = TenantPayment::firstOrFail();
        $this->assertSame('400.00', $subscription->fresh()->paid_amount);
        $this->assertSame('600.00', $subscription->fresh()->due_amount);
        $this->assertSame('partial', $subscription->fresh()->payment_status);

        $this->actingAs($admin)->put(route('admin.tenant-payments.update', $payment), [
            'tenant_id' => $tenant->id,
            'tenant_subscription_id' => $subscription->id,
            'amount' => 1000,
            'payment_method' => 'upi',
            'payment_date' => today()->toDateString(),
            'payment_status' => 'completed',
        ])->assertSessionHasNoErrors();

        $this->assertSame('1000.00', $subscription->fresh()->paid_amount);
        $this->assertSame('0.00', $subscription->fresh()->due_amount);
        $this->assertSame('paid', $subscription->fresh()->payment_status);

        $this->actingAs($admin)->delete(route('admin.tenant-payments.destroy', $payment->fresh()))
            ->assertRedirect(route('admin.tenant-payments.index'));

        $this->assertSame('0.00', $subscription->fresh()->paid_amount);
        $this->assertSame('1000.00', $subscription->fresh()->due_amount);
        $this->assertSame('unpaid', $subscription->fresh()->payment_status);
    }

    public function test_renewal_creates_new_subscription_without_changing_tenant_status_or_demo_expiry(): void
    {
        $admin = User::factory()->create();
        [$tenant, $subscription, $plan] = $this->subscriptionFixture([
            'status' => 'overdue',
            'end_date' => today()->subDay(),
            'due_amount' => 1000,
        ]);
        $tenant->update(['status' => Tenant::STATUS_ACTIVE, 'demo_expires_at' => now()->addDays(3)]);
        $originalExpiry = $tenant->fresh()->demo_expires_at?->toDateTimeString();

        $this->actingAs($admin)->post(route('admin.tenant-subscriptions.renew', $subscription), [
            'subscription_plan_id' => $plan->id,
            'start_date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertSame('expired', $subscription->fresh()->status);
        $this->assertSame(2, TenantSubscription::where('tenant_id', $tenant->id)->count());
        $this->assertSame(Tenant::STATUS_ACTIVE, $tenant->fresh()->status);
        $this->assertSame($originalExpiry, $tenant->fresh()->demo_expires_at?->toDateTimeString());
    }

    public function test_invoice_print_page_renders_for_admin(): void
    {
        $admin = User::factory()->create();
        [$tenant, $subscription] = $this->subscriptionFixture();
        $invoice = TenantInvoice::create([
            'tenant_id' => $tenant->id,
            'tenant_subscription_id' => $subscription->id,
            'invoice_number' => 'INV-TEST-001',
            'invoice_date' => today(),
            'due_date' => today()->addDays(7),
            'subtotal' => 1000,
            'total' => 1000,
            'due_amount' => 1000,
            'status' => 'unpaid',
        ]);

        $this->actingAs($admin)->get(route('admin.tenant-invoices.print', $invoice))
            ->assertOk()
            ->assertSee('INV-TEST-001')
            ->assertSee($tenant->name);
    }

    public function test_plan_crud_and_tenant_subscription_summary_render(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->post(route('admin.subscription-plans.store'), [
            'name' => 'Starter Plan',
            'slug' => 'starter-plan',
            'price' => 999,
            'billing_cycle' => 'monthly',
            'duration_days' => 30,
            'features' => ['Manual billing', 'Client dashboard'],
            'status' => '1',
            'sort_order' => 1,
        ])->assertSessionHasNoErrors();

        $plan = SubscriptionPlan::where('slug', 'starter-plan')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.subscription-plans.update', $plan), [
            'name' => 'Starter Plus',
            'slug' => 'starter-plus',
            'price' => 1299,
            'billing_cycle' => 'monthly',
            'duration_days' => 30,
            'features' => ['Manual billing'],
            'status' => '1',
            'sort_order' => 2,
        ])->assertSessionHasNoErrors();

        $tenant = Tenant::create([
            'name' => 'Summary Client',
            'slug' => 'summary-client',
            'status' => Tenant::STATUS_ACTIVE,
            'is_demo' => true,
        ]);
        TenantSubscription::create([
            'tenant_id' => $tenant->id,
            'subscription_plan_id' => $plan->fresh()->id,
            'subscription_number' => 'SUB-SUMMARY-001',
            'start_date' => today(),
            'end_date' => today()->addMonth(),
            'amount' => 1299,
            'total_amount' => 1299,
            'due_amount' => 1299,
            'status' => 'due',
            'payment_status' => 'unpaid',
        ]);

        $this->actingAs($admin)->get(route('admin.tenants.show', $tenant))
            ->assertOk()
            ->assertSee('Subscription')
            ->assertSee('Starter Plus')
            ->assertSee('Add payment');

        $this->actingAs($admin)->delete(route('admin.subscription-plans.destroy', $plan->fresh()))
            ->assertRedirect(route('admin.subscription-plans.index'));
        $this->assertSoftDeleted('subscription_plans', ['id' => $plan->id]);
    }

    /** @param array<string, mixed> $subscriptionOverrides @return array{0: Tenant, 1: TenantSubscription, 2: SubscriptionPlan} */
    private function subscriptionFixture(array $subscriptionOverrides = []): array
    {
        $tenant = Tenant::create([
            'name' => 'Acme Client',
            'slug' => 'acme-client',
            'status' => Tenant::STATUS_ACTIVE,
            'is_demo' => true,
        ]);
        $plan = SubscriptionPlan::create([
            'name' => 'Basic Plan',
            'slug' => 'basic-plan',
            'price' => 1000,
            'billing_cycle' => 'monthly',
            'status' => true,
        ]);
        $subscription = TenantSubscription::create(array_merge([
            'tenant_id' => $tenant->id,
            'subscription_plan_id' => $plan->id,
            'subscription_number' => 'SUB-TEST-001',
            'start_date' => today(),
            'end_date' => today()->addMonth(),
            'amount' => 1000,
            'total_amount' => 1000,
            'paid_amount' => 0,
            'due_amount' => 1000,
            'status' => 'active',
            'payment_status' => 'unpaid',
        ], $subscriptionOverrides));

        return [$tenant, $subscription, $plan];
    }
}
