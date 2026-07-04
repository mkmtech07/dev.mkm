<?php

namespace Tests\Feature\Admin;

use App\Models\ClientHandoverNote;
use App\Models\ClientProject;
use App\Models\QaChecklistRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientHandoverNoteManagementTest extends TestCase
{
    use RefreshDatabase;

    private int $outputBufferLevel = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->outputBufferLevel = ob_get_level();
    }

    protected function tearDown(): void
    {
        while (ob_get_level() > $this->outputBufferLevel) {
            ob_end_clean();
        }

        parent::tearDown();
    }

    public function test_admin_can_manage_client_handover_note_flow(): void
    {
        $admin = User::factory()->create();
        $project = ClientProject::create([
            'client_name' => 'Acme Owner',
            'client_business_name' => 'Acme Stores',
            'client_phone' => '9876543210',
            'client_email' => 'owner@example.test',
            'project_title' => 'Acme Website Delivery',
            'project_type' => 'Business Website',
            'current_stage' => 'completed',
            'priority' => 'medium',
            'payment_status' => 'paid',
            'total_amount' => 20000,
            'paid_amount' => 20000,
            'due_amount' => 0,
            'status' => 'completed',
            'demo_url' => 'https://demo.example.test/acme',
            'final_url' => 'https://acme.example.test',
            'admin_url' => 'https://acme.example.test/admin',
            'domain_name' => 'acme.example.test',
            'hosting_provider' => 'Example Hosting',
            'maintenance_start_date' => today()->toDateString(),
            'maintenance_end_date' => today()->addMonth()->toDateString(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.client-projects.show', $project))
            ->assertOk()
            ->assertSee('Create Handover Note');

        $this->actingAs($admin)
            ->get(route('admin.client-handover-notes.create', ['client_project_id' => $project->id]))
            ->assertOk()
            ->assertSee('Acme Website Delivery')
            ->assertSee('https://acme.example.test');

        $this->actingAs($admin)->post(route('admin.client-handover-notes.store'), [
            'client_project_id' => $project->id,
            'client_name' => 'Acme Owner',
            'client_business_name' => 'Acme Stores',
            'client_phone' => '9876543210',
            'client_email' => 'owner@example.test',
            'project_title' => 'Acme Website Delivery',
            'project_type' => 'Business Website',
            'website_url' => 'https://acme.example.test',
            'admin_url' => 'https://acme.example.test/admin',
            'demo_url' => 'https://demo.example.test/acme',
            'final_url' => 'https://acme.example.test',
            'domain_name' => 'acme.example.test',
            'hosting_provider' => 'Example Hosting',
            'admin_username' => 'admin',
            'admin_email' => 'admin@example.test',
            'password_note' => 'password: Secret123',
            'password_sent_separately' => '1',
            'delivered_features' => [
                ['name' => 'Admin dashboard', 'note' => 'Delivered'],
                ['name' => 'Contact form', 'note' => 'Tested'],
            ],
            'delivered_pages' => ['Home', 'About', 'Contact'],
            'login_instructions' => 'Open the admin URL and login.',
            'content_update_instructions' => 'Update pages from admin panel.',
            'backup_instructions' => 'Take backup before major changes.',
            'support_period' => '30 days',
            'support_start_date' => today()->toDateString(),
            'support_end_date' => today()->addMonth()->toDateString(),
            'maintenance_plan' => 'Basic support',
            'maintenance_terms' => 'Minor bug fixing included.',
            'payment_summary' => 'Paid in full.',
            'pending_items' => ['Client will provide final gallery photos'],
            'client_responsibilities' => ['Keep login details safe'],
            'security_notes' => 'Change password after first login.',
            'final_notes' => 'Ready for handover.',
            'status' => 'draft',
            'is_public_enabled' => '1',
        ])->assertSessionHasNoErrors()
            ->assertRedirect();

        $note = ClientHandoverNote::withoutTenant()->firstOrFail();
        $this->assertStringStartsWith('HND-'.now()->format('Ym').'-', $note->handover_no);
        $this->assertSame($project->id, $note->client_project_id);
        $this->assertStringNotContainsString('Secret123', (string) $note->password_note);
        $this->assertTrue($note->password_sent_separately);
        $this->assertTrue($note->is_public_enabled);
        $this->assertNotNull($note->public_token);

        QaChecklistRun::create([
            'client_project_id' => $project->id,
            'title' => 'Final QA - Acme',
            'project_name' => 'Acme Website Delivery',
            'website_url' => 'https://acme.example.test',
            'admin_url' => 'https://acme.example.test/admin',
            'client_name' => 'Acme Owner',
            'business_name' => 'Acme Stores',
            'status' => 'approved',
            'total_items' => 2,
            'passed_items' => 2,
            'pending_items' => 0,
        ]);

        $this->get(route('client-handover-notes.public.show', [$note->handover_no, $note->public_token]))
            ->assertOk()
            ->assertSee('Handover Note')
            ->assertSee('Acme Website Delivery')
            ->assertDontSee('Secret123');

        $this->actingAs($admin)->get(route('admin.client-handover-notes.show', $note))
            ->assertOk()
            ->assertSee('Final QA completed')
            ->assertSee('Acme Stores');

        $this->actingAs($admin)->get(route('admin.client-handover-notes.print', $note))
            ->assertOk()
            ->assertSee('Print / Save as PDF')
            ->assertSee($note->handover_no);

        $this->actingAs($admin)->patch(route('admin.client-handover-notes.mark-ready', $note))
            ->assertSessionHas('success');
        $this->assertSame('ready', $note->fresh()->status);

        $this->actingAs($admin)->patch(route('admin.client-handover-notes.mark-delivered', $note))
            ->assertSessionHas('success');
        $this->assertSame('delivered', $note->fresh()->status);
        $this->assertNotNull($note->fresh()->delivered_at);

        $this->actingAs($admin)->patch(route('admin.client-handover-notes.mark-accepted', $note))
            ->assertSessionHas('success');
        $this->assertSame('accepted', $note->fresh()->status);
        $this->assertNotNull($note->fresh()->accepted_at);

        $this->actingAs($admin)->post(route('admin.client-handover-notes.duplicate', $note))
            ->assertRedirect();
        $this->assertSame(2, ClientHandoverNote::withoutTenant()->count());

        $this->actingAs($admin)->delete(route('admin.client-handover-notes.destroy', $note))
            ->assertRedirect(route('admin.client-handover-notes.index'));
        $this->assertSoftDeleted('client_handover_notes', ['id' => $note->id]);
    }
}
