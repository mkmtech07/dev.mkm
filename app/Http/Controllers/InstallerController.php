<?php

namespace App\Http\Controllers;

use App\Http\Requests\InstallerRequest;
use App\Services\InstallerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Throwable;

class InstallerController extends Controller
{
    public function index(InstallerService $installer): View
    {
        abort_unless($installer->canInstall(), 404);

        $report = $installer->report();

        if (! $report['can_install']) {
            return view('installer.blocked', compact('report'));
        }

        return view('installer.index', compact('report'));
    }

    public function store(InstallerRequest $request, InstallerService $installer): RedirectResponse
    {
        try {
            $result = $installer->run($request->installData());
        } catch (Throwable) {
            return back()
                ->withInput($request->except(['admin_password', 'admin_password_confirmation']))
                ->with('error', 'Installation could not be completed. Review server readiness and the installation lock.');
        }

        return to_route('installer.welcome')
            ->with('success', $result['message'])
            ->with('installer_results', $result['results']);
    }
}
