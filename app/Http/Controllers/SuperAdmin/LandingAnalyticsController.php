<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\LandingAnalyticsSession;
use App\Services\LandingAnalytics;
use Illuminate\Http\Request;

class LandingAnalyticsController extends Controller
{
    public function index(Request $request, LandingAnalytics $analytics)
    {
        $filters = $request->validate([
            'period' => 'nullable|in:today,yesterday,7d,30d,custom,all',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d'.($request->filled('from') ? '|after_or_equal:from' : ''),
            'source' => 'nullable|string|max:64',
            'campaign' => 'nullable|string|max:100',
            'device' => 'nullable|string|max:32',
            'traffic' => 'nullable|in:real,human_only,all,bots_internal',
            'outcome' => 'nullable|in:all,converted,abandoned_wizard,clicked_cta,filled_fields',
        ]);

        $filters = array_merge([
            'period' => '7d',
            'source' => 'all',
            'traffic' => 'real',
            'outcome' => 'all',
            'device' => 'all',
            'campaign' => '',
        ], array_filter($filters, fn ($v) => $v !== null));

        $report = $analytics->report($filters);

        return view('super_admin.landing_analytics', compact('report', 'filters'));
    }

    public function showSession(LandingAnalyticsSession $session)
    {
        $session->load([
            'visitor',
            'requestRecord',
            'convertedTenant:id,name,slug',
            'events' => fn ($q) => $q->orderBy('occurred_at')->orderBy('id'),
        ]);

        return view('super_admin.landing_analytics_session', compact('session'));
    }

    public function prune(Request $request, LandingAnalytics $analytics)
    {
        $data = $request->validate([
            'days' => 'required|integer|min:0|max:3650',
        ]);

        $count = $analytics->pruneOlderThan((int) $data['days']);
        $label = (int) $data['days'] === 0 ? 'All landing analytics records cleared.' : "Pruned {$count} old session(s) older than {$data['days']} days.";

        return redirect()->route('super_admin.landing_analytics')->with('success', $label);
    }
}
