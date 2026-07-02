<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PortfolioRequest;
use App\Models\ClientProject;
use App\Models\Portfolio;
use App\Models\PortfolioCategory;
use App\Services\PortfolioService;
use App\Support\MediaPicker;
use App\Support\PublicImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class PortfolioController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $portfolios = $this->applyFilters(
            Portfolio::query()->with(['category:id,name', 'clientProject:id,project_no,project_title']),
            $filters,
        )
            ->ordered()
            ->paginate(15)
            ->withQueryString();

        return view('admin.portfolios.index', [
            'portfolios' => $portfolios,
            'categories' => PortfolioCategory::query()->ordered()->get(['id', 'name']),
            ...$filters,
        ]);
    }

    public function create(Request $request, PortfolioService $service): View
    {
        $portfolio = new Portfolio([
            'status' => 'draft',
            'sort_order' => 0,
            'is_featured' => false,
        ]);

        if ($request->integer('client_project_id') > 0) {
            $project = ClientProject::query()->find($request->integer('client_project_id'));
            if ($project) {
                $portfolio->fill($service->createFromClientProject($project));
            }
        }

        return view('admin.portfolios.create', $this->formData($portfolio));
    }

    public function store(PortfolioRequest $request, PortfolioService $service): RedirectResponse
    {
        [$data, $newImages] = $this->preparePortfolioData($request);

        try {
            $portfolio = $service->createPortfolio($data);
        } catch (Throwable $exception) {
            foreach ($newImages as $image) {
                PublicImage::delete($image);
            }

            throw $exception;
        }

        return to_route('admin.portfolios.show', $portfolio)
            ->with('success', 'Portfolio item created successfully.');
    }

    public function show(Portfolio $portfolio): View
    {
        $portfolio->load(['category:id,name,slug', 'clientProject:id,project_no,project_title,status', 'creator:id,name', 'updater:id,name']);

        return view('admin.portfolios.show', ['portfolio' => $portfolio]);
    }

    public function edit(Portfolio $portfolio): View
    {
        return view('admin.portfolios.edit', $this->formData($portfolio));
    }

    public function update(
        PortfolioRequest $request,
        Portfolio $portfolio,
        PortfolioService $service,
    ): RedirectResponse {
        $oldImages = [
            'thumbnail' => $portfolio->thumbnail,
            'og_image' => $portfolio->og_image,
            'images' => $portfolio->images ?: [],
        ];

        [$data, $newImages, $oldReplacedImages] = $this->preparePortfolioData($request, $portfolio);

        try {
            $portfolio = $service->updatePortfolio($portfolio, $data);
        } catch (Throwable $exception) {
            foreach ($newImages as $image) {
                PublicImage::delete($image);
            }

            throw $exception;
        }

        foreach ($oldReplacedImages as $image) {
            PublicImage::delete($image);
        }

        $currentImages = collect($data['images'] ?? [])->all();
        foreach (array_diff($oldImages['images'], $currentImages) as $removedImage) {
            PublicImage::delete($removedImage);
        }

        return to_route('admin.portfolios.show', $portfolio)
            ->with('success', 'Portfolio item updated successfully.');
    }

    public function destroy(Portfolio $portfolio): RedirectResponse
    {
        $portfolio->delete();

        return to_route('admin.portfolios.index')
            ->with('success', 'Portfolio item deleted successfully.');
    }

    public function duplicate(Portfolio $portfolio, PortfolioService $service): RedirectResponse
    {
        $copy = $service->duplicatePortfolio($portfolio);

        return to_route('admin.portfolios.edit', $copy)
            ->with('success', 'Portfolio item duplicated successfully. Review and publish the copy when ready.');
    }

    public function toggleStatus(Portfolio $portfolio, PortfolioService $service): RedirectResponse
    {
        $service->toggleStatus($portfolio);

        return back()->with('success', 'Portfolio status updated successfully.');
    }

    public function toggleFeatured(Portfolio $portfolio, PortfolioService $service): RedirectResponse
    {
        $service->toggleFeatured($portfolio);

        return back()->with('success', 'Featured status updated successfully.');
    }

    public function sort(Request $request, PortfolioService $service): RedirectResponse
    {
        $validated = $request->validate([
            'sort_order' => ['required', 'array'],
            'sort_order.*' => ['nullable', 'integer'],
        ]);

        $service->updateSortOrder($validated['sort_order']);

        return back()->with('success', 'Portfolio sort order updated successfully.');
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<int, string>, 2: array<int, string>}
     */
    private function preparePortfolioData(PortfolioRequest $request, ?Portfolio $portfolio = null): array
    {
        $fields = ['thumbnail', 'og_image'];
        $data = $request->safe()->except([...$fields, 'new_images', ...MediaPicker::fieldInputs($fields)]);
        $newImages = [];
        $oldImages = [];

        foreach ($fields as $field) {
            if ($request->hasFile($field)) {
                $data[$field] = PublicImage::store($request->file($field), 'portfolios');
                $newImages[] = $data[$field];
                if ($portfolio?->{$field}) {
                    $oldImages[] = $portfolio->{$field};
                }
            } elseif ($selectedPath = MediaPicker::selectedPath($request, $field)) {
                $data[$field] = $selectedPath;
                if ($portfolio?->{$field} && $portfolio->{$field} !== $selectedPath) {
                    $oldImages[] = $portfolio->{$field};
                }
            } elseif (MediaPicker::shouldClear($request, $field)) {
                $data[$field] = null;
                if ($portfolio?->{$field}) {
                    $oldImages[] = $portfolio->{$field};
                }
            }
        }

        $images = collect($data['images'] ?? [])->filter()->values()->all();
        foreach ($request->file('new_images', []) as $image) {
            $path = PublicImage::store($image, 'portfolios');
            $newImages[] = $path;
            $images[] = $path;
        }
        $data['images'] = collect($images)->filter()->unique()->values()->all();

        return [$data, $newImages, $oldImages];
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search')),
            'categoryId' => $request->integer('category'),
            'status' => in_array($request->query('status'), Portfolio::STATUSES, true) ? $request->query('status') : '',
            'featured' => in_array($request->query('featured'), ['yes', 'no'], true) ? $request->query('featured') : '',
            'projectType' => in_array($request->query('project_type'), Portfolio::PROJECT_TYPES, true) ? $request->query('project_type') : '',
        ];
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where('title', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('client_name', 'like', "%{$search}%")
                    ->orWhere('business_name', 'like', "%{$search}%")
                    ->orWhere('business_type', 'like', "%{$search}%")
                    ->orWhere('project_type', 'like', "%{$search}%");
            }))
            ->when($filters['categoryId'] > 0, fn (Builder $query) => $query->where('portfolio_category_id', $filters['categoryId']))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['featured'] === 'yes', fn (Builder $query) => $query->where('is_featured', true))
            ->when($filters['featured'] === 'no', fn (Builder $query) => $query->where('is_featured', false))
            ->when($filters['projectType'] !== '', fn (Builder $query) => $query->where('project_type', $filters['projectType']));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Portfolio $portfolio): array
    {
        return [
            'portfolio' => $portfolio,
            'categories' => PortfolioCategory::query()->ordered()->get(['id', 'name']),
            'clientProjects' => DB::table('client_projects')
                ->select('id', 'project_no', 'project_title', 'client_name')
                ->whereNull('deleted_at')
                ->orderByDesc('id')
                ->limit(200)
                ->get(),
        ];
    }
}
