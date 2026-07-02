@php
    $total = array_sum($items ?: []);
@endphp

@forelse($items as $label => $value)
    @php($percent = $total > 0 ? round(($value / $total) * 100) : 0)
    <div class="mb-3">
        <div class="d-flex justify-content-between gap-3 mb-1">
            <span class="fw-semibold">{{ str($label)->replace('_', ' ')->title() }}</span>
            <span class="text-secondary">{{ $value }} ({{ $percent }}%)</span>
        </div>
        <div class="progress" style="height: 8px;">
            <div class="progress-bar" role="progressbar" style="width: {{ $percent }}%;" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100"></div>
        </div>
    </div>
@empty
    <div class="text-secondary text-center py-4">No analytics data found.</div>
@endforelse
