<?php

namespace App\Services\Billing;

use App\Enums\BusinessRole;
use App\Models\Billing\SalesInvoice;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\ModuleEntitlements;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BillingAccess
{
    public function __construct(private readonly BusinessWorkspace $workspace, private readonly ModuleEntitlements $modules) {}

    public function allows(?BusinessDataContext $context, string $ability): bool
    {
        if (! $context || $context->membership->role === BusinessRole::Staff) {
            return false;
        }

        $role = $context->membership->role;
        $wide = $context->membership->hasBusinessWideAccess();

        return match ($ability) {
            'items', 'invoices', 'payments' => true,
            'manage_items' => $wide || $role === BusinessRole::Manager,
            'settings', 'reverse' => $wide,
            'write_invoice' => $wide || in_array($role, [BusinessRole::Manager, BusinessRole::Cashier], true),
            'credits', 'reports' => $wide || $role === BusinessRole::Accountant,
            'history', 'summary' => $wide || in_array($role, [BusinessRole::Manager, BusinessRole::Accountant], true),
            default => false,
        };
    }

    public function entitled(?BusinessDataContext $context): bool
    {
        return $this->modules->forContext($context)['billing']['enabled'] ?? false;
    }

    public function visibleSales(BusinessDataContext $context, string $model, string $invoiceColumn): Builder
    {
        $records = $context->branchRecords($model, includeInactiveForBusinessWide: true);
        if ($context->membership->role === BusinessRole::Cashier) {
            $records->whereNotExists(DB::table('pos_transactions')->selectRaw('1')
                ->whereColumn('pos_transactions.invoice_id', $records->qualifyColumn($invoiceColumn))
                ->where('pos_transactions.cashier_id', '!=', $context->membership->user_id));
            $records->whereNotExists(DB::table('online_orders')->selectRaw('1')
                ->whereColumn('online_orders.invoice_id', $records->qualifyColumn($invoiceColumn)));
        }

        return $records;
    }

    public function hasPrivateRecipientDetails(SalesInvoice $invoice): bool
    {
        return ! empty($invoice->recipient['gstin']) || ! empty($invoice->recipient['address']) || ! empty($invoice->recipient['delivery_address']);
    }

    public function posDocumentAllowed(BusinessDataContext $context, SalesInvoice $invoice): bool
    {
        return $context->membership->role !== BusinessRole::Cashier || ! $this->hasPrivateRecipientDetails($invoice);
    }

    public function context(Request $request, string $ability): BusinessDataContext
    {
        $context = $this->workspace->dataContext($request);
        abort_unless($this->allows($context, $ability), 403);

        return $context;
    }

    public function write(Request $request, string $ability, bool $transactionalBranch, Closure $write): mixed
    {
        $current = $this->context($request, $ability);
        $branchId = $transactionalBranch ? $current->requireBranch()->id : null;

        return $this->workspace->writeData($request, $current, function (BusinessDataContext $context) use ($ability, $write, $branchId) {
            abort_unless($this->entitled($context) && $this->allows($context, $ability), 403);
            if ($branchId !== null) {
                abort_unless($context->requireBranch()->id === $branchId, 403);
            }

            return $write($context);
        });
    }
}
