<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RedirectRequest;
use App\Models\BrokenLink;
use App\Models\Redirect;
use App\Services\ActivityLogger;
use App\Services\RedirectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RedirectController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $statusCode = (int) $request->query('status_code');
        $type = in_array($request->query('type'), Redirect::TYPES, true) ? (string) $request->query('type') : '';
        $active = in_array($request->query('active'), ['active', 'inactive'], true) ? (string) $request->query('active') : '';

        $redirects = Redirect::query()
            ->with(['creator:id,name', 'updater:id,name'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('source_path', 'like', "%{$search}%")
                        ->orWhere('target_url', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when(in_array($statusCode, Redirect::STATUS_CODES, true), fn ($query) => $query->where('status_code', $statusCode))
            ->when($type !== '', fn ($query) => $query->where('type', $type))
            ->when($active === 'active', fn ($query) => $query->where('is_active', true))
            ->when($active === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString();

        $summary = [
            'active' => Redirect::query()->where('is_active', true)->count(),
            'inactive' => Redirect::query()->where('is_active', false)->count(),
            'hits' => Redirect::query()->sum('hits_count'),
            'broken_fixes' => Redirect::query()->where('type', Redirect::TYPE_BROKEN_LINK_FIX)->count(),
        ];

        return view('admin.redirects.index', compact('redirects', 'summary', 'search', 'statusCode', 'type', 'active'));
    }

    public function create(Request $request): View
    {
        $brokenLink = $request->integer('broken_link_id') > 0
            ? BrokenLink::query()->find($request->integer('broken_link_id'))
            : null;

        $redirect = new Redirect([
            'source_path' => $brokenLink?->path ?: '',
            'target_url' => '',
            'status_code' => 301,
            'type' => $brokenLink ? Redirect::TYPE_BROKEN_LINK_FIX : Redirect::TYPE_MANUAL,
            'is_active' => true,
        ]);

        return view('admin.redirects.create', compact('redirect', 'brokenLink'));
    }

    public function store(
        RedirectRequest $request,
        RedirectService $redirects,
        ActivityLogger $logger,
    ): RedirectResponse {
        $brokenLink = $request->integer('broken_link_id') > 0
            ? BrokenLink::query()->find($request->integer('broken_link_id'))
            : null;
        $brokenLinkOldValues = $brokenLink?->getAttributes();

        $redirect = $brokenLink
            ? $redirects->createFromBrokenLink($brokenLink, $request->validated(), $request->user())
            : $redirects->createRedirect($request->validated(), $request->user());

        if ($brokenLink) {
            $logger->log(
                'fixed',
                'broken_links',
                'Marked broken link '.$brokenLink->path.' as fixed by redirect.',
                $brokenLink->fresh(),
                $brokenLinkOldValues,
                $brokenLink->fresh()->getAttributes(),
            );
        }

        return to_route('admin.redirects.index')
            ->with('success', 'Redirect saved successfully.');
    }

    public function show(Redirect $redirect): View
    {
        $redirect->load(['creator:id,name,email', 'updater:id,name,email']);

        return view('admin.redirects.show', compact('redirect'));
    }

    public function edit(Redirect $redirect): View
    {
        return view('admin.redirects.edit', [
            'redirect' => $redirect,
            'brokenLink' => null,
        ]);
    }

    public function update(
        RedirectRequest $request,
        Redirect $redirect,
        RedirectService $redirects,
    ): RedirectResponse {
        $redirects->updateRedirect($redirect, $request->validated(), $request->user());

        return to_route('admin.redirects.index')
            ->with('success', 'Redirect updated successfully.');
    }

    public function destroy(Redirect $redirect): RedirectResponse
    {
        $redirect->delete();

        return to_route('admin.redirects.index')
            ->with('success', 'Redirect deleted successfully.');
    }

    public function toggleStatus(Redirect $redirect): RedirectResponse
    {
        $redirect->update([
            'is_active' => ! $redirect->is_active,
            'updated_by' => request()->user()?->id,
        ]);

        return back()->with('success', 'Redirect status updated successfully.');
    }

    public function test(Redirect $redirect, RedirectService $redirects): RedirectResponse
    {
        $result = $redirects->testRedirect($redirect);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }
}
