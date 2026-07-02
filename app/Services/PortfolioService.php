<?php

namespace App\Services;

use App\Models\ClientProject;
use App\Models\Portfolio;
use App\Models\PortfolioCategory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PortfolioService
{
    public function generateSlug(string $title, ?Portfolio $ignore = null): string
    {
        $base = Str::slug($title) ?: 'portfolio';
        $slug = $base;
        $counter = 2;

        while (Portfolio::withTrashed()
            ->when($ignore, fn (Builder $query) => $query->whereKeyNot($ignore->getKey()))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }

    public function generateCategorySlug(string $name, ?PortfolioCategory $ignore = null): string
    {
        $base = Str::slug($name) ?: 'portfolio-category';
        $slug = $base;
        $counter = 2;

        while (PortfolioCategory::withTrashed()
            ->when($ignore, fn (Builder $query) => $query->whereKeyNot($ignore->getKey()))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createPortfolio(array $data): Portfolio
    {
        return DB::transaction(function () use ($data): Portfolio {
            $portfolio = Portfolio::create([
                ...$this->cleanPortfolioData($data),
                'slug' => data_get($data, 'slug') ?: $this->generateSlug((string) data_get($data, 'title')),
                'status' => data_get($data, 'status') ?: 'draft',
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);

            app(ActivityLogger::class)->log('create', 'portfolios', 'Created portfolio '.$portfolio->title.'.', $portfolio, null, $portfolio->getAttributes());

            return $portfolio->fresh(['category', 'clientProject']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updatePortfolio(Portfolio $portfolio, array $data): Portfolio
    {
        return DB::transaction(function () use ($portfolio, $data): Portfolio {
            $oldValues = $portfolio->getAttributes();
            $portfolio->update([
                ...$this->cleanPortfolioData($data),
                'slug' => data_get($data, 'slug') ?: $this->generateSlug((string) data_get($data, 'title'), $portfolio),
                'updated_by' => Auth::id(),
            ]);

            app(ActivityLogger::class)->log('update', 'portfolios', 'Updated portfolio '.$portfolio->title.'.', $portfolio, $oldValues, $portfolio->fresh()->getAttributes());

            return $portfolio->fresh(['category', 'clientProject']);
        });
    }

    public function duplicatePortfolio(Portfolio $portfolio): Portfolio
    {
        return DB::transaction(function () use ($portfolio): Portfolio {
            $copy = $portfolio->replicate(['slug', 'created_by', 'updated_by']);
            $copy->title = Str::limit($portfolio->title.' Copy', 255, '');
            $copy->slug = $this->generateSlug($copy->title);
            $copy->status = 'draft';
            $copy->is_featured = false;
            $copy->created_by = Auth::id();
            $copy->updated_by = Auth::id();
            $copy->save();

            app(ActivityLogger::class)->log('duplicate', 'portfolios', 'Duplicated portfolio '.$portfolio->title.'.', $copy, null, $copy->getAttributes());

            return $copy->fresh(['category']);
        });
    }

    public function toggleStatus(Portfolio $portfolio): Portfolio
    {
        $oldValues = $portfolio->getAttributes();
        $portfolio->update([
            'status' => $portfolio->status === 'published' ? 'hidden' : 'published',
            'updated_by' => Auth::id(),
        ]);

        app(ActivityLogger::class)->log('status', 'portfolios', 'Changed portfolio status for '.$portfolio->title.'.', $portfolio, $oldValues, $portfolio->fresh()->getAttributes());

        return $portfolio->fresh();
    }

    public function toggleFeatured(Portfolio $portfolio): Portfolio
    {
        $oldValues = $portfolio->getAttributes();
        $portfolio->update([
            'is_featured' => ! $portfolio->is_featured,
            'updated_by' => Auth::id(),
        ]);

        app(ActivityLogger::class)->log('status', 'portfolios', 'Changed featured status for '.$portfolio->title.'.', $portfolio, $oldValues, $portfolio->fresh()->getAttributes());

        return $portfolio->fresh();
    }

    /**
     * @param array<int|string, mixed> $orders
     */
    public function updateSortOrder(array $orders): void
    {
        foreach ($orders as $id => $sortOrder) {
            Portfolio::query()
                ->whereKey((int) $id)
                ->update(['sort_order' => (int) $sortOrder, 'updated_by' => Auth::id()]);
        }
    }

    public function getPublishedPortfolios(int $perPage = 9, ?string $categorySlug = null, ?string $projectType = null, ?string $search = null): LengthAwarePaginator
    {
        return Portfolio::query()
            ->with('category:id,name,slug')
            ->published()
            ->when($categorySlug, fn (Builder $query) => $query->whereHas('category', fn (Builder $query) => $query->active()->where('slug', $categorySlug)))
            ->when($projectType, fn (Builder $query) => $query->where('project_type', $projectType))
            ->when($search, fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('title', 'like', "%{$search}%")
                    ->orWhere('client_name', 'like', "%{$search}%")
                    ->orWhere('business_name', 'like', "%{$search}%")
                    ->orWhere('business_type', 'like', "%{$search}%")
                    ->orWhere('short_description', 'like', "%{$search}%");
            }))
            ->ordered()
            ->paginate($perPage);
    }

    /**
     * @return Collection<int, Portfolio>
     */
    public function getFeaturedPortfolios(int $limit = 6): Collection
    {
        return Portfolio::query()
            ->with('category:id,name,slug')
            ->published()
            ->featured()
            ->ordered()
            ->limit(max(1, min($limit, 12)))
            ->get();
    }

    public function getPortfolioForPublic(string $slug): ?Portfolio
    {
        return Portfolio::query()
            ->with('category:id,name,slug')
            ->published()
            ->where('slug', $slug)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function prepareSeoData(Portfolio $portfolio): array
    {
        return [
            'meta_title' => $portfolio->meta_title ?: $portfolio->title,
            'meta_description' => $portfolio->meta_description ?: $portfolio->short_description,
            'canonical_url' => $portfolio->publicUrl(),
            'og_image' => $portfolio->og_image ?: $portfolio->thumbnail,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function createFromClientProject(ClientProject $project): array
    {
        $project->loadMissing(['servicePackage:id,name,type,features,deliverables,price_label', 'clientRequirement:id,business_type,project_type']);

        return [
            'client_project_id' => $project->id,
            'title' => $project->project_title ?: 'Case Study for '.$project->client_name,
            'client_name' => $project->client_name,
            'business_name' => $project->client_business_name,
            'business_type' => $project->clientRequirement?->business_type,
            'project_type' => $this->normalizeProjectType($project->project_type ?: $project->servicePackage?->type),
            'short_description' => $project->project_summary,
            'description' => $project->project_summary,
            'services_delivered' => $project->servicePackage?->deliverables ?: [],
            'features' => $project->servicePackage?->featureTexts() ?: [],
            'project_duration' => $project->start_date && ($project->actual_delivery_date ?: $project->expected_delivery_date)
                ? $project->start_date->diffInDays($project->actual_delivery_date ?: $project->expected_delivery_date).' days'
                : null,
            'project_budget_label' => $project->package_name ?: $project->servicePackage?->price_label,
            'demo_url' => $project->demo_url,
            'live_url' => $project->final_url,
            'completion_date' => ($project->actual_delivery_date ?: $project->completed_at)?->format('Y-m-d'),
            'status' => 'draft',
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function cleanPortfolioData(array $data): array
    {
        foreach (['features', 'technologies', 'services_delivered', 'images'] as $field) {
            $data[$field] = collect(data_get($data, $field, []))
                ->map(fn ($item) => is_string($item) ? trim($item) : $item)
                ->filter()
                ->values()
                ->all() ?: null;
        }

        $data['status'] = in_array(data_get($data, 'status'), Portfolio::STATUSES, true) ? data_get($data, 'status') : 'draft';
        $data['project_type'] = $this->normalizeProjectType(data_get($data, 'project_type'));

        return $data;
    }

    private function normalizeProjectType(mixed $type): ?string
    {
        $type = Str::slug((string) $type, '_');

        return $type !== '' ? Str::limit($type, 100, '') : null;
    }
}
