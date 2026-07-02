<?php

namespace App\Http\Controllers;

use App\Services\AnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

class PublicAnalyticsController extends Controller
{
    public function track(Request $request, AnalyticsService $analytics): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'url' => ['nullable', 'string', 'max:1000'],
            'path' => ['required', 'string', 'max:500'],
            'page_title' => ['nullable', 'string', 'max:255'],
            'referrer' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => true]);
        }

        try {
            $request->merge($validator->validated());
            $analytics->trackPageView($request);
        } catch (Throwable) {
            // Visitor tracking is an enhancement; the public site should never fail because of analytics.
        }

        return response()->json(['success' => true]);
    }
}
