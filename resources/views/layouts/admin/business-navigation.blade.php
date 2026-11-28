<div class="admin-nav-label">Workspace</div>
<x-admin.sidebar-link :href="route('admin.business.dashboard')" icon="house-door" :active="request()->routeIs('admin.business.dashboard')">
    Business dashboard
</x-admin.sidebar-link>

@if($currentBusinessMembership)
    @php
        $businessTenant = $currentBusinessMembership->tenant;
        $showBranches = $canViewBranches && ($currentBusinessMembership->hasBusinessWideAccess() || $availableBranches->isNotEmpty());
        $showBusinessSettings = Gate::allows('manageBusinessSettings', $businessTenant);
        $showMembers = Gate::allows('manageBusinessMembers', $businessTenant);
        $showPlan = Gate::allows('viewBusinessPlan', $businessTenant);
    @endphp

    @if($showBranches || $showBusinessSettings || $showMembers || $showPlan)
        <x-admin.sidebar-group label="Business administration" icon="buildings" :active="request()->routeIs('admin.business.branches.*', 'admin.business.settings.*', 'admin.business.members.*', 'admin.business.plan')">
            @if($showBranches)
                <x-admin.sidebar-link :href="route('admin.business.branches.index', $businessTenant)" :active="request()->routeIs('admin.business.branches.*')">
                    Branches
                </x-admin.sidebar-link>
            @endif
            @if($showMembers)
                <x-admin.sidebar-link :href="route('admin.business.members.index', $businessTenant)" :active="request()->routeIs('admin.business.members.*')">
                    Members
                </x-admin.sidebar-link>
            @endif
            @if($showBusinessSettings)
                <x-admin.sidebar-link :href="route('admin.business.settings.edit', $businessTenant)" :active="request()->routeIs('admin.business.settings.*')">
                    Business settings
                </x-admin.sidebar-link>
            @endif
            @if($showPlan)
                <x-admin.sidebar-link :href="route('admin.business.plan', $businessTenant)" :active="request()->routeIs('admin.business.plan')">
                    My Plan
                </x-admin.sidebar-link>
            @endif
        </x-admin.sidebar-group>
    @endif

    @if($canViewCustomers || $billingContext || $posContext || $quotationContext || $showEcommerce || $showCrm)
        <div class="admin-nav-label">Sales &amp; customers</div>
        @if($canViewCustomers)
            <x-admin.sidebar-link :href="route('admin.business.customers.index', $businessTenant)" icon="people" :active="request()->routeIs('admin.business.customers.*')">
                Customers
            </x-admin.sidebar-link>
        @endif
        @if($billingContext)
            @include('admin.business.billing.navigation')
        @endif
        @if($posContext)
            @include('admin.business.pos.navigation')
        @endif
        @if($quotationContext)
            @include('admin.business.quotations.navigation')
        @endif
        @if($showEcommerce)
            <x-admin.sidebar-link :href="route('admin.business.ecommerce.index', $businessTenant)" icon="shop" :active="request()->routeIs('admin.business.ecommerce.*')">
                E-commerce
            </x-admin.sidebar-link>
        @endif
        @if($showCrm)
            @include('admin.business.crm.navigation', ['crmTenant' => $businessTenant])
        @endif
    @endif

    @if($inventoryContext || $erpNavigation)
        <div class="admin-nav-label">Operations</div>
        @if($inventoryContext)
            @include('admin.business.inventory.navigation')
        @endif
        @if($erpNavigation)
            <x-admin.sidebar-group label="ERP" icon="grid" :active="request()->routeIs('admin.business.erp.*')">
                @foreach($erpNavigation as $name => $label)
                    @php
                        $route = 'admin.business.erp.'.$name;
                    @endphp
                    <x-admin.sidebar-link :href="route($route, $businessTenant)" :active="request()->routeIs($route, $route.'.*')">
                        {{ $label }}
                    </x-admin.sidebar-link>
                @endforeach
            </x-admin.sidebar-group>
        @endif
    @endif

    @if($financialContext || $showHr || $showEmployeePortal || $showPayroll || $showPayrollHistory)
        <div class="admin-nav-label">Finance &amp; people</div>
        @if($financialContext)
            @include('admin.business.accounting.navigation')
        @endif
        @if($showHr || $showEmployeePortal)
            @include('admin.business.hr.navigation', ['hrTenant' => $businessTenant])
        @endif
        @if($showPayroll || $showPayrollHistory)
            @include('admin.business.payroll.navigation', ['payrollTenant' => $businessTenant])
        @endif
    @endif
@endif
