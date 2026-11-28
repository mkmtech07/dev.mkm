<?php

namespace App\Services;

use App\Models\AdminNotification;
use App\Models\SubscriptionPlan;
use App\Models\TenantInvoice;
use App\Models\TenantPayment;
use App\Models\TenantSubscription;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    private const RECEIPT_DISK = 'local';
    private const RECEIPT_DIRECTORY = 'subscription-receipts';

    public function __construct(private readonly AdminNotificationService $notifications)
    {
    }

    /** @return array{amount: float, discount: float, tax: float, total_amount: float, paid_amount: float, due_amount: float, payment_status: string} */
    public function calculateTotals(mixed $amount, mixed $discount = 0, mixed $tax = 0, mixed $paidAmount = 0): array
    {
        $amount = max(0, round((float) $amount, 2));
        $discount = max(0, round((float) $discount, 2));
        $tax = max(0, round((float) $tax, 2));
        $paidAmount = max(0, round((float) $paidAmount, 2));
        $totalAmount = max(0, round($amount - $discount + $tax, 2));
        $dueAmount = max(0, round($totalAmount - $paidAmount, 2));

        $paymentStatus = match (true) {
            $paidAmount >= $totalAmount && $totalAmount > 0 => 'paid',
            $paidAmount > 0 && $paidAmount < $totalAmount => 'partial',
            default => 'unpaid',
        };

        return [
            'amount' => $amount,
            'discount' => $discount,
            'tax' => $tax,
            'total_amount' => $totalAmount,
            'paid_amount' => $paidAmount,
            'due_amount' => $dueAmount,
            'payment_status' => $paymentStatus,
        ];
    }

    public function generateSubscriptionNumber(): string
    {
        return $this->generateUniqueNumber('tenant_subscriptions', 'subscription_number', 'SUB');
    }

    public function generatePaymentNumber(): string
    {
        return $this->generateUniqueNumber('tenant_payments', 'payment_number', 'PAY');
    }

    public function generateInvoiceNumber(): string
    {
        return $this->generateUniqueNumber('tenant_invoices', 'invoice_number', 'INV');
    }

    /** @param array<string, mixed> $data */
    public function createPayment(array $data): TenantPayment
    {
        $payment = null;

        DB::transaction(function () use (&$payment, $data): void {
            $data['payment_number'] = $data['payment_number'] ?? $this->generatePaymentNumber();
            $data['payment_date'] = $data['payment_date'] ?? today()->toDateString();
            $data['received_by'] = $data['received_by'] ?? Auth::id();

            if (($data['receipt_file'] ?? null) instanceof UploadedFile) {
                $data['receipt_file'] = $this->storeReceipt($data['receipt_file']);
            }

            $payment = TenantPayment::create($data);

            if ($payment->tenant_subscription_id) {
                $this->recalculateSubscriptionTotals(
                    TenantSubscription::query()->lockForUpdate()->find($payment->tenant_subscription_id)
                );
            }
        });

        $payment->loadMissing(['tenant:id,name', 'subscription:id,subscription_number']);
        $this->notifications->notifyAllAdmins(
            'Payment Added',
            'A manual payment of '.number_format((float) $payment->amount, 2).' was recorded for '.$payment->tenant?->name.'.',
            'success',
            'subscriptions',
            route('admin.tenant-payments.show', $payment, false),
            ['payment_id' => $payment->id, 'tenant_id' => $payment->tenant_id],
        );

        return $payment;
    }

    /** @param array<string, mixed> $data */
    public function updatePayment(TenantPayment $payment, array $data): TenantPayment
    {
        $oldSubscriptionId = $payment->tenant_subscription_id;
        $oldReceipt = $payment->receipt_file;
        $newReceipt = null;

        try {
            DB::transaction(function () use ($payment, $data, $oldSubscriptionId, &$newReceipt): void {
                if (($data['receipt_file'] ?? null) instanceof UploadedFile) {
                    $newReceipt = $this->storeReceipt($data['receipt_file']);
                    $data['receipt_file'] = $newReceipt;
                } elseif (array_key_exists('receipt_file', $data) && $data['receipt_file'] === null) {
                    unset($data['receipt_file']);
                }

                $payment->update($data);

                $subscriptionIds = collect([$oldSubscriptionId, $payment->tenant_subscription_id])
                    ->filter()
                    ->unique()
                    ->values();

                foreach ($subscriptionIds as $subscriptionId) {
                    $this->recalculateSubscriptionTotals(
                        TenantSubscription::query()->lockForUpdate()->find($subscriptionId)
                    );
                }
            });
        } catch (\Throwable $exception) {
            $this->deleteReceipt($newReceipt);
            throw $exception;
        }

        if ($newReceipt && $oldReceipt && $newReceipt !== $oldReceipt) {
            $this->deleteReceipt($oldReceipt);
        }

        return $payment->refresh();
    }

    public function deletePayment(TenantPayment $payment): void
    {
        $subscriptionId = $payment->tenant_subscription_id;
        $receiptFile = $payment->receipt_file;

        DB::transaction(function () use ($payment, $subscriptionId): void {
            $payment->delete();

            if ($subscriptionId) {
                $this->recalculateSubscriptionTotals(
                    TenantSubscription::query()->lockForUpdate()->find($subscriptionId)
                );
            }
        });

        $this->deleteReceipt($receiptFile);
    }

    public function recalculateSubscriptionTotals(?TenantSubscription $subscription): ?TenantSubscription
    {
        if (! $subscription) {
            return null;
        }

        $paidAmount = (float) TenantPayment::query()
            ->where('tenant_subscription_id', $subscription->id)
            ->where('payment_status', 'completed')
            ->sum('amount');

        $totals = $this->calculateTotals(
            $subscription->amount,
            $subscription->discount,
            $subscription->tax,
            $paidAmount
        );

        $subscription->forceFill([
            'total_amount' => $totals['total_amount'],
            'paid_amount' => $totals['paid_amount'],
            'due_amount' => $totals['due_amount'],
            'payment_status' => $totals['payment_status'],
        ]);

        return $this->updateSubscriptionPaymentStatus($subscription);
    }

    public function prepareAccessPeriod(array $data, ?TenantSubscription $existing = null): array
    {
        $subscription = new TenantSubscription(array_replace($existing?->getAttributes() ?? [], $data));
        if (! $subscription->usesEntitlementTerms()) {
            return $data;
        }

        $start = $subscription->start_date ?? today();
        $type = $subscription->accessType();
        $expiry = $subscription->accessExpiry();
        if ($type === 'trial' && ! $expiry && ! $subscription->access_paused
            && in_array($subscription->status, ['active', 'due', 'trial'], true)) {
            throw ValidationException::withMessages(['trial_ends_at' => 'Enter a trial end date or a subscription end date.']);
        }
        if ($expiry?->lt($start)) {
            throw ValidationException::withMessages(['start_date' => 'The start date must be on or before the access expiry date.']);
        }

        $data['start_date'] = $start->toDateString();
        if (! $expiry && isset(TenantSubscription::RECURRING_DAYS[$type])) {
            $days = $subscription->plan?->duration_days ?: TenantSubscription::RECURRING_DAYS[$type];
            $data['end_date'] = $start->copy()->addDays($days - 1)->toDateString();
        }

        return $data;
    }

    public function updateSubscriptionPaymentStatus(TenantSubscription $subscription): TenantSubscription
    {
        if (! in_array($subscription->status, ['cancelled', 'expired'], true)) {
            $dueAmount = (float) $subscription->due_amount;
            $isPastEndDate = $subscription->end_date
                && $subscription->end_date->lt(today());

            if ($isPastEndDate && $dueAmount > 0) {
                $subscription->status = 'overdue';
            } elseif ($isPastEndDate && $dueAmount <= 0) {
                $subscription->status = 'expired';
            } elseif ($subscription->status !== 'trial') {
                if ($dueAmount > 0 && in_array($subscription->status, ['pending', 'active', 'due', 'overdue'], true)
                    && ($subscription->status !== 'pending' || ! $subscription->usesEntitlementTerms())) {
                    $subscription->status = 'due';
                } elseif ($dueAmount <= 0 && in_array($subscription->status, ['pending', 'due', 'overdue'], true)) {
                    $subscription->status = 'active';
                }
            }
        }

        $subscription->save();

        return $subscription;
    }

    public function renewSubscription(TenantSubscription $subscription, ?SubscriptionPlan $plan = null, mixed $startDate = null): TenantSubscription
    {
        $newSubscription = null;
        $plan ??= $subscription->plan;

        DB::transaction(function () use ($subscription, $plan, $startDate, &$newSubscription): void {
            $start = $startDate
                ? Carbon::parse($startDate)->startOfDay()
                : ($subscription->end_date && $subscription->end_date->gte(today())
                    ? $subscription->end_date->copy()->addDay()
                    : today());

            $cycle = $plan?->billing_cycle ?? 'monthly';
            $durationDays = $cycle === 'lifetime' ? null : ($plan?->duration_days ?: $this->durationDaysForCycle($cycle));
            $end = $durationDays ? $start->copy()->addDays($durationDays - 1) : null;
            $amount = (float) ($plan?->price ?? $subscription->amount);
            $totals = $this->calculateTotals($amount, 0, 0, 0);

            if ($subscription->status !== 'cancelled' && ($start->lte(today()) || $subscription->isPastEndDate())) {
                $subscription->update(['status' => 'expired']);
            }

            $newSubscription = TenantSubscription::create([
                'tenant_id' => $subscription->tenant_id,
                'subscription_plan_id' => $plan?->id,
                'subscription_number' => $this->generateSubscriptionNumber(),
                'start_date' => $start->toDateString(),
                'end_date' => $end?->toDateString(),
                'amount' => $totals['amount'],
                'discount' => $totals['discount'],
                'tax' => $totals['tax'],
                'total_amount' => $totals['total_amount'],
                'paid_amount' => $totals['paid_amount'],
                'due_amount' => $totals['due_amount'],
                'status' => 'active',
                'payment_status' => $totals['payment_status'],
                'auto_renew' => $subscription->auto_renew,
                'access_paused' => $subscription->access_paused,
                'notes' => 'Renewed from '.$subscription->subscription_number.'.',
                'created_by' => Auth::id(),
            ]);
        });

        $newSubscription->loadMissing(['tenant:id,name', 'plan:id,name']);
        $this->notifications->notifyAllAdmins(
            'Subscription Renewed',
            $newSubscription->tenant?->name.' was renewed on '.$newSubscription->plan?->name.'.',
            'success',
            'subscriptions',
            route('admin.tenant-subscriptions.show', $newSubscription, false),
            ['tenant_subscription_id' => $newSubscription->id, 'tenant_id' => $newSubscription->tenant_id],
        );

        return $newSubscription;
    }

    /** @return array{overdue: int, expired: int} */
    public function markOverdueSubscriptions(): array
    {
        $counts = ['overdue' => 0, 'expired' => 0];

        TenantSubscription::query()
            ->whereNotIn('status', ['cancelled', 'overdue', 'expired'])
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<', today())
            ->with(['tenant:id,name', 'plan:id,name'])
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use (&$counts): void {
                foreach ($subscriptions as $subscription) {
                    DB::transaction(function () use ($subscription, &$counts): void {
                        $locked = TenantSubscription::query()->lockForUpdate()->find($subscription->id);
                        if (! $locked || in_array($locked->status, ['cancelled', 'overdue', 'expired'], true)) {
                            return;
                        }

                        $newStatus = (float) $locked->due_amount > 0 ? 'overdue' : 'expired';
                        $locked->update(['status' => $newStatus]);
                        $counts[$newStatus]++;
                        $this->notifyStatusChange($locked->fresh(['tenant:id,name']), $newStatus);
                    });
                }
            });

        return $counts;
    }

    /** @return array<string, mixed> */
    public function getDashboardStats(): array
    {
        $currentMonthPayments = TenantPayment::query()
            ->completed()
            ->whereYear('payment_date', today()->year)
            ->whereMonth('payment_date', today()->month);

        return [
            'total_active_clients' => TenantSubscription::query()->where('status', 'active')->distinct('tenant_id')->count('tenant_id'),
            'trial_clients' => TenantSubscription::query()->where('status', 'trial')->distinct('tenant_id')->count('tenant_id'),
            'due_subscriptions' => TenantSubscription::query()->where('status', 'due')->count(),
            'overdue_subscriptions' => TenantSubscription::query()->where('status', 'overdue')->count(),
            'expired_subscriptions' => TenantSubscription::query()->where('status', 'expired')->count(),
            'monthly_revenue' => (float) (clone $currentMonthPayments)->sum('amount'),
            'total_paid_amount' => (float) TenantPayment::query()->completed()->sum('amount'),
            'total_due_amount' => (float) TenantSubscription::query()->whereNotIn('status', ['cancelled'])->sum('due_amount'),
            'today_payments' => (float) TenantPayment::query()->completed()->whereDate('payment_date', today())->sum('amount'),
            'this_month_payments' => (float) (clone $currentMonthPayments)->sum('amount'),
            'recent_payments' => TenantPayment::query()
                ->with(['tenant:id,name,client_email', 'subscription:id,subscription_number'])
                ->latest('payment_date')
                ->latest('id')
                ->limit(8)
                ->get(),
            'expiring_subscriptions' => TenantSubscription::query()
                ->with(['tenant:id,name,client_email', 'plan:id,name'])
                ->expiringWithin(7)
                ->whereNotIn('status', ['cancelled', 'expired'])
                ->orderBy('end_date')
                ->limit(8)
                ->get(),
            'overdue_clients' => TenantSubscription::query()
                ->with(['tenant:id,name,client_email', 'plan:id,name'])
                ->where('status', 'overdue')
                ->orderBy('end_date')
                ->limit(8)
                ->get(),
            'recent_invoices' => TenantInvoice::query()
                ->with(['tenant:id,name,client_email', 'subscription:id,subscription_number'])
                ->latest('invoice_date')
                ->latest('id')
                ->limit(8)
                ->get(),
        ];
    }

    /** @param array<string, mixed> $data */
    public function invoiceTotals(array $data): array
    {
        $subtotal = max(0, round((float) ($data['subtotal'] ?? 0), 2));
        $discount = max(0, round((float) ($data['discount'] ?? 0), 2));
        $tax = max(0, round((float) ($data['tax'] ?? 0), 2));
        $paidAmount = max(0, round((float) ($data['paid_amount'] ?? 0), 2));
        $total = max(0, round($subtotal - $discount + $tax, 2));
        $dueAmount = max(0, round($total - $paidAmount, 2));

        $status = $data['status'] ?? 'unpaid';
        if (! in_array($status, ['draft', 'cancelled'], true)) {
            $status = match (true) {
                $dueAmount <= 0 && $total > 0 => 'paid',
                $paidAmount > 0 && $paidAmount < $total => 'partial',
                default => 'unpaid',
            };
        }

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'total' => $total,
            'paid_amount' => $paidAmount,
            'due_amount' => $dueAmount,
            'status' => $status,
        ];
    }

    private function durationDaysForCycle(string $cycle): ?int
    {
        return TenantSubscription::RECURRING_DAYS[$cycle === 'yearly' ? 'annual' : $cycle] ?? 30;
    }

    private function generateUniqueNumber(string $table, string $column, string $prefix): string
    {
        do {
            $number = $prefix.'-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
        } while (Schema::hasTable($table) && DB::table($table)->where($column, $number)->exists());

        return $number;
    }

    private function storeReceipt(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $fileName = (string) Str::uuid().($extension ? ".{$extension}" : '');
        $path = $file->storeAs(self::RECEIPT_DIRECTORY, $fileName, self::RECEIPT_DISK);

        if (! is_string($path) || $path === '') {
            throw new \RuntimeException('The receipt file could not be stored.');
        }

        return $path;
    }

    private function deleteReceipt(?string $path): void
    {
        if ($path && str_starts_with($path, self::RECEIPT_DIRECTORY.'/') && ! str_contains($path, '..')) {
            Storage::disk(self::RECEIPT_DISK)->delete($path);
        }
    }

    private function notifyStatusChange(TenantSubscription $subscription, string $status): void
    {
        $title = $status === 'overdue' ? 'Subscription Overdue' : 'Subscription Expired';
        $type = $status === 'overdue' ? 'warning' : 'danger';

        $this->notifications->notifyAllAdmins(
            $title,
            $subscription->tenant?->name.' subscription is now '.$status.'.',
            $type,
            'subscriptions',
            route('admin.tenant-subscriptions.show', $subscription, false),
            ['tenant_subscription_id' => $subscription->id, 'tenant_id' => $subscription->tenant_id, 'status' => $status],
        );
    }
}
