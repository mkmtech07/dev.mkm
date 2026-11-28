<section class="card content-card p-3 mt-3">
    <h2 class="h5">Activities</h2>
    <ul class="list-group list-group-flush">
        @forelse($activities as $activity)
            <li class="list-group-item px-0"><a href="{{ route('admin.business.crm.activity.show', [$tenant, $activity->id]) }}">{{ $activity->subject }}</a>
                · {{ \App\Services\Crm\CrmActivities::KINDS[$activity->kind] }} · {{ ucfirst($activity->status) }}
                · {{ str_replace('T', ' ', \App\Services\Crm\CrmSales::local($activity->scheduled_at)) }} IST
            </li>
        @empty<li class="list-group-item px-0">No activities in this workspace scope.</li>@endforelse
    </ul>
    {{ $activities->links() }}
</section>
