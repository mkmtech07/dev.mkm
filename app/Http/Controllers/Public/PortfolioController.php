<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Portfolio;
use App\Models\PortfolioCategory;
use App\Services\PortfolioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PortfolioController extends Controller
{
    public function index(Request $request, PortfolioService $service): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:255'],
            'project_type' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $portfolios = $service->getPublishedPortfolios(
            perPage: 9,
            categorySlug: trim((string) ($validated['category'] ?? '')) ?: null,
            projectType: trim((string) ($validated['project_type'] ?? '')) ?: null,
            search: trim((string) ($validated['search'] ?? '')) ?: null,
        );

        return response()->json([
            'data' => $portfolios->getCollection()->map(fn (Portfolio $portfolio) => $this->summary($portfolio)),
            'featured' => $service->getFeaturedPortfolios(6)->map(fn (Portfolio $portfolio) => $this->summary($portfolio))->values(),
            'categories' => $this->categoriesPayload(),
            'project_types' => collect(Portfolio::PROJECT_TYPES)->map(fn (string $type) => [
                'value' => $type,
                'label' => Portfolio::label($type),
            ])->values(),
            'meta' => [
                'current_page' => $portfolios->currentPage(),
                'last_page' => $portfolios->lastPage(),
                'per_page' => $portfolios->perPage(),
                'total' => $portfolios->total(),
            ],
        ]);
    }

    public function featured(Request $request, PortfolioService $service): JsonResponse
    {
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        return response()->json([
            'data' => $service->getFeaturedPortfolios((int) ($validated['limit'] ?? 6))
                ->map(fn (Portfolio $portfolio) => $this->summary($portfolio))
                ->values(),
        ]);
    }

    public function show(string $slug, PortfolioService $service): JsonResponse
    {
        $portfolio = $service->getPortfolioForPublic($slug);

        if (! $portfolio) {
            return response()->json(['message' => 'Portfolio item not found.'], 404);
        }

        $related = Portfolio::query()
            ->with('category:id,name,slug')
            ->published()
            ->whereKeyNot($portfolio->id)
            ->when($portfolio->portfolio_category_id, fn ($query) => $query->where('portfolio_category_id', $portfolio->portfolio_category_id))
            ->ordered()
            ->limit(3)
            ->get()
            ->map(fn (Portfolio $item) => $this->summary($item));

        return response()->json([
            'data' => [
                ...$this->summary($portfolio),
                'description' => $portfolio->description,
                'problem' => $portfolio->problem,
                'solution' => $portfolio->solution,
                'result_summary' => $portfolio->result_summary,
                'features' => $portfolio->features ?: [],
                'technologies' => $portfolio->technologies ?: [],
                'services_delivered' => $portfolio->services_delivered ?: [],
                'images' => collect($portfolio->images ?: [])->map(fn (string $image) => $this->publicImage($image))->filter()->values(),
                'project_budget_label' => $portfolio->project_budget_label,
                'testimonial_text' => $portfolio->testimonial_text,
                'testimonial_author' => $portfolio->testimonial_author,
                'seo' => $service->prepareSeoData($portfolio),
            ],
            'related' => $related,
        ]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => $this->categoriesPayload()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Portfolio $portfolio): array
    {
        return [
            'id' => $portfolio->id,
            'title' => $portfolio->title,
            'slug' => $portfolio->slug,
            'client_name' => $portfolio->client_name,
            'business_name' => $portfolio->business_name,
            'business_type' => $portfolio->business_type,
            'project_type' => $portfolio->project_type,
            'project_type_label' => $portfolio->projectTypeLabel(),
            'short_description' => $portfolio->short_description,
            'thumbnail' => $this->publicImage($portfolio->thumbnail),
            'demo_url' => $portfolio->demo_url,
            'live_url' => $portfolio->live_url,
            'case_study_url' => $portfolio->case_study_url,
            'completion_date' => $portfolio->completion_date?->toDateString(),
            'project_duration' => $portfolio->project_duration,
            'is_featured' => $portfolio->is_featured,
            'category' => $portfolio->category ? [
                'name' => $portfolio->category->name,
                'slug' => $portfolio->category->slug,
            ] : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function categoriesPayload(): array
    {
        return PortfolioCategory::query()
            ->active()
            ->ordered()
            ->withCount(['portfolios' => fn ($query) => $query->published()])
            ->get(['id', 'name', 'slug'])
            ->map(fn (PortfolioCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'portfolios_count' => $category->portfolios_count,
            ])
            ->values()
            ->all();
    }

    private function publicImage(?string $path): ?string
    {
        return $path ? asset($path) : null;
    }
}
