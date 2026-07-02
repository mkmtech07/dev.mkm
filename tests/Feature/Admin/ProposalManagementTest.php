<?php

namespace Tests\Feature\Admin;

use App\Models\Lead;
use App\Models\Proposal;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProposalManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_share_duplicate_status_and_delete_proposal(): void
    {
        $admin = User::factory()->create();
        $tenant = Tenant::query()->firstOrFail();
        $lead = Lead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Acme Owner',
            'email' => 'owner@example.test',
            'phone' => '9876543210',
            'company_name' => 'Acme Stores',
            'subject' => 'Billing software proposal',
            'message' => 'Need a quotation for billing software.',
            'source' => 'quote_request',
            'status' => 'new',
            'priority' => 'medium',
            'status_active' => true,
        ]);

        $this->actingAs($admin)->get(route('admin.proposals.create', ['lead_id' => $lead->id]))
            ->assertOk()
            ->assertSee('Acme Owner')
            ->assertSee('Billing software proposal');

        $this->actingAs($admin)->post(route('admin.proposals.store'), [
            'lead_id' => $lead->id,
            'tenant_id' => $tenant->id,
            'client_name' => 'Acme Owner',
            'client_business_name' => 'Acme Stores',
            'client_phone' => '9876543210',
            'client_email' => 'owner@example.test',
            'project_type' => 'Billing Software',
            'title' => 'Billing Software Proposal',
            'short_summary' => 'Quotation for billing software.',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'tax_type' => 'GST',
            'tax_percent' => 18,
            'advance_amount' => 10000,
            'currency' => 'INR',
            'status' => 'draft',
            'is_public' => '1',
            'items' => [
                ['title' => 'Billing Software', 'description' => 'Core billing platform', 'features' => "Invoices\nReports", 'quantity' => 2, 'unit_price' => 10000, 'sort_order' => 0],
                ['title' => 'Setup', 'description' => 'Deployment support', 'features' => 'Training', 'quantity' => 1, 'unit_price' => 5000, 'sort_order' => 1],
            ],
        ])->assertSessionHasNoErrors()
            ->assertRedirect();

        $proposal = Proposal::withoutTenant()->with('items')->firstOrFail();
        $this->assertStringStartsWith('PROP-'.now()->format('Ym').'-', $proposal->proposal_no);
        $this->assertSame('25000.00', $proposal->subtotal);
        $this->assertSame('2500.00', $proposal->discount_amount);
        $this->assertSame('4050.00', $proposal->tax_amount);
        $this->assertSame('26550.00', $proposal->total_amount);
        $this->assertSame('16550.00', $proposal->due_amount);
        $this->assertTrue($proposal->is_public);
        $this->assertNotNull($proposal->public_token);
        $this->assertCount(2, $proposal->items);

        $this->get(route('proposals.public.show', [$proposal->proposal_no, $proposal->public_token]))
            ->assertOk()
            ->assertSee('Billing Software Proposal')
            ->assertSee('Acme Owner');

        $this->actingAs($admin)->post(route('admin.proposals.duplicate', $proposal))
            ->assertRedirect();
        $this->assertSame(2, Proposal::count());

        $this->actingAs($admin)->patch(route('admin.proposals.mark-accepted', $proposal))
            ->assertSessionHas('success');
        $this->assertSame('accepted', $proposal->fresh()->status);
        $this->assertNotNull($proposal->fresh()->accepted_at);

        $this->actingAs($admin)->delete(route('admin.proposals.destroy', $proposal))
            ->assertRedirect(route('admin.proposals.index'));
        $this->assertSoftDeleted('proposals', ['id' => $proposal->id]);
    }
}
