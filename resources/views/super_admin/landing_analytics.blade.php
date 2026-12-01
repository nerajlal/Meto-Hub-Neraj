@extends('super_admin.layouts.app')
@section('title', 'Ad & Landing Funnel Analytics')
@section('content')
@php
    $summary = $report['summary'];
    $funnel = $report['funnel'];
    $ctaBreakdown = $report['ctaBreakdown'];
    $fieldFunnel = $report['fieldFunnel'];
    $sources = $report['sources'];
    $campaigns = $report['campaigns'];
    $browsers = $report['browsers'];
    $devices = $report['devices'];
    $sessions = $report['sessions'];
    $sessionFieldMap = $report['sessionFieldMap'];
    $availableCampaigns = $report['availableCampaigns'];
    $fieldLabels = \App\Services\LandingAnalytics::TRACKABLE_FIELDS;

    $tip = fn (string $text) => '<span class="sa-info-tip ms-1" tabindex="0" role="button" data-bs-toggle="tooltip" data-bs-placement="top" title="'.e($text).'" aria-label="'.e($text).'"><i class="fas fa-info-circle"></i></span>';

    $classificationTips = [
        'likely_human' => 'Visitor loaded the page, kept it visible, interacted (scrolled/clicked/typed), and either stayed active >= 5s or clicked Get Started.',
        'unclassified' => 'Page loaded, but visitor has not yet shown >= 5s of active interaction (e.g. quick bounce or blocked JS).',
        'known_bot' => 'Recognized crawler such as Meta/Facebook link previewer, Googlebot, or Bingbot.',
        'suspected_automated' => 'Headless browser, scraper User-Agent, or abnormal burst of >180 events per minute.',
        'internal' => 'Visit while signed in as Super Admin or Store Admin, excluded from real ad metrics by default.',
    ];

    $funnelTips = [
        'Homepage Loaded' => 'Sessions where the homepage finished loading in the visitor browser.',
        'Engaged / Interacted' => 'Visitor tapped, clicked, scrolled, or pressed a key while the tab was visible.',
        'Clicked Get Started' => 'Visitor clicked any Get Started, Start Free Trial, or Create Store CTA button.',
        'Opened Signup Wizard' => 'The 3-step Create Your Store modal opened.',
        'Clicked / Focused a Field' => 'Visitor clicked into at least one input field inside the signup wizard.',
        'Completed Step 1 (About You)' => 'Filled Name, Email, and WhatsApp/Phone and moved to Step 2.',
        'Completed Step 2 (Business)' => 'Filled Business Name and Country and moved to Step 3.',
        'Clicked Create Store' => 'Clicked the final Create My Store submit button on Step 3.',
        'Store Created (Confirmed)' => 'Server confirmed the new store account and database record were created.',
    ];
@endphp

