<?php

namespace Tests\Feature\Admin;

use App\Models\ClientRequirement;
use App\Models\ClientRequirementFile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientRequirementManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_review_public_requirement_submission(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create();
        $tenant = Tenant::query()->firstOrFail();

        $this->actingAs($admin)->post(route('admin.client-requirements.store'), [
            'tenant_id' => $tenant->id,
            'client_name' => 'Acme Owner',
            'client_business_name' => 'Acme Stores',
            'client_phone' => '9876543210',
            'client_email' => 'owner@example.test',
            'business_type' => 'Retail',
            'project_type' => 'Business Website',
            'project_budget' => 'INR 25000',
            'expected_timeline' => '15 days',
            'is_public_enabled' => '1',
            'status' => 'sent',
        ])->assertSessionHasNoErrors()
            ->assertRedirect();

        $requirement = ClientRequirement::withoutTenant()->firstOrFail();
        $this->assertStringStartsWith('REQ-'.now()->format('Ym').'-', $requirement->requirement_no);
        $this->assertTrue($requirement->is_public_enabled);
        $this->assertNotNull($requirement->public_token);

        $this->get(route('client-requirements.public.show', $requirement->public_token))
            ->assertOk()
            ->assertSee('Project Requirement Form')
            ->assertSee('Acme Owner');

        $this->post(route('client-requirements.public.submit', $requirement->public_token), [
            'business_name' => 'Acme Stores',
            'business_description' => 'Retail and wholesale business.',
            'business_phone' => '9876543210',
            'business_email' => 'owner@example.test',
            'preferred_colors' => ['Blue', 'White'],
            'required_pages' => ['Home', 'About', 'Contact'],
            'services_list_text' => "Retail products\nBulk supply",
            'product_categories_text' => "Groceries\nHousehold",
            'social_links' => ['facebook' => 'https://facebook.example/acme'],
            'domain_status' => 'need_help',
            'hosting_status' => 'need_help',
            'special_features' => ['Contact form', 'WhatsApp button'],
            'additional_notes' => 'Need a clean website.',
            'confirmation' => '1',
            'logo' => UploadedFile::fake()->create('logo.png', 25, 'image/png'),
            'files' => [
                UploadedFile::fake()->create('brief.pdf', 100, 'application/pdf'),
            ],
        ])->assertSessionHasNoErrors()
            ->assertRedirect();

        $requirement->refresh();
        $this->assertSame('submitted', $requirement->status);
        $this->assertNotNull($requirement->submitted_at);
        $this->assertSame(['Home', 'About', 'Contact'], $requirement->required_pages);
        $this->assertCount(2, ClientRequirementFile::query()->where('client_requirement_id', $requirement->id)->get());

        $file = ClientRequirementFile::query()->where('file_type', 'attachment')->firstOrFail();
        Storage::disk('local')->assertExists($file->file_path);

        $this->actingAs($admin)->get(route('admin.client-requirements.files.download', [$requirement, $file]))
            ->assertOk();

        $this->actingAs($admin)->patch(route('admin.client-requirements.mark-reviewed', $requirement))
            ->assertSessionHas('success');
        $this->assertSame('reviewed', $requirement->fresh()->status);

        $this->actingAs($admin)->patch(route('admin.client-requirements.mark-completed', $requirement))
            ->assertSessionHas('success');
        $this->assertSame('completed', $requirement->fresh()->status);
        $this->assertNotNull($requirement->fresh()->completed_at);
    }
}
