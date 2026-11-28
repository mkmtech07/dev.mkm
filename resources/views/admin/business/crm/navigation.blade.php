@php
    $onSupportPage = request()->routeIs('admin.business.crm.support.*');
@endphp
<x-admin.sidebar-group label="CRM" icon="person-lines-fill" :active="! $onSupportPage && request()->routeIs('admin.business.crm.*')">
    @foreach([
        ['dashboard', [], 'CRM dashboard'], ['list', ['leads'], 'Leads'], ['list', ['opportunities'], 'Opportunities'],
        ['board', [], 'Sales pipeline'], ['list', ['activities'], 'Activities and tasks'], ['list', ['activities', 'activity_kind' => 'follow_up'], 'Follow-ups'],
        ['calendar', [], 'Calendar'], ['inbox', [], 'CRM reminders'], ['reports', [], 'CRM reports'],
        ['segments', [], 'Customers and segments'], ['targets', [], 'Sales targets'],
        ...($configureCrm ? [['campaigns', [], 'Campaigns'], ['settings', [], 'CRM settings']] : []),
    ] as [$name, $parameters, $label])
        @php
            $destination = 'admin.business.crm.'.$name;
            $active = request()->routeIs($destination);
            if ($name === 'list') {
                $activityKind = request()->query('activity_kind') === 'follow_up' ? 'follow_up' : null;
                $active = request()->routeIs($destination, 'admin.business.crm.record', 'admin.business.crm.create', 'admin.business.crm.edit')
                    && request()->route('kind') === $parameters[0]
                    && ($parameters[0] !== 'activities' || ($parameters['activity_kind'] ?? null) === $activityKind);
            }
        @endphp
        <x-admin.sidebar-link :href="route($destination, [$crmTenant, ...$parameters])" :active="$active">{{ $label }}</x-admin.sidebar-link>
    @endforeach
</x-admin.sidebar-group>

@if($showCrmSupport || $configureCrmSupport)
    <x-admin.sidebar-group label="Customer support" icon="headset" :active="$onSupportPage">
        @if($showCrmSupport)
            @foreach([['index', [], 'Support dashboard'], ['index', ['view' => 'mine'], 'My assigned tickets'],
                ['index', ['view' => 'unassigned'], 'Unassigned tickets'], ['index', ['view' => 'overdue'], 'Overdue tickets'],
                ['reports', [], 'Support reports']] as [$name, $parameters, $label])
                @php
                    $destination = 'admin.business.crm.support.'.$name;
                    $active = request()->routeIs($destination) && ($name !== 'index' || request()->query('view') === ($parameters['view'] ?? null));
                @endphp
                <x-admin.sidebar-link :href="route($destination, [$crmTenant, ...$parameters])" :active="$active">{{ $label }}</x-admin.sidebar-link>
            @endforeach
        @endif
        @if($configureCrmSupport)
            <x-admin.sidebar-link :href="route('admin.business.crm.support.settings', $crmTenant)">Support categories and SLA settings</x-admin.sidebar-link>
        @endif
    </x-admin.sidebar-group>
@endif
