@if($showHr)
    <x-admin.sidebar-group label="HR" icon="person-badge" :active="request()->routeIs('admin.business.hr.*') && ! request()->routeIs('admin.business.hr.me.*')">
        @foreach([
            'dashboard' => 'HR dashboard', 'employees.index' => 'Employees', 'shifts' => 'Shifts',
            'attendance' => 'Attendance', 'attendance.corrections' => 'Attendance corrections', 'holidays' => 'Holidays',
            'leave' => 'Leave requests', 'leave.balances' => 'Leave balances', 'reports' => 'HR reports',
        ] as $name => $label)
            @php
                $active = request()->routeIs('admin.business.hr.'.($name === 'employees.index' ? 'employees.*' : $name));
            @endphp
            <x-admin.sidebar-link :href="route('admin.business.hr.'.$name, $hrTenant)" :active="$active">{{ $label }}</x-admin.sidebar-link>
        @endforeach
        @if($manageHr)
            <x-admin.sidebar-link :href="route('admin.business.hr.categories', [$hrTenant, 'departments'])">Departments</x-admin.sidebar-link>
            <x-admin.sidebar-link :href="route('admin.business.hr.categories', [$hrTenant, 'designations'])">Designations</x-admin.sidebar-link>
            <x-admin.sidebar-link :href="route('admin.business.hr.settings', $hrTenant)">HR settings</x-admin.sidebar-link>
        @endif
    </x-admin.sidebar-group>
@endif
@if($showEmployeePortal)
    <x-admin.sidebar-group label="Employee portal" icon="person-circle" :active="request()->routeIs('admin.business.hr.me.*', 'admin.business.payroll.me.*')">
        <x-admin.sidebar-link :href="route('admin.business.hr.me.index', $hrTenant)" :active="request()->routeIs('admin.business.hr.me.*')">My HR</x-admin.sidebar-link>
        @if($showPersonalPayroll)
            <x-admin.sidebar-link :href="route('admin.business.payroll.me.index', $hrTenant)" :active="request()->routeIs('admin.business.payroll.me.*')">My HR Payroll</x-admin.sidebar-link>
        @endif
    </x-admin.sidebar-group>
@endif
