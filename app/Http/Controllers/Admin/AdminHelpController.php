<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminHelpService;
use Illuminate\View\View;

class AdminHelpController extends Controller
{
    public function index(AdminHelpService $help): View
    {
        $user = request()->user();

        return view('admin.help.index', [
            'docs' => $help->getAllDocs($user),
            'popularDocs' => $help->popularDocs($user),
            'quickStart' => $help->quickStart(),
            'warnings' => $help->warnings(),
            'quickLinks' => $help->quickLinks($user),
        ]);
    }

    public function show(string $slug, AdminHelpService $help): View
    {
        $doc = $help->getDocBySlug($slug, request()->user());
        abort_unless($doc, 404);

        return view('admin.help.show', [
            'doc' => $doc,
            'docs' => $help->getAllDocs(request()->user()),
        ]);
    }
}
