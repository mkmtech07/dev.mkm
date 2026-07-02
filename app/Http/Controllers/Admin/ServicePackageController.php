<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServicePackageRequest;
use App\Models\ServicePackage;
use App\Services\ServicePackageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ServicePackageController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $packages = $this->applyFilters(ServicePackage::query(), $filters)
            ->ordered()
            ->paginate(15)
            ->withQueryString();

        return view('admin.service-packages.index', [
            'packages' => $packages,
            ...$filters,
        ]);
    }

    public function create(): View
    {
        return view('admin.service-packages.create', [
            'package' => new ServicePackage([
                'currency' => 'INR',
                'billing_cycle' => 'one_time',
                'status' => true,
                'sort_order' => 0,
                'button_text' => 'Book Free Demo',
                'button_url' => '/book-demo',
            ]),
        ]);
    }

    public function store(ServicePackageRequest $request, ServicePackageService $service): RedirectResponse
    {
        $package = $service->createPackage($request->validated());

        return to_route('admin.service-packages.show', $package)
            ->with('success', 'Service package created successfully.');
    }

    public function show(ServicePackage $servicePackage): View
    {
        $servicePackage->load(['creator:id,name', 'updater:id,name']);

        return view('admin.service-packages.show', ['package' => $servicePackage]);
    }

    public function edit(ServicePackage $servicePackage): View
    {
        return view('admin.service-packages.edit', ['package' => $servicePackage]);
    }

    public function update(ServicePackageRequest $request, ServicePackage $servicePackage, ServicePackageService $service): RedirectResponse
    {
        $package = $service->updatePackage($servicePackage, $request->validated());

        return to_route('admin.service-packages.show', $package)
            ->with('success', 'Service package updated successfully.');
    }

    public function destroy(ServicePackage $servicePackage): RedirectResponse
    {
        $servicePackage->delete();

        return to_route('admin.service-packages.index')
            ->with('success', 'Service package deleted successfully.');
    }

    public function duplicate(ServicePackage $servicePackage, ServicePackageService $service): RedirectResponse
    {
        $copy = $service->duplicatePackage($servicePackage);

        return to_route('admin.service-packages.edit', $copy)
            ->with('success', 'Service package duplicated successfully. Review the copy before activating it.');
    }

    public function toggleStatus(ServicePackage $servicePackage, ServicePackageService $service): RedirectResponse
    {
        $package = $service->toggleStatus($servicePackage);

        return back()->with('success', 'Service package marked '.($package->status ? 'active' : 'inactive').'.');
    }

    public function sort(Request $request, ServicePackageService $service): RedirectResponse
    {
        $validated = $request->validate([
            'packages' => ['required', 'array'],
            'packages.*.id' => ['required', 'integer', Rule::exists('service_packages', 'id')->whereNull('deleted_at')],
            'packages.*.sort_order' => ['required', 'integer'],
        ]);

        $service->updateSortOrder($validated['packages']);

        return back()->with('success', 'Package sort order updated successfully.');
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $status = $request->query('status');
        $featured = $request->query('featured');

        return [
            'search' => trim((string) $request->query('search')),
            'type' => in_array($request->query('type'), ServicePackage::TYPES, true) ? $request->query('type') : '',
            'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
            'featured' => in_array($featured, ['yes', 'no'], true) ? $featured : '',
        ];
    }

    /** @param array<string, mixed> $filters */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('type', 'like', "%{$search}%")
                    ->orWhere('short_description', 'like', "%{$search}%");
            }))
            ->when($filters['type'] !== '', fn (Builder $query) => $query->where('type', $filters['type']))
            ->when($filters['status'] === 'active', fn (Builder $query) => $query->where('status', true))
            ->when($filters['status'] === 'inactive', fn (Builder $query) => $query->where('status', false))
            ->when($filters['featured'] === 'yes', fn (Builder $query) => $query->where('is_featured', true))
            ->when($filters['featured'] === 'no', fn (Builder $query) => $query->where('is_featured', false));
    }
}
