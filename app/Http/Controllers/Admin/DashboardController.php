<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardStatsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardStatsService $dashboardStats): View
    {
        return view('admin.dashboard', [
            'dashboard' => $dashboardStats->getDashboardData($request->user()),
        ]);
    }
}
