<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BrokenLink;
use App\Services\ActivityLogger;
use App\Services\BrokenLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BrokenLinkController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $status = in_array($request->query('status'), BrokenLink::STATUSES, true) ? (string) $request->query('status') : '';
        $dateFrom = trim((string) $request->query('date_from'));
        $dateTo = trim((string) $request->query('date_to'));

        $brokenLinks = BrokenLink::query()
            ->with('fixedRedirect:id,source_path,target_url')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('path', 'like', "%{$search}%")
                        ->orWhere('referrer', 'like', "%{$search}%")
                        ->orWhere('full_url', 'like', "%{$search}%");
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($dateFrom !== '', fn ($query) => $query->whereDate('last_seen_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($query) => $query->whereDate('last_seen_at', '<=', $dateTo))
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 WHEN status = 'ignored' THEN 1 ELSE 2 END")
            ->orderByDesc('hits_count')
            ->orderByDesc('last_seen_at')
            ->paginate(15)
            ->withQueryString();

        $summary = [
            'open' => BrokenLink::query()->where('status', BrokenLink::STATUS_OPEN)->count(),
            'ignored' => BrokenLink::query()->where('status', BrokenLink::STATUS_IGNORED)->count(),
            'fixed' => BrokenLink::query()->where('status', BrokenLink::STATUS_FIXED)->count(),
            'hits' => BrokenLink::query()->sum('hits_count'),
        ];

        return view('admin.broken-links.index', compact('brokenLinks', 'summary', 'search', 'status', 'dateFrom', 'dateTo'));
    }

    public function show(BrokenLink $brokenLink): View
    {
        $brokenLink->load('fixedRedirect');

        return view('admin.broken-links.show', compact('brokenLink'));
    }

    public function createRedirect(BrokenLink $brokenLink): RedirectResponse
    {
        return to_route('admin.redirects.create', ['broken_link_id' => $brokenLink->id]);
    }

    public function ignore(BrokenLink $brokenLink, BrokenLinkService $brokenLinks, ActivityLogger $logger): RedirectResponse
    {
        $oldValues = $brokenLink->getAttributes();
        $brokenLink = $brokenLinks->ignoreBrokenLink($brokenLink);

        $logger->log(
            'ignored',
            'broken_links',
            'Ignored broken link '.$brokenLink->path.'.',
            $brokenLink,
            $oldValues,
            $brokenLink->getAttributes(),
        );

        return back()->with('success', 'Broken link ignored.');
    }

    public function markFixed(BrokenLink $brokenLink, BrokenLinkService $brokenLinks, ActivityLogger $logger): RedirectResponse
    {
        $oldValues = $brokenLink->getAttributes();
        $brokenLink = $brokenLinks->markFixed($brokenLink);

        $logger->log(
            'fixed',
            'broken_links',
            'Marked broken link '.$brokenLink->path.' as fixed.',
            $brokenLink,
            $oldValues,
            $brokenLink->getAttributes(),
        );

        return back()->with('success', 'Broken link marked as fixed.');
    }

    public function destroy(BrokenLink $brokenLink, ActivityLogger $logger): RedirectResponse
    {
        $oldValues = $brokenLink->getAttributes();
        $brokenLink->delete();

        $logger->log(
            'delete',
            'broken_links',
            'Deleted broken link log '.$brokenLink->path.'.',
            $brokenLink,
            $oldValues,
            null,
        );

        return to_route('admin.broken-links.index')
            ->with('success', 'Broken link deleted.');
    }

    public function clearIgnored(BrokenLinkService $brokenLinks, ActivityLogger $logger): RedirectResponse
    {
        $deleted = $brokenLinks->clearIgnored();

        $logger->log(
            'delete',
            'broken_links',
            'Cleared '.$deleted.' ignored broken link logs.',
        );

        return to_route('admin.broken-links.index')
            ->with('success', 'Ignored broken links cleared.');
    }
}
