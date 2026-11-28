@extends('layouts.admin')

@section('title', 'My Plan')
@section('page-title', 'My Plan')

@section('content')
    @php
        $enabled = array_filter($access['modules'], fn ($module) => $module['enabled']);
        $subscription = $access['subscription'];
        $sources = array_column($enabled, 'source');
        $accessName = match (true) {
            $access['plan'] !== null => $access['plan']->name,
            $subscription !== null => 'Custom subscription',
            in_array('Business override', $sources, true) => 'Manual business access',
            in_array('Legacy workspace', $sources, true) => 'Legacy workspace access',
            default => 'No assigned plan',
        };
    @endphp
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card content-card">
                <div class="card-header"><h2 class="h5 mb-0">{{ $tenant->name }}</h2></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-sm-5">Plan</dt><dd class="col-sm-7">{{ $accessName }}</dd>
                        @if($access['type'])<dt class="col-sm-5">Access type</dt><dd class="col-sm-7">{{ \App\Models\TenantSubscription::label($access['type']) }}</dd>@endif
                        <dt class="col-sm-5">Subscription status</dt><dd class="col-sm-7">{{ \App\Models\TenantSubscription::label($access['status']) }}</dd>
                        @if($subscription)
                            <dt class="col-sm-5">Expires</dt><dd class="col-sm-7">{{ $access['expiry']?->toFormattedDateString() ?? ($access['status'] === 'missing_expiry' ? 'Date required' : 'No expiry date set') }}</dd>
                            @if($subscription->subscription_number)<dt class="col-sm-5">Reference</dt><dd class="col-sm-7">{{ $subscription->subscription_number }}</dd>@endif
                            <dt class="col-sm-5">Renewal</dt><dd class="col-sm-7">{{ $subscription->auto_renew ? 'Renewal requested' : 'Manual renewal' }}</dd>
                        @endif
                    </dl>
                    <p class="text-secondary small mt-2 mb-0">Contact your platform administrator to change access or renew.</p>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card content-card">
                <div class="card-header"><h2 class="h5 mb-0">Enabled modules</h2></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th scope="col">Module</th><th scope="col">Source</th><th scope="col">Usage limit</th></tr></thead>
                        <tbody>
                            @forelse($enabled as $key => $module)
                                <tr>
                                    <td>{{ $registry[$key]['name'] }}@if($key === 'website_cms')<div class="small text-secondary">Existing CMS policies apply</div>@endif</td>
                                    <td>{{ $module['source'] }}</td>
                                    <td>{{ isset($registry[$key]['limit']) ? ($module['limit'] === null ? 'Unlimited' : $module['limit'].' '.str('record')->plural($module['limit'])) : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="p-4 text-center text-secondary">No optional modules are enabled.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
