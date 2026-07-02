<?php

namespace Tests\Feature\Admin;

use App\Models\ClientProject;
use App\Models\ClientProjectNote;
use App\Models\ClientProjectTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientProjectManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_project_delivery_flow(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->post(route('admin.client-projects.store'), [
            'client_name' => 'Acme Owner',
            'client_business_name' => 'Acme Stores',
            'client_phone' => '9876543210',
            'client_email' => 'owner@example.test',
            'project_title' => 'Acme Website Delivery',
            'project_type' => 'Business Website',
            'package_name' => 'Business Website Package',
            'project_summary' => 'Website delivery with pages, SEO, and enquiry form.',
            'current_stage' => 'proposal_accepted',
            'priority' => 'high',
            'total_amount' => '20000',
            'advance_amount' => '5000',
            'paid_amount' => '8000',
            'start_date' => today()->toDateString(),
            'expected_delivery_date' => today()->addDays(10)->toDateString(),
            'demo_url' => 'https://demo.example.test/acme',
            'create_default_tasks' => '1',
        ])->assertSessionHasNoErrors()
            ->assertRedirect();

        $project = ClientProject::withoutTenant()->firstOrFail();
        $this->assertStringStartsWith('PRJ-'.now()->format('Ym').'-', $project->project_no);
        $this->assertSame('partial_paid', $project->payment_status);
        $this->assertSame('12000.00', (string) $project->due_amount);
        $this->assertSame(21, ClientProjectTask::query()->where('client_project_id', $project->id)->count());

        $this->actingAs($admin)->get(route('admin.client-projects.show', $project))
            ->assertOk()
            ->assertSee('Acme Website Delivery')
            ->assertSee('Delivery Checklist');

        $this->actingAs($admin)->patch(route('admin.client-projects.change-stage', $project), [
            'stage' => 'demo_sent',
            'stage_note' => 'Demo link shared with client.',
        ])->assertSessionHas('success');

        $project->refresh();
        $this->assertSame('demo_sent', $project->current_stage);
        $this->assertTrue($project->stageLogs()->where('to_stage', 'demo_sent')->exists());

        $this->actingAs($admin)->post(route('admin.client-projects.add-task', $project), [
            'title' => 'Final QA',
            'description' => 'Run final desktop and mobile checks.',
            'stage' => 'final_delivery',
            'status' => 'in_progress',
            'due_date' => today()->addDays(3)->toDateString(),
            'sort_order' => 99,
        ])->assertSessionHas('success');

        $task = ClientProjectTask::query()->where('client_project_id', $project->id)->where('title', 'Final QA')->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.client-projects.update-task', [$project, $task]), [
            'title' => 'Final QA',
            'description' => 'Checks completed.',
            'stage' => 'final_delivery',
            'status' => 'completed',
            'due_date' => today()->addDays(3)->toDateString(),
            'sort_order' => 99,
        ])->assertSessionHas('success');

        $this->assertSame('completed', $task->fresh()->status);
        $this->assertNotNull($task->fresh()->completed_at);

        $this->actingAs($admin)->post(route('admin.client-projects.add-note', $project), [
            'note_type' => 'delivery',
            'note' => 'Client requested one final banner change.',
        ])->assertSessionHas('success');

        $this->assertSame(1, ClientProjectNote::query()->where('client_project_id', $project->id)->count());

        $this->actingAs($admin)->get(route('admin.client-projects.print', $project))
            ->assertOk()
            ->assertSee('Project')
            ->assertSee('Acme Website Delivery');

        $this->actingAs($admin)->patch(route('admin.client-projects.mark-completed', $project))
            ->assertSessionHas('success');

        $project->refresh();
        $this->assertSame('completed', $project->status);
        $this->assertSame('completed', $project->current_stage);
        $this->assertNotNull($project->completed_at);
    }
}
