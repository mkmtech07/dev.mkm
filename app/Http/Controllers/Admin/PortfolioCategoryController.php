<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PortfolioCategoryRequest;
use App\Models\PortfolioCategory;
use App\Services\ActivityLogger;
use App\Services\PortfolioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PortfolioCategoryController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));

        $categories = PortfolioCategory::query()
            ->withCount('portfolios')
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            }))
            ->ordered()
            ->paginate(15)
            ->withQueryString();

        return view('admin.portfolio-categories.index', compact('categories', 'search'));
    }

    public function create(): View
    {
        return view('admin.portfolio-categories.create', [
            'category' => new PortfolioCategory(['status' => true, 'sort_order' => 0]),
        ]);
    }

    public function store(PortfolioCategoryRequest $request, PortfolioService $service): RedirectResponse
    {
        $data = $request->validated();
        $category = PortfolioCategory::create([
            ...$data,
            'slug' => $data['slug'] ?: $service->generateCategorySlug($data['name']),
        ]);

        app(ActivityLogger::class)->log('create', 'portfolio_categories', 'Created portfolio category '.$category->name.'.', $category, null, $category->getAttributes());

        return to_route('admin.portfolio-categories.index')
            ->with('success', 'Portfolio category created successfully.');
    }

    public function edit(PortfolioCategory $portfolioCategory): View
    {
        return view('admin.portfolio-categories.edit', ['category' => $portfolioCategory]);
    }

    public function update(
        PortfolioCategoryRequest $request,
        PortfolioCategory $portfolioCategory,
        PortfolioService $service,
    ): RedirectResponse {
        $oldValues = $portfolioCategory->getAttributes();
        $data = $request->validated();
        $portfolioCategory->update([
            ...$data,
            'slug' => $data['slug'] ?: $service->generateCategorySlug($data['name'], $portfolioCategory),
        ]);

        app(ActivityLogger::class)->log('update', 'portfolio_categories', 'Updated portfolio category '.$portfolioCategory->name.'.', $portfolioCategory, $oldValues, $portfolioCategory->fresh()->getAttributes());

        return to_route('admin.portfolio-categories.index')
            ->with('success', 'Portfolio category updated successfully.');
    }

    public function destroy(PortfolioCategory $portfolioCategory): RedirectResponse
    {
        $portfolioCategory->delete();

        return to_route('admin.portfolio-categories.index')
            ->with('success', 'Portfolio category deleted successfully.');
    }
}
