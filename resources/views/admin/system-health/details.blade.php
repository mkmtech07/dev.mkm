<div class="card content-card h-100">
    <div class="card-header d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <h2 class="h5 mb-0">{{ $category['label'] }}</h2>
        <div class="d-flex flex-wrap gap-1">
            @foreach(collect($category['checks'])->countBy('status') as $status => $count)
                <span class="badge {{ $statusClasses[$status] ?? 'text-bg-secondary' }}">{{ ucfirst($status) }}: {{ $count }}</span>
            @endforeach
        </div>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 22%;">Check</th>
                    <th style="width: 12%;">Status</th>
                    <th>Message</th>
                    <th>Suggestion</th>
                </tr>
            </thead>
            <tbody>
                @forelse($category['checks'] as $check)
                    <tr>
                        <td class="fw-semibold">{{ $check['name'] }}</td>
                        <td><span class="badge {{ $statusClasses[$check['status']] ?? 'text-bg-secondary' }}">{{ ucfirst($check['status']) }}</span></td>
                        <td>{{ $check['message'] }}</td>
                        <td class="text-secondary">{{ $check['suggestion'] ?: 'None' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="py-4 text-center text-secondary" colspan="4">No checks in this category.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
