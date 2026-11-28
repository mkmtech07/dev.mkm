@php
    $payrollLinks = $showPayroll
        ? ['dashboard' => 'Payroll Dashboard', 'runs' => 'Payroll Runs', 'payments' => 'Salary Payments', 'payslips' => 'Payslips', 'financing' => 'Employee Advances and Loans', 'reports' => 'Payroll Reports']
        : ['payments' => 'Payroll settlements', 'financing' => 'Employee financing settlements'];
@endphp
<x-admin.sidebar-group label="Payroll" icon="wallet2" :active="request()->routeIs('admin.business.payroll.*') && ! request()->routeIs('admin.business.payroll.me.*')">
    @foreach($payrollLinks as $name => $label)
        @php
            $destination = 'admin.business.payroll.'.$name;
            $detail = match ($name) {
                'runs' => 'admin.business.payroll.run',
                'payments' => 'admin.business.payroll.obligation',
                'payslips' => 'admin.business.payroll.statement',
                default => $destination,
            };
        @endphp
        <x-admin.sidebar-link :href="route($destination, $payrollTenant)" :active="request()->routeIs($destination, $detail)">{{ $label }}</x-admin.sidebar-link>
    @endforeach
    @if($managePayroll)
        @foreach(\App\Http\Controllers\Admin\Payroll\ConfigurationController::PAGES as $name => $label)
            <x-admin.sidebar-link :href="route('admin.business.payroll.configuration', [$payrollTenant, $name])">{{ $label }}</x-admin.sidebar-link>
        @endforeach
    @endif
    @if($showPayrollCommissions)
        <x-admin.sidebar-link :href="route('admin.business.payroll.commissions', $payrollTenant)">Commission Review</x-admin.sidebar-link>
    @endif
    @if($financeRead)
        <x-admin.sidebar-link :href="route('admin.business.payroll.reconciliation', $payrollTenant)">Payroll Reconciliation</x-admin.sidebar-link>
    @endif
</x-admin.sidebar-group>
