@include('admin.proposals.print', [
    'proposal' => $proposal,
    'websiteSettings' => $websiteSettings,
    'publicView' => $publicView ?? true,
])