<style>
.sa-info-tip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #94a3b8;
    font-size: 12px;
    cursor: help;
    vertical-align: middle;
    transition: color 0.15s ease;
}
.sa-info-tip:hover,
.sa-info-tip:focus {
    color: #0f172a;
    outline: none;
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold text-dark mb-1">Homepage, Meta Ads &amp; Signup Funnel</h1>
        <p class="text-muted small mb-0">First-party tracking of homepage visits, Get Started button clicks, wizard field interactions, and confirmed store signups (zero PII stored).</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <form method="POST" action="{{ route('super_admin.landing_analytics.prune') }}" onsubmit="return confirm('Delete analytics records older than {{ config('marketing.analytics.retention_days', 90) }} days?');">
            @csrf
            <input type="hidden" name="days" value="{{ config('marketing.analytics.retention_days', 90) }}">
            <button type="submit" class="btn btn-sm btn-outline-secondary">Prune &gt; {{ config('marketing.analytics.retention_days', 90) }}d</button>
        </form>
        <form method="POST" action="{{ route('super_admin.landing_analytics.prune') }}" onsubmit="return confirm('Clear all recorded landing analytics data? This cannot be undone.');">
            @csrf
            <input type="hidden" name="days" value="0">
            <button type="submit" class="btn btn-sm btn-outline-danger">Clear Data</button>
        </form>
    </div>
</div>

<!-- Filters -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('super_admin.landing_analytics') }}" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1" for="f-period">Date range</label>
                <select id="f-period" name="period" class="form-select form-select-sm" onchange="document.getElementById('custom-dates-row').classList.toggle('d-none', this.value !== 'custom')">
                    @foreach(['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'custom' => 'Custom range', 'all' => 'All time'] as $val => $lbl)
                        <option value="{{ $val }}" @selected(($filters['period'] ?? '7d') === $val)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1" for="f-source">
                    Traffic source {!! $tip('Detected automatically from UTM parameters (utm_source, utm_medium), Meta fbclid, referrer domain, and Instagram/Facebook In-App Browsers.') !!}
                </label>
                <select id="f-source" name="source" class="form-select form-select-sm">
                    <option value="all" @selected(($filters['source'] ?? 'all') === 'all')>All sources</option>
                    <option value="meta_all" @selected(($filters['source'] ?? '') === 'meta_all')>All Meta Ads (IG + FB + Meta)</option>
                    @foreach(['Instagram Ads', 'Facebook Ads', 'Meta Ads', 'Instagram Organic', 'Facebook Organic', 'WhatsApp', 'Google Search', 'Other campaigns', 'Referral', 'Direct or unknown'] as $src)
                        <option value="{{ $src }}" @selected(($filters['source'] ?? '') === $src)>{{ $src }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1" for="f-campaign">Campaign (UTM)</label>
                <select id="f-campaign" name="campaign" class="form-select form-select-sm">
                    <option value="">All campaigns</option>
                    @foreach($availableCampaigns as $camp)
                        <option value="{{ $camp }}" @selected(($filters['campaign'] ?? '') === $camp)>{{ $camp }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1" for="f-traffic">
                    Traffic quality {!! $tip('Filters out bots (like Meta link crawlers) and your own admin visits so ad metrics stay accurate.') !!}
                </label>
                <select id="f-traffic" name="traffic" class="form-select form-select-sm">
                    <option value="real" @selected(($filters['traffic'] ?? 'real') === 'real')>Exclude bots &amp; internal</option>
                    <option value="human_only" @selected(($filters['traffic'] ?? '') === 'human_only')>Verified human only</option>
                    <option value="all" @selected(($filters['traffic'] ?? '') === 'all')>All traffic</option>
                    <option value="bots_internal" @selected(($filters['traffic'] ?? '') === 'bots_internal')>Bots &amp; internal only</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1" for="f-outcome">Visitor outcome</label>
                <select id="f-outcome" name="outcome" class="form-select form-select-sm">
                    <option value="all" @selected(($filters['outcome'] ?? 'all') === 'all')>All sessions</option>
                    <option value="clicked_cta" @selected(($filters['outcome'] ?? '') === 'clicked_cta')>Clicked Get Started</option>
                    <option value="filled_fields" @selected(($filters['outcome'] ?? '') === 'filled_fields')>Filled any field</option>
                    <option value="abandoned_wizard" @selected(($filters['outcome'] ?? '') === 'abandoned_wizard')>Opened wizard, not signed up</option>
                    <option value="converted" @selected(($filters['outcome'] ?? '') === 'converted')>Signed up (Confirmed)</option>
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-dark flex-grow-1">Apply</button>
                <a href="{{ route('super_admin.landing_analytics') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
            <div id="custom-dates-row" class="col-12 d-flex flex-wrap gap-2 align-items-center mt-2 {{ ($filters['period'] ?? '7d') === 'custom' ? '' : 'd-none' }}">
                <label class="small text-muted mb-0" for="f-from">From</label>
                <input id="f-from" type="date" name="from" value="{{ $filters['from'] ?? ($report['from']?->toDateString() ?? '') }}" class="form-control form-control-sm" style="width:auto">
                <label class="small text-muted mb-0" for="f-to">To</label>
                <input id="f-to" type="date" name="to" value="{{ $filters['to'] ?? ($report['to']?->toDateString() ?? '') }}" class="form-control form-control-sm" style="width:auto">
            </div>
        </form>
    </div>
</div>

<!-- Top KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted text-uppercase fw-semibold" style="font-size:11px">
                Homepage Visits {!! $tip('Sessions group a visitor activity within 30 minutes. Unique browsers count distinct browsers via local storage. Page loads count total HTTP requests to the homepage.') !!}
            </div>
            <div class="fs-3 fw-bold text-dark mt-1">{{ number_format($summary['total_sessions']) }}</div>
            <div class="small text-muted mt-1">{{ number_format($summary['unique_visitors']) }} unique browsers · {{ number_format($summary['total_requests']) }} page loads</div>
        </div></div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted text-uppercase fw-semibold" style="font-size:11px">
                Meta Ads Traffic {!! $tip('Combined sessions from Instagram Ads, Facebook Ads, and Meta Ads. Active time only counts seconds while the tab is open and the user is interacting (via 10s heartbeats).') !!}
            </div>
            <div class="fs-3 fw-bold text-primary mt-1">{{ number_format($summary['meta_sessions']) }}</div>
            <div class="small text-muted mt-1">{{ $summary['meta_share'] }}% of filtered visits · Avg {{ $summary['avg_active_seconds'] }}s active</div>
        </div></div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted text-uppercase fw-semibold" style="font-size:11px">
                Clicked Get Started {!! $tip('Sessions where the visitor clicked any Get Started / Start Free Trial button, and how many opened the 3-step signup modal.') !!}
            </div>
            <div class="fs-3 fw-bold text-warning mt-1">{{ number_format($summary['get_started_sessions']) }}</div>
            <div class="small text-muted mt-1">{{ $summary['get_started_ctr'] }}% click rate · {{ number_format($summary['wizard_opened_sessions']) }} opened wizard</div>
        </div></div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted text-uppercase fw-semibold" style="font-size:11px">
                Stores Created {!! $tip('Verified on the server when a new store is actually created in the database. CTA-to-signup shows % of Get Started clickers who finished creating a store.') !!}
            </div>
            <div class="fs-3 fw-bold text-success mt-1">{{ number_format($summary['converted_sessions']) }}</div>
            <div class="small text-muted mt-1">{{ $summary['overall_conversion_rate'] }}% visit-to-signup · {{ $summary['cta_to_signup_rate'] }}% CTA-to-signup</div>
        </div></div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Step-by-step Funnel -->
    <div class="col-12 col-lg-6">
        <div class="card h-100">
            <div class="card-header bg-white py-3">
                <h2 class="h6 fw-bold text-dark mb-0">
                    Homepage-to-Store Conversion Funnel {!! $tip('Shows step-by-step drop-off from homepage load all the way to confirmed store creation.') !!}
                </h2>
            </div>
            <div class="card-body">
                <div class="vstack gap-3">
                    @foreach($funnel as $stage)
                        <div>
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="fw-medium text-dark">
                                    {{ $stage['label'] }}
                                    @if(isset($funnelTips[$stage['label']]))
                                        {!! $tip($funnelTips[$stage['label']]) !!}
                                    @endif
                                </span>
                                <span class="fw-semibold">{{ number_format($stage['count']) }} <span class="text-muted">({{ $stage['rate'] }}%)</span></span>
                            </div>
                            <div class="progress" style="height: 8px;">
                                <div class="progress-bar bg-dark" role="progressbar" style="width: {{ min(100, $stage['rate']) }}%;" aria-valuenow="{{ $stage['rate'] }}" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <!-- Which Get Started CTA Was Clicked -->
    <div class="col-12 col-lg-6">
        <div class="card h-100">
            <div class="card-header bg-white py-3">
                <h2 class="h6 fw-bold text-dark mb-0">
                    Which "Get Started" Buttons Were Clicked {!! $tip('Breaks down clicks by exact button placement on the page so you know whether Hero, Header, or Pricing buttons convert best.') !!}
                </h2>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light small">
                        <tr><th>Button Location</th><th class="text-end">Sessions</th><th class="text-end">Total Clicks</th><th class="text-end">Signups</th><th class="text-end">Conv %</th></tr>
                    </thead>
                    <tbody>
                        @forelse($ctaBreakdown as $cta)
                            <tr>
                                <td class="small fw-medium text-dark">{{ $cta['label'] }}</td>
                                <td class="small text-end fw-semibold">{{ number_format($cta['sessions']) }}</td>
                                <td class="small text-end text-muted">{{ number_format($cta['clicks']) }}</td>
                                <td class="small text-end text-success fw-semibold">{{ number_format($cta['converted']) }}</td>
                                <td class="small text-end">{{ $cta['conversion_rate'] }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4 small">No Get Started clicks recorded in this period yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Which Fields Were Clicked or Filled -->
<div class="card mb-4">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h6 fw-bold text-dark mb-0">Registration Form Fields: Clicked vs Filled vs Dropped</h2>
            <p class="small text-muted mb-0">Tracks which wizard fields visitors clicked into and completed without storing any user-entered text or passwords.</p>
        </div>
        <span class="badge text-bg-light border">{{ number_format($summary['focused_any_field_sessions']) }} sessions touched ≥ 1 field</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>Step</th>
                    <th>Form Field</th>
                    <th class="text-end">Clicked / Focused {!! $tip('Number of unique sessions where the visitor clicked or tabbed into this field.') !!}</th>
                    <th class="text-end">Filled {!! $tip('Number of unique sessions where the visitor entered a non-empty value into this field (value itself is never saved).') !!}</th>
                    <th class="text-end">Fill Rate {!! $tip('Percentage of visitors who clicked this field and went on to fill it (Filled / Clicked).') !!}</th>
                    <th class="text-end">Left Empty (Skipped) {!! $tip('Visitor clicked into this field and moved away while leaving it blank.') !!}</th>
                    <th class="text-end">Validation Errors {!! $tip('Visitor triggered a validation error on this field (such as invalid email, short password, or already-registered email).') !!}</th>
                    <th class="text-end">Avg Time {!! $tip('Average seconds spent inside this field between clicking it and finishing.') !!}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($fieldFunnel as $field)
                    <tr>
                        <td><span class="badge text-bg-light border small">{{ $field['step'] }}</span></td>
                        <td>
                            <span class="fw-semibold text-dark small">{{ $field['label'] }}</span>
                            <code class="small text-muted ms-1">{{ $field['field_name'] }}</code>
                        </td>
                        <td class="text-end fw-semibold small">{{ number_format($field['focused_sessions']) }}</td>
                        <td class="text-end fw-semibold text-success small">{{ number_format($field['filled_sessions']) }}</td>
                        <td class="text-end small" style="min-width: 110px;">
                            <div class="d-flex align-items-center justify-content-end gap-2">
                                <span>{{ $field['fill_rate'] }}%</span>
                                <div class="progress flex-shrink-0" style="width: 48px; height: 6px;">
                                    <div class="progress-bar bg-success" style="width: {{ min(100, $field['fill_rate']) }}%"></div>
                                </div>
                            </div>
                        </td>
                        <td class="text-end small text-muted">{{ number_format($field['skipped_sessions']) }}</td>
                        <td class="text-end small {{ $field['error_sessions'] > 0 ? 'text-danger fw-semibold' : 'text-muted' }}">{{ number_format($field['error_sessions']) }}</td>
                        <td class="text-end small text-muted">{{ $field['avg_seconds'] }}s</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<!-- Source, Campaigns & Devices -->
<div class="row g-4 mb-4">
    <div class="col-12 col-lg-5">
        <div class="card h-100">
            <div class="card-header bg-white py-3"><h2 class="h6 fw-bold text-dark mb-0">Traffic Sources</h2></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light small">
                        <tr><th>Source</th><th class="text-end">Visits</th><th class="text-end">Get Started</th><th class="text-end">Signups</th><th class="text-end">Conv %</th></tr>
                    </thead>
                    <tbody>
                        @forelse($sources as $src)
                            <tr>
                                <td class="small fw-medium text-dark">{{ $src['source'] }}</td>
                                <td class="small text-end">{{ number_format($src['sessions']) }}</td>
                                <td class="small text-end">{{ number_format($src['get_started']) }} <span class="text-muted">({{ $src['cta_rate'] }}%)</span></td>
                                <td class="small text-end fw-semibold text-success">{{ number_format($src['converted']) }}</td>
                                <td class="small text-end">{{ $src['conversion_rate'] }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4 small">No sessions recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-white py-3"><h2 class="h6 fw-bold text-dark mb-0">Meta / UTM Campaigns</h2></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light small">
                        <tr><th>Campaign / Ad</th><th class="text-end">Visits</th><th class="text-end">CTA</th><th class="text-end">Signups</th></tr>
                    </thead>
                    <tbody>
                        @forelse($campaigns as $camp)
                            <tr>
                                <td class="small">
                                    <div class="fw-medium text-dark">{{ $camp['campaign'] }}</div>
                                    <div class="text-muted" style="font-size:11px">{{ $camp['source'] }} · Ad: {{ $camp['content'] }}</div>
                                </td>
                                <td class="small text-end">{{ number_format($camp['sessions']) }}</td>
                                <td class="small text-end">{{ number_format($camp['get_started']) }}</td>
                                <td class="small text-end fw-semibold text-success">{{ number_format($camp['converted']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-4 small">No UTM campaign tags recorded yet. Add <code>?utm_source=instagram&amp;utm_medium=paid_social&amp;utm_campaign=...</code> to your Meta Ad URLs.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-3">
        <div class="card h-100">
            <div class="card-header bg-white py-3">
                <h2 class="h6 fw-bold text-dark mb-0">
                    Device &amp; Browser {!! $tip('Instagram & Facebook In-App Browsers indicate traffic opening directly inside the IG/FB app from your ad.') !!}
                </h2>
            </div>
            <div class="card-body small">
                <div class="fw-semibold text-muted text-uppercase mb-2" style="font-size:11px">Devices</div>
                @forelse($devices as $dev => $cnt)
                    <div class="d-flex justify-content-between mb-1"><span>{{ $dev }}</span><span class="fw-semibold">{{ number_format($cnt) }}</span></div>
                @empty
                    <p class="text-muted mb-2">None yet</p>
                @endforelse
                <hr>
                <div class="fw-semibold text-muted text-uppercase mb-2" style="font-size:11px">Browsers</div>
                @forelse($browsers as $br => $cnt)
                    <div class="d-flex justify-content-between mb-1"><span>{{ $br }}</span><span class="fw-semibold">{{ number_format($cnt) }}</span></div>
                @empty
                    <p class="text-muted mb-0">None yet</p>
                @endforelse
            </div>
        </div>
    </div>
</div>

<!-- Individual Visitor Journeys -->
<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold text-dark mb-0">
            Recent Visitor Sessions &amp; Field Activity {!! $tip('Each row is an anonymous 30-minute session (VST-#). Click Timeline to view every step, scroll %, and field timing in order.') !!}
        </h2>
        <span class="small text-muted">{{ number_format($sessions->total()) }} session(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>Visitor</th>
                    <th>Source &amp; Campaign</th>
                    <th>Device / Browser</th>
                    <th>CTA Clicked</th>
                    <th>Fields Clicked</th>
                    <th>Fields Filled</th>
                    <th>Outcome {!! $tip('Shows how far they reached, active engagement time, and max scroll depth % reached on the homepage.') !!}</th>
                    <th class="text-end">Journey</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sessions as $sess)
                    @php
                        $focusedList = $sessionFieldMap[$sess->id]['field_focused'] ?? [];
                        $filledList = $sessionFieldMap[$sess->id]['field_filled'] ?? [];
                    @endphp
                    <tr>
                        <td class="small">
                            <div class="fw-bold text-dark">VST-{{ $sess->visitor_id }}</div>
                            <div class="text-muted" style="font-size:11px">{{ $sess->started_at?->format('d M, H:i') }}</div>
                            <span class="badge {{ $sess->classification === 'likely_human' ? 'text-bg-success' : ($sess->classification === 'unclassified' ? 'text-bg-light border' : 'text-bg-secondary') }}" style="font-size:10px">{{ str_replace('_', ' ', $sess->classification) }}</span>
                            @if(isset($classificationTips[$sess->classification]))
                                {!! $tip($classificationTips[$sess->classification]) !!}
                            @endif
                        </td>
                        <td class="small">
                            <div class="fw-medium text-dark">{{ $sess->source_category }}</div>
                            @if($sess->utm_campaign)
                                <div class="text-muted" style="font-size:11px">{{ $sess->utm_campaign }}@if($sess->utm_content) · {{ $sess->utm_content }}@endif</div>
                            @elseif($sess->has_fbclid)
                                <div class="text-muted" style="font-size:11px">Meta Click ID (fbclid) {!! $tip('Auto-added by Meta Ads URLs so ad clicks can be attributed even without UTM tags.') !!}</div>
                            @endif
                        </td>
                        <td class="small">
                            <div>{{ $sess->device }}</div>
                            <div class="text-muted" style="font-size:11px">{{ $sess->browser }}</div>
                        </td>
                        <td class="small">
                            @if($sess->get_started_clicked)
                                <span class="badge text-bg-primary bg-opacity-75">{{ \App\Services\LandingAnalytics::CTA_LABELS[$sess->first_cta_source] ?? ($sess->first_cta_source ?: 'Clicked') }}</span>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="small">
                            @if(!empty($focusedList))
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach($focusedList as $fn)
                                        <span class="badge text-bg-light border">{{ $fieldLabels[$fn]['label'] ?? $fn }}</span>
                                    @endforeach
                                </div>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="small">
                            @if(!empty($filledList))
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach($filledList as $fn)
                                        <span class="badge text-bg-success">{{ $fieldLabels[$fn]['label'] ?? $fn }}</span>
                                    @endforeach
                                </div>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="small">
                            @if($sess->converted)
                                <span class="badge text-bg-success">Store Created</span>
                                @if($sess->convertedTenant)
                                    <a href="{{ route('super_admin.tenants.show', $sess->convertedTenant->id) }}" class="d-block small text-decoration-none mt-1">{{ $sess->convertedTenant->name }} (#{{ $sess->convertedTenant->id }})</a>
                                @endif
                            @elseif($sess->submission_attempted)
                                <span class="badge text-bg-warning">Submit Attempted</span>
                            @elseif($sess->wizard_opened)
                                <span class="badge text-bg-info text-dark">Wizard Step {{ $sess->wizard_step_reached }}</span>
                            @elseif($sess->get_started_clicked)
                                <span class="badge text-bg-light border">Clicked CTA</span>
                            @else
                                <span class="text-muted">Browsed ({{ round($sess->active_ms / 1000) }}s · {{ $sess->max_scroll_depth }}%)</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <a href="{{ route('super_admin.landing_analytics.session', $sess->id) }}" class="btn btn-sm btn-outline-dark">Timeline</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-5 small">No visitor sessions match your filters yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($sessions->hasPages())
        <div class="p-3 border-top">{{ $sessions->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
        new bootstrap.Tooltip(el, { trigger: 'hover focus' });
    });
});
</script>
@endpush
