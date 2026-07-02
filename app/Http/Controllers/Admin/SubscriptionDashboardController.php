<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SubscriptionService;
use Illuminate\View\View;

class SubscriptionDashboardController extends Controller
{
    public function __invoke(SubscriptionService $subscriptions): View
    {
        return view('admin.subscriptions.dashboard', [
            'stats' => $subscriptions->getDashboardStats(),
        ]);
    }
}
