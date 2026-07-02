<?php

namespace App\Services;

use App\Models\ServicePackage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ServicePackageService
{
    public function generateSlug(string $name, ?ServicePackage $ignore = null): string
    {
        $base = Str::slug($name) ?: 'service-package';
        $slug = $base;
        $counter = 2;

        while (ServicePackage::withTrashed()
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }

    /** @param array<string, mixed> $data */
    public function createPackage(array $data): ServicePackage
    {
        return DB::transaction(function () use ($data): ServicePackage {
            $package = ServicePackage::create([
                ...$data,
                'slug' => data_get($data, 'slug') ?: $this->generateSlug((string) data_get($data, 'name')),
                'price_label' => data_get($data, 'price_label') ?: $this->formatPriceLabel($data),
                'currency' => data_get($data, 'currency') ?: 'INR',
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);

            return $package->fresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function updatePackage(ServicePackage $package, array $data): ServicePackage
    {
        return DB::transaction(function () use ($package, $data): ServicePackage {
            $package->update([
                ...$data,
                'slug' => data_get($data, 'slug') ?: $this->generateSlug((string) data_get($data, 'name'), $package),
                'price_label' => data_get($data, 'price_label') ?: $this->formatPriceLabel($data),
                'currency' => data_get($data, 'currency') ?: 'INR',
                'updated_by' => Auth::id(),
            ]);

            return $package->fresh();
        });
    }

    public function duplicatePackage(ServicePackage $package): ServicePackage
    {
        return DB::transaction(function () use ($package): ServicePackage {
            $copy = $package->replicate(['slug', 'created_by', 'updated_by']);
            $copy->name = Str::limit($package->name.' Copy', 255, '');
            $copy->slug = $this->generateSlug($copy->name);
            $copy->status = false;
            $copy->is_featured = false;
            $copy->created_by = Auth::id();
            $copy->updated_by = Auth::id();
            $copy->save();

            return $copy->fresh();
        });
    }

    public function toggleStatus(ServicePackage $package): ServicePackage
    {
        $package->update([
            'status' => ! $package->status,
            'updated_by' => Auth::id(),
        ]);

        return $package->fresh();
    }

    /** @param array<int, array{id?: mixed, sort_order?: mixed}> $items */
    public function updateSortOrder(array $items): void
    {
        DB::transaction(function () use ($items): void {
            foreach ($items as $item) {
                $id = (int) ($item['id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }

                ServicePackage::query()
                    ->whereKey($id)
                    ->update([
                        'sort_order' => (int) ($item['sort_order'] ?? 0),
                        'updated_by' => Auth::id(),
                        'updated_at' => now(),
                    ]);
            }
        });
    }

    public function getActivePackages(): Collection
    {
        return ServicePackage::query()->active()->ordered()->get();
    }

    public function getFeaturedPackages(int $limit = 6): Collection
    {
        return ServicePackage::query()->active()->featured()->ordered()->limit($limit)->get();
    }

    public function getPackagesForPricing(?int $limit = null): Collection
    {
        return ServicePackage::query()
            ->active()
            ->ordered()
            ->when($limit, fn ($query) => $query->limit($limit))
            ->get();
    }

    public function getPackagesForProposal(): Collection
    {
        return ServicePackage::query()->active()->ordered()->get();
    }

    /** @param array<string, mixed>|ServicePackage $package */
    public function formatPriceLabel(array|ServicePackage $package): ?string
    {
        $currency = data_get($package, 'currency') ?: 'INR';
        $start = data_get($package, 'starting_price');
        $max = data_get($package, 'max_price');
        $cycle = data_get($package, 'billing_cycle');

        if ($start === null && $max === null) {
            return null;
        }

        $label = $currency.' '.number_format((float) ($start ?? $max), 2);
        if ($max !== null && (float) $max > (float) ($start ?? 0)) {
            $label .= ' - '.$currency.' '.number_format((float) $max, 2);
        }

        if ($cycle && $cycle !== 'one_time') {
            $label .= '/'.str_replace('_', ' ', $cycle);
        }

        return $label;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function pricingPlans(?int $limit = null, bool $featuredFirst = false): array
    {
        $query = ServicePackage::query()->active();

        if ($featuredFirst) {
            $query->orderByDesc('is_featured');
        }

        return $query->ordered()
            ->when($limit, fn ($query) => $query->limit($limit))
            ->get()
            ->map(fn (ServicePackage $package) => $this->publicPayload($package))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function publicPayload(ServicePackage $package): array
    {
        return [
            'id' => $package->id,
            'name' => $package->name,
            'slug' => $package->slug,
            'type' => $package->type,
            'description' => $package->short_description ?: $package->description,
            'price' => $package->price_label ?: $this->formatPriceLabel($package),
            'price_label' => $package->price_label ?: $this->formatPriceLabel($package),
            'starting_price' => $package->starting_price === null ? null : (float) $package->starting_price,
            'currency' => $package->currency,
            'billing_cycle' => $package->billing_cycle,
            'timeline' => $package->timeline,
            'support_period' => $package->support_period,
            'features' => $package->featureTexts(),
            'deliverables' => $package->deliverables ?: [],
            'requirements' => $package->requirements ?: [],
            'button_text' => $package->button_text ?: 'Book Free Demo',
            'button_url' => $package->button_url ?: '/book-demo',
            'is_featured' => $package->is_featured,
        ];
    }
}
