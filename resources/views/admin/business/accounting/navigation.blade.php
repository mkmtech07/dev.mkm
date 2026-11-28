@php
    $scope = $financialContext->tenant();
    $links = [];
    if ($financeRead) {
        $links = [
            ['Accounting dashboard', route('admin.business.accounting.dashboard', $scope)],
            ['Chart of Accounts', route('admin.business.accounting.accounts', $scope), request()->routeIs('admin.business.accounting.accounts')],
            ['Journal entries', route('admin.business.accounting.journals', $scope), request()->routeIs('admin.business.accounting.journals', 'admin.business.accounting.journal', 'admin.business.accounting.journal.edit')],
            ['Vouchers', route('admin.business.accounting.journal.create', [$scope, 'kind' => 'receipt']), request()->routeIs('admin.business.accounting.journal.create')],
            ['Cash and bank', route('admin.business.accounting.report', [$scope, 'cash'])],
            ['Customer ledgers', route('admin.business.accounting.report', [$scope, 'customers'])],
            ['Supplier ledgers', route('admin.business.accounting.report', [$scope, 'suppliers'])],
            ['Financial reports', route('admin.business.accounting.report', [$scope, 'trial'])],
            ['GST summary', route('admin.business.accounting.report', [$scope, 'gst'])],
            ['Reconciliation', route('admin.business.accounting.report', [$scope, 'reconciliation'])],
        ];
    }
    if ($expenseRead) {
        $documentKind = request()->routeIs('admin.business.expenses.*') ? request()->route('kind') : null;
        $links[] = ['Expenses', route('admin.business.expenses.index', [$scope, 'expense']), $documentKind === 'expense'];
        if ($financeRead) {
            $links[] = ['Other income', route('admin.business.expenses.index', [$scope, 'income']), $documentKind === 'income'];
        }
    }
    if ($financeManage) {
        $links[] = ['Accounting settings', route('admin.business.accounting.settings', $scope)];
    }
@endphp
<x-admin.sidebar-group label="Accounting" icon="calculator" :active="request()->routeIs('admin.business.accounting.*', 'admin.business.expenses.*')">
    @foreach($links as $link)
        <x-admin.sidebar-link :href="$link[1]" :active="$link[2] ?? null">{{ $link[0] }}</x-admin.sidebar-link>
    @endforeach
</x-admin.sidebar-group>
