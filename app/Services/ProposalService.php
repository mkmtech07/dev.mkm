<?php

namespace App\Services;

use App\Models\Proposal;
use App\Models\ProposalItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ProposalService
{
    public function generateProposalNo(): string
    {
        $prefix = 'PROP-'.now()->format('Ym');
        $latest = Proposal::withTrashed()
            ->where('proposal_no', 'like', $prefix.'-%')
            ->lockForUpdate()
            ->orderByDesc('proposal_no')
            ->value('proposal_no');

        $next = 1;
        if (is_string($latest) && preg_match('/-(\d+)$/', $latest, $matches)) {
            $next = ((int) $matches[1]) + 1;
        }

        return $prefix.'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed> $discountTaxData
     * @return array{subtotal: float, discount_amount: float, tax_amount: float, total_amount: float, advance_amount: ?float, due_amount: float, items: array<int, array<string, mixed>>}
     */
    public function calculateTotals(array $items, array $discountTaxData): array
    {
        $normalizedItems = $this->normalizeItems($items);
        $subtotal = collect($normalizedItems)->sum('total_price');
        $discountType = data_get($discountTaxData, 'discount_type');
        $discountValue = max(0, (float) data_get($discountTaxData, 'discount_value', 0));

        $discountAmount = match ($discountType) {
            'percent' => $subtotal * min($discountValue, 100) / 100,
            'flat' => $discountValue,
            default => 0,
        };
        $discountAmount = min($subtotal, $discountAmount);

        $taxableAmount = max(0, $subtotal - $discountAmount);
        $taxPercent = min(100, max(0, (float) data_get($discountTaxData, 'tax_percent', 0)));
        $taxAmount = $taxableAmount * $taxPercent / 100;
        $totalAmount = $taxableAmount + $taxAmount;
        $advanceAmount = filled(data_get($discountTaxData, 'advance_amount'))
            ? min(max(0, (float) data_get($discountTaxData, 'advance_amount')), $totalAmount)
            : null;
        $dueAmount = max(0, $totalAmount - (float) ($advanceAmount ?? 0));

        return [
            'subtotal' => round($subtotal, 2),
            'discount_amount' => round($discountAmount, 2),
            'tax_amount' => round($taxAmount, 2),
            'total_amount' => round($totalAmount, 2),
            'advance_amount' => $advanceAmount === null ? null : round($advanceAmount, 2),
            'due_amount' => round($dueAmount, 2),
            'items' => $normalizedItems,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createProposal(array $data): Proposal
    {
        return DB::transaction(function () use ($data): Proposal {
            $totals = $this->calculateTotals($data['items'] ?? [], $data);
            $defaults = $this->prepareDefaultTerms();

            $proposal = Proposal::create([
                ...collect($data)->except('items')->all(),
                'proposal_no' => $this->generateProposalNo(),
                'currency' => data_get($data, 'currency') ?: 'INR',
                'status' => data_get($data, 'status', 'draft'),
                'payment_terms' => data_get($data, 'payment_terms') ?: $defaults['payment_terms'],
                'support_terms' => data_get($data, 'support_terms') ?: $defaults['support_terms'],
                'terms_conditions' => data_get($data, 'terms_conditions') ?: $defaults['terms_conditions'],
                'public_token' => data_get($data, 'is_public') ? $this->generatePublicToken() : null,
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
                ...$this->statusTimestampData(new Proposal(), data_get($data, 'status', 'draft')),
                ...collect($totals)->except('items')->all(),
            ]);

            $proposal->items()->createMany($totals['items']);

            return $proposal->fresh(['items']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateProposal(Proposal $proposal, array $data): Proposal
    {
        return DB::transaction(function () use ($proposal, $data): Proposal {
            $totals = $this->calculateTotals($data['items'] ?? [], $data);
            $statusData = $this->statusTimestampData($proposal, $data['status'] ?? $proposal->status);

            $proposal->update([
                ...collect($data)->except('items')->all(),
                'currency' => data_get($data, 'currency') ?: 'INR',
                'public_token' => data_get($data, 'is_public') ? ($proposal->public_token ?: $this->generatePublicToken()) : null,
                'updated_by' => Auth::id(),
                ...$statusData,
                ...collect($totals)->except('items')->all(),
            ]);

            $proposal->items()->delete();
            $proposal->items()->createMany($totals['items']);

            return $proposal->fresh(['items']);
        });
    }

    public function duplicateProposal(Proposal $proposal): Proposal
    {
        return DB::transaction(function () use ($proposal): Proposal {
            $proposal->loadMissing('items');
            $copy = $proposal->replicate([
                'proposal_no',
                'public_token',
                'is_public',
                'sent_at',
                'accepted_at',
                'rejected_at',
            ]);

            $copy->proposal_no = $this->generateProposalNo();
            $copy->title = Str::limit($proposal->title.' Copy', 255, '');
            $copy->status = 'draft';
            $copy->is_public = false;
            $copy->public_token = null;
            $copy->sent_at = null;
            $copy->accepted_at = null;
            $copy->rejected_at = null;
            $copy->created_by = Auth::id();
            $copy->updated_by = Auth::id();
            $copy->save();

            $proposal->items->each(function (ProposalItem $item) use ($copy): void {
                $copy->items()->create($item->only([
                    'package_id',
                    'title',
                    'description',
                    'features',
                    'quantity',
                    'unit_price',
                    'total_price',
                    'sort_order',
                ]));
            });

            return $copy->fresh(['items']);
        });
    }

    public function markStatus(Proposal $proposal, string $status): Proposal
    {
        if (! in_array($status, Proposal::STATUSES, true)) {
            throw new InvalidArgumentException('Invalid proposal status.');
        }

        $proposal->update([
            'status' => $status,
            'updated_by' => Auth::id(),
            ...$this->statusTimestampData($proposal, $status),
        ]);

        if ($status === 'accepted') {
            app(AdminNotificationService::class)->notifyAllAdmins(
                'Proposal accepted',
                ($proposal->proposal_no ?: 'Proposal').' for '.$proposal->client_name.' was marked accepted.',
                'success',
                'proposals',
                route('admin.proposals.show', $proposal),
                ['proposal_no' => $proposal->proposal_no, 'client_name' => $proposal->client_name],
            );
        }

        return $proposal->fresh();
    }

    /**
     * @return array{payment_terms: string, support_terms: string, terms_conditions: string}
     */
    public function prepareDefaultTerms(): array
    {
        return [
            'payment_terms' => implode("\n", [
                '50% advance payment before project start.',
                '50% remaining payment after demo approval and before final delivery.',
                'Domain, hosting, SMS, email, payment gateway, or third-party charges are not included unless mentioned.',
            ]),
            'support_terms' => implode("\n", [
                'Basic support included for the agreed period.',
                'Extra features or major design changes after approval may be charged separately.',
                'Client must provide content, logo, images, and business information on time.',
            ]),
            'terms_conditions' => implode("\n", [
                'Timeline starts after advance payment and required content collection.',
                'Final delivery will be done after full payment.',
                'Source code or admin access terms depend on agreed package.',
                'Maintenance is optional and billed monthly if selected.',
            ]),
        ];
    }

    public function generatePublicToken(): string
    {
        do {
            $token = Str::random(48);
        } while (Proposal::withoutTenant()->where('public_token', $token)->exists());

        return $token;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function normalizeItems(array $items): array
    {
        return collect($items)
            ->filter(fn ($item) => trim((string) data_get($item, 'title')) !== '')
            ->values()
            ->map(function (array $item, int $index): array {
                $quantity = max(1, (int) data_get($item, 'quantity', 1));
                $unitPrice = max(0, (float) data_get($item, 'unit_price', 0));

                return [
                    'package_id' => filled(data_get($item, 'package_id')) ? (int) data_get($item, 'package_id') : null,
                    'title' => trim((string) data_get($item, 'title')),
                    'description' => filled(data_get($item, 'description')) ? trim((string) data_get($item, 'description')) : null,
                    'features' => $this->normalizeFeatures(data_get($item, 'features')),
                    'quantity' => $quantity,
                    'unit_price' => round($unitPrice, 2),
                    'total_price' => round($quantity * $unitPrice, 2),
                    'sort_order' => filled(data_get($item, 'sort_order')) ? (int) data_get($item, 'sort_order') : $index,
                ];
            })
            ->all();
    }

    /**
     * @return array<int, string>|null
     */
    private function normalizeFeatures(mixed $features): ?array
    {
        if (is_array($features)) {
            $items = $features;
        } else {
            $features = trim((string) $features);
            if ($features === '') {
                return null;
            }

            $decoded = json_decode($features, true);
            $items = json_last_error() === JSON_ERROR_NONE && is_array($decoded)
                ? $decoded
                : preg_split('/\r\n|\r|\n/', $features);
        }

        $items = collect($items)
            ->map(fn ($feature) => trim((string) $feature))
            ->filter()
            ->values()
            ->all();

        return $items === [] ? null : $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function statusTimestampData(Proposal $proposal, string $status): array
    {
        return match ($status) {
            'sent' => ['sent_at' => $proposal->sent_at ?: now()],
            'accepted' => ['accepted_at' => $proposal->accepted_at ?: now()],
            'rejected' => ['rejected_at' => $proposal->rejected_at ?: now()],
            default => [],
        };
    }
}
