<?php

namespace Tests\Feature\Admin;

use App\Models\AdminNotification;
use App\Models\ClientProject;
use App\Models\QaChecklistRun;
use App\Models\QaChecklistRunItem;
use App\Models\QaChecklistTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QaChecklistManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_templates_and_run_final_qa(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.qa-checklist-templates.store'), $this->templatePayload([
                'name' => 'Business Website Final QA',
                'slug' => '',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $template = QaChecklistTemplate::with('items')->firstOrFail();
        $this->assertSame('business-website-final-qa', $template->slug);
        $this->assertCount(2, $template->items);

        $this->actingAs($admin)
            ->get(route('admin.qa-checklist-templates.show', $template))
            ->assertOk()
            ->assertSee('Frontend Pages');

        $this->actingAs($admin)
            ->post(route('admin.qa-checklist-templates.duplicate', $template))
            ->assertSessionHas('success');
        $this->assertSame(2, QaChecklistTemplate::count());

        $this->actingAs($admin)
            ->post(route('admin.qa-checklist-runs.store'), [
                'qa_checklist_template_id' => $template->id,
                'title' => 'Final QA - Acme Website',
                'project_name' => 'Acme Website',
                'website_url' => 'https://example.test',
                'admin_url' => 'https://example.test/admin',
                'client_name' => 'Acme Owner',
                'business_name' => 'Acme Stores',
                'status' => 'draft',
                'final_notes' => 'Ready for final checks.',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $run = QaChecklistRun::with('items')->firstOrFail();
        $this->assertStringStartsWith('QA-'.now()->format('Ym').'-', $run->run_no);
        $this->assertSame($template->id, $run->qa_checklist_template_id);
        $this->assertSame(2, $run->total_items);
        $this->assertSame(2, $run->pending_items);
        $this->assertCount(2, $run->items);

        $failedItem = $run->items->first();
        $this->actingAs($admin)
            ->patch(route('admin.qa-checklist-runs.update-item', [$run, $failedItem]), [
                'status' => 'fail',
                'note' => 'Contact form returned validation error.',
                'fix_note' => 'Fix form submission.',
            ])
            ->assertSessionHas('success');

        $run->refresh();
        $this->assertSame('in_progress', $run->status);
        $this->assertSame(1, $run->failed_items);
        $this->assertSame(1, $run->pending_items);
        $this->assertTrue(AdminNotification::query()->where('module', 'qa_runs')->exists());

        $this->actingAs($admin)
            ->patch(route('admin.qa-checklist-runs.mark-needs-fix', $run))
            ->assertSessionHas('success');
        $this->assertSame('needs_fix', $run->refresh()->status);

        $failedItem->refresh();
        $this->actingAs($admin)
            ->patch(route('admin.qa-checklist-runs.update-item', [$run, $failedItem]), [
                'status' => 'pass',
                'note' => 'Retested successfully.',
                'fix_note' => '',
            ])
            ->assertSessionHas('success');

        $remainingItem = QaChecklistRunItem::query()->where('qa_checklist_run_id', $run->id)->whereKeyNot($failedItem->id)->firstOrFail();
        $this->actingAs($admin)
            ->patch(route('admin.qa-checklist-runs.update-item', [$run, $remainingItem]), [
                'status' => 'pass',
                'note' => 'Looks good.',
                'fix_note' => '',
            ])
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->patch(route('admin.qa-checklist-runs.mark-passed', $run))
            ->assertSessionHas('success');
        $this->assertSame('passed', $run->refresh()->status);
        $this->assertSame(2, $run->passed_items);

        $this->actingAs($admin)
            ->patch(route('admin.qa-checklist-runs.approve', $run))
            ->assertSessionHas('success');
        $this->assertSame('approved', $run->refresh()->status);
        $this->assertNotNull($run->approved_at);

        $this->actingAs($admin)
            ->get(route('admin.qa-checklist-runs.print', $run))
            ->assertOk()
            ->assertSee('Final QA Report')
            ->assertSee($run->run_no);
    }

    public function test_qa_run_can_be_created_from_project_tracker(): void
    {
        $admin = User::factory()->create();
        $template = QaChecklistTemplate::create([
            'name' => 'Project QA',
            'slug' => 'project-qa',
            'project_type' => 'business_website',
            'status' => true,
        ]);
        $template->items()->create([
            'category' => 'Admin Panel',
            'title' => 'Login works',
            'priority' => 'high',
            'sort_order' => 0,
            'is_required' => true,
        ]);
        $project = ClientProject::create([
            'client_name' => 'Project Client',
            'client_business_name' => 'Project Business',
            'project_title' => 'Project Website',
            'project_type' => 'Business Website',
            'current_stage' => 'final_delivery',
            'priority' => 'medium',
            'payment_status' => 'paid',
            'status' => 'active',
            'demo_url' => 'https://demo.example.test',
            'final_url' => 'https://project.example.test',
            'admin_url' => 'https://project.example.test/admin',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.qa-checklist-runs.create', ['client_project_id' => $project->id]))
            ->assertOk()
            ->assertSee('Project Website')
            ->assertSee('Project Client');

        $this->actingAs($admin)
            ->post(route('admin.qa-checklist-runs.store'), [
                'qa_checklist_template_id' => $template->id,
                'client_project_id' => $project->id,
                'title' => 'Final QA - Project Website',
                'project_name' => '',
                'website_url' => '',
                'admin_url' => '',
                'client_name' => '',
                'business_name' => '',
                'status' => 'draft',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $run = QaChecklistRun::firstOrFail();
        $this->assertSame($project->id, $run->client_project_id);
        $this->assertSame('Project Website', $run->project_name);
        $this->assertSame('https://project.example.test', $run->website_url);
        $this->assertSame('https://project.example.test/admin', $run->admin_url);
        $this->assertSame('Project Client', $run->client_name);
        $this->assertSame('Project Business', $run->business_name);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function templatePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'QA Template',
            'slug' => 'qa-template',
            'description' => 'Final delivery checklist.',
            'project_type' => 'business_website',
            'status' => '1',
            'sort_order' => 0,
            'items' => [
                [
                    'category' => 'Frontend Pages',
                    'title' => 'Home page opens properly',
                    'description' => 'Verify the homepage renders without layout issues.',
                    'priority' => 'medium',
                    'is_required' => '1',
                    'sort_order' => 0,
                ],
                [
                    'category' => 'Forms / Leads',
                    'title' => 'Contact form submits successfully',
                    'description' => 'Submit a test enquiry.',
                    'priority' => 'high',
                    'is_required' => '1',
                    'sort_order' => 1,
                ],
            ],
        ], $overrides);
    }
}
