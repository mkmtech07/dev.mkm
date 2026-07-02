<?php

namespace Tests\Feature\Admin;

use App\Models\FollowUpMessageTemplate;
use App\Models\Lead;
use App\Models\Proposal;
use App\Models\ServicePackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FollowUpMessageTemplateManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_follow_up_template_management(): void
    {
        $template = FollowUpMessageTemplate::create($this->validTemplateData());

        $this->get(route('admin.follow-up-templates.index'))->assertRedirect(route('login'));
        $this->get(route('admin.follow-up-templates.show', $template))->assertRedirect(route('login'));
        $this->post(route('admin.follow-up-templates.store'), $this->validTemplateData())->assertRedirect(route('login'));
    }

    public function test_admin_can_manage_preview_render_duplicate_toggle_and_delete_templates(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.follow-up-templates.create'))
            ->assertOk()
            ->assertSee('Template Information');

        $this->actingAs($admin)
            ->post(route('admin.follow-up-templates.store'), $this->validTemplateData([
                'slug' => '',
                'message' => 'Hello {client_name}, pricing: {pricing_link}',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $template = FollowUpMessageTemplate::firstOrFail();
        $this->assertSame('first-contact-message', $template->slug);
        $this->assertContains('client_name', $template->variables);
        $this->assertContains('pricing_link', $template->variables);
        $this->assertSame($admin->id, $template->created_by);

        $this->actingAs($admin)
            ->get(route('admin.follow-up-templates.index', ['search' => 'First', 'type' => 'first_contact']))
            ->assertOk()
            ->assertSee('First Contact Message');

        $this->actingAs($admin)
            ->get(route('admin.follow-up-templates.preview', $template))
            ->assertOk()
            ->assertSee('Rahul Sharma');

        $this->actingAs($admin)
            ->postJson(route('admin.follow-up-templates.render'), [
                'template_id' => $template->id,
                'context_type' => 'manual',
                'client_phone' => '9876543210',
                'data' => ['client_name' => 'Asha Patel'],
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Hello Asha Patel, pricing: '.url('/pricing'))
            ->assertJsonPath('whatsapp_url', 'https://wa.me/919876543210?text=Hello%20Asha%20Patel%2C%20pricing%3A%20'.rawurlencode(url('/pricing')));

        $this->actingAs($admin)
            ->put(route('admin.follow-up-templates.update', $template), $this->validTemplateData([
                'name' => 'Updated Follow-up',
                'slug' => $template->slug,
                'status' => '0',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.follow-up-templates.show', $template));
        $this->assertFalse($template->refresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.follow-up-templates.toggle-status', $template))
            ->assertSessionHas('success');
        $this->assertTrue($template->refresh()->status);

        $this->actingAs($admin)
            ->post(route('admin.follow-up-templates.duplicate', $template))
            ->assertSessionHas('success');
        $this->assertSame(2, FollowUpMessageTemplate::count());
        $this->assertFalse(FollowUpMessageTemplate::where('name', 'Updated Follow-up Copy')->firstOrFail()->status);

        $this->actingAs($admin)
            ->delete(route('admin.follow-up-templates.destroy', $template))
            ->assertRedirect(route('admin.follow-up-templates.index'));
        $this->assertSoftDeleted($template);
    }

    public function test_lead_and_proposal_follow_up_pages_render_context_messages(): void
    {
        $admin = User::factory()->create();
        $package = ServicePackage::create([
            'name' => 'Business Website Package',
            'slug' => 'business-website-package',
            'type' => 'website',
            'price_label' => 'Rs. 14,999',
            'starting_price' => 14999,
            'currency' => 'INR',
            'features' => [['text' => 'Admin panel', 'included' => true]],
            'timeline' => '7-10 days',
            'status' => true,
        ]);
        $leadTemplate = FollowUpMessageTemplate::create($this->validTemplateData([
            'name' => 'Lead Package Follow-up',
            'slug' => 'lead-package-follow-up',
            'type' => 'first_contact',
            'message' => 'Hello {client_name}, package: {package_name} at {package_price}.',
        ]));
        $proposalTemplate = FollowUpMessageTemplate::create($this->validTemplateData([
            'name' => 'Proposal Follow-up',
            'slug' => 'proposal-follow-up',
            'type' => 'proposal_followup',
            'message' => 'Hello {client_name}, proposal {proposal_no} total {proposal_total} valid till {proposal_validity_date}.',
        ]));
        $lead = Lead::create([
            'name' => 'Rahul Sharma',
            'email' => 'rahul@example.test',
            'phone' => '9876543210',
            'company_name' => 'Sharma Traders',
            'subject' => 'Need website',
            'message' => 'Need a website demo.',
            'package_id' => $package->id,
            'source' => 'demo_request',
            'status' => 'new',
            'priority' => 'medium',
            'status_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.leads.show', $lead))
            ->assertOk()
            ->assertSee('Follow-up Message');

        $this->actingAs($admin)
            ->get(route('admin.leads.follow-up', ['lead' => $lead, 'template_id' => $leadTemplate->id]))
            ->assertOk()
            ->assertSee('Hello Rahul Sharma, package: Business Website Package at Rs. 14,999.');

        $this->actingAs($admin)
            ->postJson(route('admin.follow-up-templates.render'), [
                'template_id' => $leadTemplate->id,
                'context_type' => 'lead',
                'context_id' => $lead->id,
                'client_phone' => $lead->phone,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Hello Rahul Sharma, package: Business Website Package at Rs. 14,999.')
            ->assertJsonPath('whatsapp_url', 'https://wa.me/919876543210?text=Hello%20Rahul%20Sharma%2C%20package%3A%20Business%20Website%20Package%20at%20Rs.%2014%2C999.');

        $proposal = Proposal::create([
            'proposal_no' => 'PROP-202607-0001',
            'lead_id' => $lead->id,
            'client_name' => 'Rahul Sharma',
            'client_business_name' => 'Sharma Traders',
            'client_phone' => '9876543210',
            'client_email' => 'rahul@example.test',
            'project_type' => 'Business Website',
            'title' => 'Business Website Proposal',
            'subtotal' => 14999,
            'total_amount' => 14999,
            'currency' => 'INR',
            'validity_date' => now()->addDays(15)->toDateString(),
            'status' => 'draft',
        ]);
        $proposal->items()->create([
            'package_id' => $package->id,
            'title' => 'Business Website Package',
            'quantity' => 1,
            'unit_price' => 14999,
            'total_price' => 14999,
            'sort_order' => 0,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.proposals.show', $proposal))
            ->assertOk()
            ->assertSee('Follow-up Message');

        $this->actingAs($admin)
            ->get(route('admin.proposals.follow-up', ['proposal' => $proposal, 'template_id' => $proposalTemplate->id]))
            ->assertOk()
            ->assertSee('proposal PROP-202607-0001 total INR 14,999.00');

        $this->actingAs($admin)
            ->postJson(route('admin.follow-up-templates.render'), [
                'template_id' => $proposalTemplate->id,
                'context_type' => 'proposal',
                'context_id' => $proposal->id,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Hello Rahul Sharma, proposal PROP-202607-0001 total INR 14,999.00 valid till '.$proposal->validity_date->format('d M Y').'.');
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function validTemplateData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'First Contact Message',
            'slug' => 'first-contact-message',
            'type' => 'first_contact',
            'subject' => 'First contact',
            'message' => 'Hello {client_name}, this is {site_name}.',
            'variables' => "client_name\nsite_name",
            'status' => '1',
            'sort_order' => 1,
        ], $overrides);
    }
}
