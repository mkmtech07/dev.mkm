<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomErrorPageRequest;
use App\Models\CustomErrorPage;
use App\Services\ActivityLogger;
use App\Services\CustomErrorPageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CustomErrorPageController extends Controller
{
    public function index(CustomErrorPageService $service): View
    {
        $service->seedDefaultPages();

        $pages = CustomErrorPage::query()
            ->with('updater:id,name')
            ->whereIn('error_code', CustomErrorPage::REQUIRED_CODES)
            ->requiredOrder()
            ->get();

        return view('admin.custom-error-pages.index', compact('pages'));
    }

    public function edit(CustomErrorPage $customErrorPage): View
    {
        return view('admin.custom-error-pages.edit', [
            'errorPage' => $customErrorPage,
        ]);
    }

    public function update(
        CustomErrorPageRequest $request,
        CustomErrorPage $customErrorPage,
        CustomErrorPageService $service,
        ActivityLogger $logger,
    ): RedirectResponse {
        $oldValues = $customErrorPage->getAttributes();
        $page = $service->updateErrorPage($customErrorPage, $request->validated(), $request->user());

        $logger->log(
            'update',
            'custom_error_pages',
            'Updated custom error page '.$page->error_code.'.',
            $page,
            $oldValues,
            $page->getAttributes(),
        );

        return to_route('admin.custom-error-pages.edit', $page)
            ->with('success', 'Error page updated successfully.');
    }

    public function preview(CustomErrorPage $customErrorPage, CustomErrorPageService $service): View
    {
        return view('errors.layout', [
            'errorPage' => $service->renderErrorPageData($customErrorPage->error_code, $customErrorPage, true),
        ]);
    }

    public function reset(
        CustomErrorPage $customErrorPage,
        CustomErrorPageService $service,
        ActivityLogger $logger,
    ): RedirectResponse {
        $oldValues = $customErrorPage->getAttributes();
        $page = $service->resetToDefault($customErrorPage, request()->user());

        $logger->log(
            'reset',
            'custom_error_pages',
            'Reset custom error page '.$page->error_code.' to default content.',
            $page,
            $oldValues,
            $page->getAttributes(),
        );

        return to_route('admin.custom-error-pages.edit', $page)
            ->with('success', 'Error page reset to default content.');
    }

    public function toggleStatus(CustomErrorPage $customErrorPage, CustomErrorPageService $service, ActivityLogger $logger): RedirectResponse
    {
        $oldValues = $customErrorPage->getAttributes();
        $page = $service->toggleStatus($customErrorPage, request()->user());

        $logger->log(
            'status',
            'custom_error_pages',
            'Changed status for custom error page '.$page->error_code.'.',
            $page,
            $oldValues,
            $page->getAttributes(),
        );

        return back()->with('success', 'Error page status updated successfully.');
    }
}
