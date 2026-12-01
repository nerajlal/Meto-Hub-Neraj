<?php

namespace App\Http\Controllers;

use App\Services\LandingAnalytics;
use Illuminate\Http\Request;

class LandingAnalyticsController extends Controller
{
    public function ingest(Request $request, LandingAnalytics $analytics)
    {
        $result = $analytics->ingest($request);

        return response()->json(['ok' => true, 'accepted' => $result['accepted']], $result['status']);
    }
}
