<?php

namespace Tests\Feature\Admin;

use App\Models\Lead;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Proposal;
use App\Models\ServicePackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServicePackageManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_service_package_management(): void
    {
        $package = ServicePackage::create($this->validPackageData());

        $this->get(route('admin.service-packages.index'))->assertRedirect(route('login'));
        $this->get(route('admin.service-packages.show', $package))->assertRedirect(route('login'));
        $this->post(route('admin.service-packages.store'), $this->validPackageData())->assertRedirect(route('login'));
    }

    public function test_admin_can_manage_service_packages(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.service-packages.create'))
            ->assertOk()
            ->assertSee('Basic Info');

        $this->actingAs($admin)
            ->post(route('admin.service-packages.store'), $this->validPackageData([
                'slug' => '',
                'name' => 'Starter Website',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $package = ServicePackage::firstOrFail();
        $this->assertSame('starter-website', $package->slug);
        $this->assertSame('INR', $package->currency);
        $this->assertTrue($package->status);
        $this->assertSame(['Responsive website', 'Admin panel'], $package->featureTexts());

        $this->actingAs($admin)
            ->get(route('admin.service-packages.index', ['search' => 'Starter', 'type' => 'website']))
            ->assertOk()
            ->assertSee('Starter Website');

        $this->actingAs($admin)
            ->put(route('admin.service-packages.update', $package), $this->validPackageData([
                'name' => 'Business Website',
                'slug' => $package->slug,
                'status' => '0',
                'is_featured' => '1',
                'sort_order' => 3,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.service-packages.show', $package));

        $package->refresh();
        $this->assertSame('Business Website', $package->name);
        $this->assertFalse($package->status);
        $this->assertTrue($package->is_featured);

        $this->actingAs($admin)
            ->patch(route('admin.service-packages.toggle-status', $package))
            ->assertSessionHas('success');
        $this->assertTrue($package->refresh()->status);

        $this->actingAs($admin)
            ->post(route('admin.service-packages.sort'), [
                'packages' => [
                    ['id' => $package->id, 'sort_order' => 9],
                ],
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(9, $package->refresh()->sort_order);

        $this->actingAs($admin)
            ->post(route('admin.service-packages.duplicate', $package))
            ->assertSessionHas('success');
        $this->assertSame(2, ServicePackage::count());
        $this->assertFalse(ServicePackage::where('name', 'Business Website Copy')->firstOrFail()->status);

        $this->actingAs($admin)
            ->delete(route('admin.service-packages.destroy', $package))
            ->assertRedirect(route('admin.service-packages.index'));
        $this->assertSoftDeleted($package);
    }

    public function test_public_package_endpoint_and_page_blocks_use_active_packages(): void
    {
        ServicePackage::create($this->validPackageData([
            'name' => 'Hidden Package',
            'slug' => 'hidden-package',
            'status' => false,
            'sort_order' => 0,
        ]));
        $package = ServicePackage::create($this->validPackageData([
            'name' => 'CMS Package',
            'slug' => 'cms-package',
            'type' => 'cms',
            'is_featured' => true,
            'sort_order' => 1,
        ]));

        $this->getJson(route('frontend.service-packages.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'CMS Package')
            ->assertJsonPath('data.0.is_featured', true);

        $page = Page::create($this->pageData(['title' => 'Pricing', 'slug' => 'pricing']));
        PageBlock::create([
            'page_id' => $page->id,
            'title' => 'Pricing',
            'type' => 'pricing',
            'settings' => ['plans' => [['name' => 'Old static plan']]],
            'status' => true,
            'sort_order' => 1,
        ]);
        PageBlock::create([
            'page_id' => $page->id,
            'title' => 'Book Demo',
            'type' => 'contact_form',
            'settings' => ['form_type' => 'demo_request', 'requirements' => ['Old requirement']],
            'status' => true,
            'sort_order' => 2,
        ]);

        $this->getJson(route('frontend.pages.blocks.index', ['slug' => 'pricing']))
            ->assertOk()
            ->assertJsonPath('blocks.0.settings.plans.0.name', $package->name)
            ->assertJsonPath('blocks.1.settings.packages.0.id', $package->id)
            ->assertJsonPath('blocks.1.settings.requirements.0', $package->name);
    }

    public function test_package_can_be_attached_to_proposal_items_and_public_demo_leads(): void
    {
        $admin = User::factory()->create();
        $package = ServicePackage::create($this->validPackageData([
            'name' => 'Billing Software Package',
            'slug' => 'billing-software-package',
            'type' => 'billing',
            'starting_price' => 25000,
            'price_label' => 'Rs. 25,000',
        ]));

        $this->actingAs($admin)
            ->post(route('admin.proposals.store'), [
                'client_name' => 'Acme Owner',
                'client_email' => 'owner@example.test',
                'title' => 'Billing Software Proposal',
                'currency' => 'INR',
                'status' => 'draft',
                'items' => [
                    [
                        'package_id' => $package->id,
                        'title' => 'Billing Software Package',
                        'description' => 'Billing platform setup.',
                        'features' => "Invoices\nReports",
                        'quantity' => 1,
                        'unit_price' => 25000,
                        'sort_order' => 0,
                    ],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $proposal = Proposal::withoutTenant()->with('items')->firstOrFail();
        $this->assertSame($package->id, $proposal->items->first()->package_id);

        $this->postJson(route('frontend.leads.store'), [
            'name' => 'Demo Customer',
            'phone' => '+91 98765 43210',
            'email' => 'demo@example.test',
            'company_name' => 'City Clinic',
            'package_id' => $package->id,
            'subject' => 'Free demo request - Billing Software Package',
            'message' => "Package: Billing Software Package\nBusiness type: Clinic",
            'preferred_contact_method' => 'phone',
            'source' => 'demo_request',
        ])->assertCreated();

        $lead = Lead::firstOrFail();
        $this->assertSame($package->id, $lead->package_id);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function validPackageData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Starter Website Package',
            'slug' => 'starter-website-package',
            'type' => 'website',
            'short_description' => 'A compact website package.',
            'description' => 'A complete starter website package for small businesses.',
            'price_label' => '',
            'starting_price' => 9999,
            'max_price' => 14999,
            'currency' => 'INR',
            'billing_cycle' => 'one_time',
            'timeline' => '7-10 days',
            'support_period' => '15 days',
            'features' => [
                ['text' => 'Responsive website', 'included' => '1'],
                ['text' => 'Admin panel', 'included' => '1'],
            ],
            'deliverables' => ['Website', 'Admin login'],
            'requirements' => ['Logo', 'Content'],
            'button_text' => 'Book Free Demo',
            'button_url' => '/book-demo',
            'is_featured' => '0',
            'status' => '1',
            'sort_order' => 1,
            'meta_title' => '',
            'meta_description' => '',
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function pageData(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Sales Page',
            'slug' => 'sales-page',
            'content' => '',
            'page_type' => 'custom',
            'template' => 'default',
            'status' => true,
            'show_in_menu' => false,
            'sort_order' => 0,
        ], $overrides);
    }
}
