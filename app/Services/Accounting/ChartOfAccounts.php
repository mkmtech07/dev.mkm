<?php

namespace App\Services\Accounting;

use App\Models\Billing\SalesPayment;
use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ChartOfAccounts
{
    public const TYPES = [
        'asset' => ['current', 'fixed', 'accumulated_depreciation', 'cash', 'bank', 'clearing'],
        'liability' => ['current', 'non_current'],
        'equity' => ['equity'],
        'income' => ['sales', 'contra_sales', 'other'],
        'expense' => ['cogs', 'operating'],
    ];

    private const GROUPS = ['asset' => ['1000', 'Assets'], 'liability' => ['2000', 'Liabilities'], 'equity' => ['3000', 'Equity'],
        'income' => ['4000', 'Income'], 'expense' => ['5000', 'Expenses']];

    private const ACCOUNTS = [
        'cash' => ['1010', 'Cash in Hand', 'asset', 'cash'],
        'bank' => ['1020', 'Bank Accounts', 'asset', 'bank'],
        'drawer' => ['1030', 'POS Drawers', 'asset', 'cash', true],
        'upi' => ['1040', 'UPI Settlement Clearing', 'asset', 'clearing'],
        'card' => ['1050', 'Card Settlement Clearing', 'asset', 'clearing'],
        'other_clearing' => ['1060', 'Other Payment Clearing', 'asset', 'clearing'],
        'receivable' => ['1100', 'Accounts Receivable', 'asset', 'current', true],
        'inventory' => ['1200', 'Inventory', 'asset', 'current', true],
        'transit' => ['1210', 'Inventory in Transit', 'asset', 'current', true],
        'supplier_credit' => ['1220', 'Unapplied Supplier Credits', 'asset', 'current', true],
        'return_clearing' => ['1230', 'Purchase Return Clearing', 'asset', 'current', true],
        'input_cgst' => ['1310', 'Recorded Input CGST', 'asset', 'current', true],
        'input_sgst' => ['1320', 'Recorded Input SGST', 'asset', 'current', true],
        'input_utgst' => ['1330', 'Recorded Input UTGST', 'asset', 'current', true],
        'input_igst' => ['1340', 'Recorded Input IGST', 'asset', 'current', true],
        'other_asset' => ['1400', 'Other Current Assets', 'asset', 'current'],
        'fixed' => ['1500', 'Fixed Assets', 'asset', 'fixed'],
        'payable' => ['2100', 'Accounts Payable', 'liability', 'current', true],
        'grni' => ['2110', 'Goods Received Not Invoiced', 'liability', 'current', true],
        'expense_payable' => ['2120', 'Operating Expenses Payable', 'liability', 'current', true],
        'output_cgst' => ['2210', 'Output CGST', 'liability', 'current', true],
        'output_sgst' => ['2220', 'Output SGST', 'liability', 'current', true],
        'output_utgst' => ['2230', 'Output UTGST', 'liability', 'current', true],
        'output_igst' => ['2240', 'Output IGST', 'liability', 'current', true],
        'customer_credit' => ['2300', 'Customer Credits', 'liability', 'current', true],
        'advances' => ['2310', 'Customer Advances', 'liability', 'current', true],
        'other_liability' => ['2400', 'Other Current Liabilities', 'liability', 'current'],
        'loans' => ['2500', 'Long-term Borrowings', 'liability', 'non_current'],
        'capital' => ['3100', 'Owner Capital', 'equity', 'equity'],
        'drawings' => ['3200', 'Owner Drawings', 'equity', 'equity', false, 'debit'],
        'opening' => ['3300', 'Opening Balance Equity', 'equity', 'equity', true],
        'retained' => ['3400', 'Retained Earnings', 'equity', 'equity'],
        'products' => ['4100', 'Product Sales', 'income', 'sales', true],
        'services' => ['4200', 'Service Revenue', 'income', 'sales', true],
        'sales_returns' => ['4300', 'Sales Returns and Allowances', 'income', 'contra_sales', true, 'debit'],
        'other_income' => ['4400', 'Other Income', 'income', 'other'],
        'inventory_gain' => ['4500', 'Inventory Adjustment Gain', 'income', 'other', true],
        'rounding' => ['4600', 'Sales Rounding', 'income', 'sales', true],
        'cogs' => ['5100', 'Cost of Goods Sold', 'expense', 'cogs', true],
        'purchase_expense' => ['5200', 'Purchase Expenses', 'expense', 'operating', true],
        'rent' => ['5310', 'Rent', 'expense', 'operating'],
        'electricity' => ['5320', 'Electricity', 'expense', 'operating'],
        'internet' => ['5330', 'Internet and Telephone', 'expense', 'operating'],
        'salaries' => ['5340', 'Salaries', 'expense', 'operating'],
        'transport' => ['5350', 'Transportation', 'expense', 'operating'],
        'office' => ['5360', 'Office Expenses', 'expense', 'operating'],
        'bank_charges' => ['5370', 'Bank Charges', 'expense', 'operating'],
        'inventory_loss' => ['5380', 'Inventory Loss', 'expense', 'operating', true],
        'purchase_variance' => ['5390', 'Purchase Return Cost Variance', 'expense', 'cogs', true],
        'drawer_variance' => ['5395', 'Cash Drawer Variance', 'expense', 'operating', true],
        'other_expense' => ['5400', 'Other Operating Expenses', 'expense', 'operating'],
    ];

    public function records(int $tenant): Builder
    {
        return DB::table('accounting_accounts')->where('tenant_id', $tenant);
    }

    public function seed(BusinessDataContext $context): void
    {
        $tenant = $context->tenant()->id;
        if (DB::table('accounting_settings')->where('tenant_id', $tenant)->exists()) {
            return;
        }
        $profile = DB::table('billing_profiles')->where('tenant_id', $tenant)->where('scope_key', 'business')->value('details');
        $month = $profile ? (int) (json_decode($profile, true, flags: JSON_THROW_ON_ERROR)['fy_start_month'] ?? 4) : 4;
        DB::table('accounting_settings')->insert(['tenant_id' => $tenant, 'year_start_month' => $month, 'created_at' => now(), 'updated_at' => now()]);
        $parents = [];
        foreach (self::GROUPS as $type => [$code, $name]) {
            $parents[$type] = $this->insert($tenant, [
                'code' => $code, 'name' => $name, 'classification' => $type, 'subtype' => 'group', 'system_key' => $type, 'postable' => false,
            ]);
        }
        $ids = [];
        foreach (self::ACCOUNTS as $key => $config) {
            [$code, $name, $type, $subtype] = $config;
            $ids[$key] = $this->insert($tenant, [
                'code' => $code, 'name' => $name, 'classification' => $type, 'subtype' => $subtype, 'system_key' => $key,
                'parent_id' => $parents[$type], 'controlled' => $config[4] ?? false, 'normal_side' => $config[5] ?? $this->normal($type),
            ]);
        }
        foreach (['cash' => 'cash', 'upi' => 'upi', 'card' => 'card', 'bank_transfer' => 'bank', 'cheque' => 'other_clearing', 'other' => 'other_clearing'] as $method => $key) {
            $this->saveMapping($context, $method, $ids[$key], null);
        }
        foreach (['rent', 'electricity', 'internet', 'salaries', 'transport', 'office', 'bank_charges', 'other_expense', 'other_income'] as $key) {
            DB::table('accounting_categories')->insert([
                'tenant_id' => $tenant, 'kind' => $key === 'other_income' ? 'income' : 'expense',
                'name' => self::ACCOUNTS[$key][1], 'account_id' => $ids[$key],
            ]);
        }
    }

    public function save(BusinessDataContext $context, array $data, ?int $id): int
    {
        $tenant = $context->tenant()->id;
        $records = $this->records($tenant);
        $old = $id ? ((clone $records)->find($id) ?? abort(404)) : null;
        abort_if($old?->system_key, 403, 'System account configuration is protected.');
        $data['code'] = strtoupper($data['code']);
        if ((clone $records)->where('code', $data['code'])->when($id, fn (Builder $rows) => $rows->where('id', '!=', $id))->exists()) {
            throw ValidationException::withMessages(['code' => 'This account code is already in use.']);
        }
        $type = $data['classification'];
        if ($data['postable'] && ! in_array($data['subtype'], self::TYPES[$type], true)) {
            throw ValidationException::withMessages(['subtype' => 'Choose a subtype in the account classification.']);
        }
        $branch = $data['branch_id'] ?? null;
        if ($branch) {
            $context->tenant()->branches()->active()->findOrFail($branch);
        }
        $parent = isset($data['parent_id']) ? ((clone $records)->find($data['parent_id']) ?? abort(404)) : null;
        for ($node = $parent; $node; $node = $node->parent_id ? (clone $records)->find($node->parent_id) : null) {
            if ((int) $node->id === $id || ! $node->active || $node->postable || $node->classification !== $type
                || ($node->branch_id !== null && (int) $node->branch_id !== (int) $branch)) {
                throw ValidationException::withMessages(['parent_id' => 'Choose an active group in the same classification and scope outside this account’s subtree.']);
            }
        }
        if ($old) {
            $hasChildren = (clone $records)->where('parent_id', $id)->exists();
            $used = DB::table('accounting_lines')->where('account_id', $id)->exists()
                || DB::table('accounting_mappings')->where('account_id', $id)->exists()
                || DB::table('accounting_categories')->where('account_id', $id)->exists();
            if (($used || $hasChildren) && ($type !== $old->classification || ($branch !== null ? (int) $branch : null) !== ($old->branch_id !== null ? (int) $old->branch_id : null)
                || (bool) $data['postable'] !== (bool) $old->postable || ! $data['active'] || ($data['postable'] && $data['subtype'] !== $old->subtype))) {
                throw ValidationException::withMessages(['account' => 'Accounts used in journals, mappings, categories or as parent groups retain their classification and scope.']);
            }
        }
        $row = [...$data, 'subtype' => $data['postable'] ? $data['subtype'] : 'group', 'branch_id' => $branch,
            'parent_id' => $parent?->id, 'normal_side' => $this->normal($type, $data['subtype']), 'updated_at' => now()];
        if ($old) {
            $records->where('id', $id)->update($row);

            return $id;
        }

        return $this->insert($tenant, $row);
    }

    public function saveMapping(BusinessDataContext $context, string $method, int $account, ?int $branch): void
    {
        $tenant = $context->tenant()->id;
        if ($branch) {
            $context->tenant()->branches()->active()->findOrFail($branch);
        }
        $row = $this->records($tenant)->where('active', true)->where('postable', true)->find($account);
        $options = match ($method) {
            'cash' => ['cash'],
            'bank_transfer' => ['bank', 'clearing'],
            default => ['clearing'],
        };
        if (! isset(SalesPayment::METHODS[$method]) || ! $row || $row->controlled || ! in_array($row->subtype, $options, true)
            || ($row->branch_id !== null && (int) $row->branch_id !== $branch)) {
            throw ValidationException::withMessages(['account_id' => 'Choose an eligible cash, bank or clearing account for the selected payment method and scope.']);
        }
        DB::table('accounting_mappings')->updateOrInsert(['tenant_id' => $tenant, 'scope_id' => $branch ?? 0, 'method' => $method],
            ['branch_id' => $branch, 'account_id' => $account, 'updated_by' => $context->membership->user_id, 'updated_at' => now()]);
    }

    public function method(int $tenant, ?int $branch, string $method): int
    {
        return (int) DB::table('accounting_mappings')->where('tenant_id', $tenant)->where('method', $method)
            ->whereIn('scope_id', [0, $branch ?? 0])->orderByDesc('scope_id')->value('account_id');
    }

    public function ensurePayrollAccounts(int $tenant): void
    {
        $accounts = [
            'payroll_advance' => ['1410', 'Employee Salary Advances', 'asset'],
            'payroll_loan' => ['1420', 'Employee Loans', 'asset'],
            'payroll_interbranch' => ['1430', 'Interbranch Payroll Clearing', 'asset'],
            'salary_payable' => ['2410', 'Salary Payable', 'liability'],
            'payroll_epf' => ['2420', 'EPF Payable', 'liability'],
            'payroll_esi' => ['2430', 'ESI Payable', 'liability'],
            'payroll_pt' => ['2440', 'Professional Tax Payable', 'liability'],
            'payroll_tds' => ['2450', 'Salary TDS Payable', 'liability'],
            'payroll_statutory' => ['2460', 'Other Payroll Statutory Liabilities', 'liability'],
            'payroll_deduction' => ['2470', 'Other Payroll Deductions Payable', 'liability'],
            'payroll_employer' => ['5345', 'Employer Contributions', 'expense'],
            'payroll_unpaid' => ['5346', 'Unpaid Salary Proration', 'expense'],
        ];
        foreach ($accounts as $key => [$preferred, $name, $type]) {
            if ($this->system($tenant, $key)) {
                continue;
            }
            $code = $preferred;
            for ($suffix = 1; $this->records($tenant)->where('code', $code)->exists(); $suffix++) {
                $code = $preferred.'-P'.$suffix;
            }
            $this->insert($tenant, [
                'code' => $code, 'name' => $name, 'classification' => $type,
                'subtype' => $type === 'expense' ? 'operating' : 'current',
                'system_key' => $key, 'controlled' => true, 'parent_id' => $this->system($tenant, $type),
            ]);
        }
    }

    public function system(int $tenant, string $key): int
    {
        return (int) $this->records($tenant)->where('system_key', $key)->value('id');
    }

    private function insert(int $tenant, array $data): int
    {
        return DB::table('accounting_accounts')->insertGetId([
            'tenant_id' => $tenant, 'normal_side' => $this->normal($data['classification']), 'created_at' => now(), 'updated_at' => now(), ...$data,
        ]);
    }

    private function normal(string $type, ?string $subtype = null): string
    {
        if ($type === 'asset' && $subtype === 'accumulated_depreciation') {
            return 'credit';
        }

        return in_array($type, ['asset', 'expense'], true) || $subtype === 'contra_sales' ? 'debit' : 'credit';
    }
}
