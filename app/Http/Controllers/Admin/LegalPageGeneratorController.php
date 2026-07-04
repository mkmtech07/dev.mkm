<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LegalPageGeneratorRequest;
use App\Models\Page;
use App\Services\ActivityLogger;
use App\Services\LegalPageGeneratorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LegalPageGeneratorController extends Controller
{
    public function index(Request $request, LegalPageGeneratorService $generator): View
    {
        $search = trim((string) $request->query('search'));
        $status = in_array($request->query('status'), ['published', 'draft', 'not_generated'], true)
            ? (string) $request->query('status')
            : '';

        return view('admin.legal-pages.index', [
            'legalPages' => $generator->getExistingLegalPages($search, $status),
            'pageTypes' => $generator->getPageTypes(),
            'search' => $search,
            'status' => $status,
            'generator' => $generator,
        ]);
    }

    public function create(Request $request, LegalPageGeneratorService $generator): View
    {
        $type = $generator->isValidType($request->query('type'))
            ? (string) $request->query('type')
            : $generator->defaultType();
        $existingPage = $generator->pageAlreadyExists($type);

        if ($existingPage) {
            abort_unless($request->user()?->hasPermission('legal_pages.edit'), 403);
        } else {
            abort_unless($request->user()?->hasPermission('legal_pages.create'), 403);
        }

        return $this->formView($generator, $type, $existingPage);
    }

    public function edit(Page $page, LegalPageGeneratorService $generator): View
    {
        $type = $generator->typeForPage($page);
        abort_unless($type, 404);

        return $this->formView($generator, $type, $page);
    }

    public function regenerate(Page $page, LegalPageGeneratorService $generator): View
    {
        $type = $generator->typeForPage($page);
        abort_unless($type, 404);

        return $this->formView($generator, $type, $page, true);
    }

    public function preview(LegalPageGeneratorRequest $request, LegalPageGeneratorService $generator): View
    {
        $this->authorizeSaveIntent($request);

        $data = $request->validated();
        $businessInfo = $generator->businessInfoFromData($data);
        $content = $request->boolean('regenerate') || trim((string) ($data['content'] ?? '')) === ''
            ? $generator->previewContent($data['page_type'], $businessInfo)
            : $generator->sanitizeContent($data['content']);
        $seo = $generator->generateSeoData($data['page_type'], $businessInfo, $data['title']);
        $data['content'] = $content;
        $data['meta_title'] = $data['meta_title'] ?: $seo['meta_title'];
        $data['meta_description'] = $data['meta_description'] ?: $seo['meta_description'];

        $existingPage = ! empty($data['existing_page_id'])
            ? Page::query()->find((int) $data['existing_page_id'])
            : null;

        return view('admin.legal-pages.preview', [
            'pageTypes' => $generator->getPageTypes(),
            'typeLabel' => $generator->typeLabel($data['page_type']),
            'businessInfo' => $businessInfo,
            'payload' => $data,
            'content' => $content,
            'existingPage' => $existingPage,
            'readOnly' => false,
            'generator' => $generator,
        ]);
    }

    public function store(
        LegalPageGeneratorRequest $request,
        LegalPageGeneratorService $generator,
        ActivityLogger $logger
    ): RedirectResponse {
        if (! $request->boolean('confirmed')) {
            return to_route('admin.legal-pages.create', ['type' => $request->input('page_type')])
                ->withInput()
                ->with('error', 'Preview and confirm the legal page before saving it.');
        }
        $this->authorizeSaveIntent($request);

        $result = $generator->createOrUpdatePage($request->validated());
        $page = $result['page'];
        $action = $result['created']
            ? 'generated'
            : ($request->boolean('regenerate') ? 'regenerated' : 'updated');

        $logger->log(
            $action,
            'legal_pages',
            ucfirst($action).' legal page '.$page->title.'.',
            $page,
            $result['old_values'],
            $result['new_values'],
        );

        if ($result['footer_link_created'] && $result['footer_link']) {
            $logger->log(
                'linked_to_footer',
                'legal_pages',
                'Linked legal page '.$page->title.' to the footer.',
                $page,
                null,
                $result['footer_link']->getAttributes(),
            );
        }

        return to_route('admin.legal-pages.index')
            ->with('success', 'Legal page saved successfully.');
    }

    public function show(Page $page, LegalPageGeneratorService $generator): View
    {
        $type = $generator->typeForPage($page);
        abort_unless($type, 404);

        return view('admin.legal-pages.preview', [
            'pageTypes' => $generator->getPageTypes(),
            'typeLabel' => $generator->typeLabel($type),
            'businessInfo' => [],
            'payload' => [
                'page_type' => $type,
                'title' => $page->title,
                'slug' => $page->slug,
                'status' => $page->status ? 'published' : 'draft',
                'meta_title' => $page->meta_title,
                'meta_description' => $page->meta_description,
                'content' => $page->content,
            ],
            'content' => $generator->sanitizeContent($page->content),
            'existingPage' => $page,
            'readOnly' => true,
            'generator' => $generator,
        ]);
    }

    public function toggleStatus(Page $page, LegalPageGeneratorService $generator, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($generator->typeForPage($page), 404);

        $oldValues = $page->getAttributes();
        $page->update(['status' => ! $page->status]);
        $generator->updateCmsPageSeo($page->fresh());

        $logger->log(
            $page->status ? 'published' : 'unpublished',
            'legal_pages',
            ($page->status ? 'Published' : 'Unpublished').' legal page '.$page->title.'.',
            $page,
            $oldValues,
            $page->fresh()->getAttributes(),
        );

        return back()->with('success', 'Legal page publication status updated.');
    }

    public function linkFooter(Page $page, LegalPageGeneratorService $generator, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($generator->typeForPage($page), 404);

        $result = $generator->linkPageToFooter($page);

        if ($result['created'] && $result['link']) {
            $logger->log(
                'linked_to_footer',
                'legal_pages',
                'Linked legal page '.$page->title.' to the footer.',
                $page,
                null,
                $result['link']->getAttributes(),
            );

            return back()->with('success', 'Legal page link added to the footer.');
        }

        return back()->with('success', 'This legal page is already linked in the footer.');
    }

    private function formView(
        LegalPageGeneratorService $generator,
        string $type,
        ?Page $page = null,
        bool $regenerate = false,
    ): View {
        $businessInfo = $generator->getDefaultBusinessInfo();
        $title = $page?->title ?: $generator->defaultTitle($type);
        $seo = $generator->generateSeoData($type, $businessInfo, $title);

        $formData = [
            'page_type' => $type,
            'existing_page_id' => $page?->id,
            'title' => $title,
            'slug' => $page?->slug ?: $generator->defaultSlug($type),
            'business_name' => $businessInfo['business_name'],
            'website_url' => $businessInfo['website_url'],
            'contact_email' => $businessInfo['contact_email'],
            'phone' => $businessInfo['phone'],
            'address' => $businessInfo['address'],
            'country' => $businessInfo['country'],
            'state' => $businessInfo['state'],
            'effective_date' => $businessInfo['effective_date'],
            'last_updated_date' => $businessInfo['last_updated_date'],
            'status' => $page ? ($page->status ? 'published' : 'draft') : 'draft',
            'add_to_footer' => false,
            'regenerate' => $regenerate,
            'meta_title' => $page?->meta_title ?: $seo['meta_title'],
            'meta_description' => $page?->meta_description ?: $seo['meta_description'],
            'content' => $regenerate
                ? $generator->generateContent($type, $businessInfo)
                : ($page?->content ?: $generator->generateContent($type, $businessInfo)),
        ];

        return view('admin.legal-pages.create', [
            'pageTypes' => $generator->getPageTypes(),
            'selectedType' => $type,
            'existingPage' => $page,
            'formData' => $formData,
            'isRegenerate' => $regenerate,
            'generator' => $generator,
        ]);
    }

    private function authorizeSaveIntent(Request $request): void
    {
        $permission = $request->integer('existing_page_id') > 0
            ? 'legal_pages.edit'
            : 'legal_pages.create';

        abort_unless($request->user()?->hasPermission($permission), 403);
    }
}
