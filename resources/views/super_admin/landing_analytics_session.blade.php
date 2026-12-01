@extends('super_admin.layouts.app')
@section('title', 'Visitor Journey VST-'.$session->visitor_id)
@section('content')
@php
    $fieldLabels = \App\Services\LandingAnalytics::TRACKABLE_FIELDS;
    $tip = fn (string $text) => '<span class="sa-info-tip ms-1" tabindex="0" role="button" data-bs-toggle="tooltip" data-bs-placement="top" title="'.e($text).'" aria-label="'.e($text).'"><i class="fas fa-info-circle"></i></span>';

    $eventGlossary = [
        'page_loaded' => ['Page Loaded', 'The homepage HTML & scripts finished loading in the visitor’s browser.'],
        'page_visible' => ['Tab Visible', 'The browser tab is actively visible on screen (not opened in a background tab).'],
        'page_hidden' => ['Tab Hidden', 'Visitor switched tabs, minimized the browser, or locked their phone.'],
        'page_exit' => ['Left Page', 'Visitor closed or navigated away from the homepage (sent via sendBeacon).'],
        'first_interaction' => ['First Interaction', 'Visitor’s very first real touch, click, scroll, or keypress on the page.'],
        'heartbeat' => ['Active Ping (Heartbeat)', 'Automatic 10-second check-in sent only while the tab is visible and the user was recently active — used to measure real reading/active time.'],
        'scroll' => ['Scrolled Page', 'Visitor scrolled past a page depth milestone (25%, 50%, 75%, or 100%).'],
        'get_started_clicked' => ['Clicked Get Started CTA', 'Visitor clicked a Get Started, Start Free Trial, or Create Store button.'],
        'wizard_opened' => ['Signup Wizard Opened', 'The 3-step Create Your Store registration modal opened on screen.'],
        'wizard_closed' => ['Wizard Closed', 'Visitor closed the signup modal before finishing registration.'],
        'wizard_step_viewed' => ['Viewed Wizard Step', 'Visitor reached Step 1 (About you), Step 2 (Business), or Step 3 (Password).'],
        'wizard_step_completed' => ['Completed Wizard Step', 'Visitor passed validation and moved forward to the next step.'],
        'field_focused' => ['Clicked Into Field', 'Visitor tapped or clicked into this form field to start typing.'],
        'field_filled' => ['Filled Field', 'Visitor entered a value into this field (the actual text/password is never saved). Duration shows time spent in the field.'],
        'field_skipped' => ['Left Field Empty', 'Visitor clicked into this field and left it blank when moving away.'],
        'validation_error' => ['Validation Error', 'A field error was shown (e.g. invalid email, bad phone number, or mismatched passwords).'],
        'submit_clicked' => ['Clicked Create Store', 'Visitor clicked the final Create my store submit button on Step 3.'],
        'submission_success' => ['Store Created (Confirmed)', 'Server confirmed the new store account and database record were created.'],
        'submission_failed' => ['Signup Rejected by Server', 'Server validation failed (for example, email address already registered).'],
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

<div class="mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="d-flex align-items-center gap-3 mb-1">
            <a href="{{ route('super_admin.landing_analytics') }}" class="text-secondary text-decoration-none"><i class="fas fa-arrow-left"></i></a>
            <h1 class="h3 fw-bold text-dark mb-0">Visitor VST-{{ $session->visitor_id }} Journey</h1>
        </div>
        <p class="text-muted small mb-0">Session #{{ $session->id }} · Started {{ $session->started_at?->format('d M Y, H:i:s') }} · Last seen {{ $session->last_seen_at?->format('H:i:s') }}</p>
    </div>
    @if($session->convertedTenant)
        <a href="{{ route('super_admin.tenants.show', $session->convertedTenant->id) }}" class="btn btn-sm btn-success">View Created Store: {{ $session->convertedTenant->name }}</a>
    @endif
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="card h-100"><div class="card-body small">
        <div class="text-uppercase fw-bold text-muted mb-2" style="font-size:11px">Meta Ads / Attribution</div>
        <div><strong>Source:</strong> {{ $session->source_category }}</div>
        <div><strong>UTM Source / Medium:</strong> {{ $session->utm_source ?: '—' }} / {{ $session->utm_medium ?: '—' }}</div>
        <div><strong>Campaign:</strong> {{ $session->utm_campaign ?: '—' }}</div>
        <div><strong>Ad Content / Term:</strong> {{ $session->utm_content ?: '—' }} / {{ $session->utm_term ?: '—' }}</div>
        <div><strong>Referrer:</strong> {{ $session->referrer_host ?: 'Direct' }}</div>
        <div><strong>Meta fbclid present:</strong> {{ $session->has_fbclid ? 'Yes' : 'No' }} {!! $tip('Facebook Click ID (fbclid) automatically appended by Meta ads when users tap your ad.') !!}</div>
    </div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body small">
        <div class="text-uppercase fw-bold text-muted mb-2" style="font-size:11px">Device &amp; Engagement</div>
        <div><strong>Device:</strong> {{ $session->device }}</div>
        <div><strong>Browser:</strong> {{ $session->browser }}</div>
        <div><strong>Classification:</strong> {{ str_replace('_', ' ', $session->classification) }} {!! $tip('Likely human = loaded, visible, interacted, and stayed active >= 5s or clicked Get Started. Bots and internal visits are flagged separately.') !!}</div>
        <div><strong>Active Time:</strong> {{ round($session->active_ms / 1000, 1) }}s {!! $tip('Sum of 10-second heartbeat pings while the page tab was visible and the user was interacting (idle time >30s is excluded).') !!}</div>
        <div><strong>Max Scroll Depth:</strong> {{ $session->max_scroll_depth }}% {!! $tip('Deepest percentage milestone reached while scrolling the homepage (25%, 50%, 75%, or 100%).') !!}</div>
    </div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body small">
        <div class="text-uppercase fw-bold text-muted mb-2" style="font-size:11px">Signup Funnel Progress</div>
        <div><strong>Clicked Get Started:</strong> {{ $session->get_started_clicked ? (\App\Services\LandingAnalytics::CTA_LABELS[$session->first_cta_source] ?? $session->first_cta_source ?: 'Yes') : 'No' }}</div>
        <div><strong>Wizard Opened:</strong> {{ $session->wizard_opened ? 'Yes' : 'No' }} (Reached Step {{ $session->wizard_step_reached }})</div>
        <div><strong>Distinct Fields Clicked:</strong> {{ $session->fields_focused_count }} {!! $tip('How many different fields inside the signup wizard this visitor clicked into.') !!}</div>
        <div><strong>Distinct Fields Filled:</strong> {{ $session->fields_filled_count }} {!! $tip('How many different fields had a value entered (text values themselves are never recorded).') !!}</div>
        <div><strong>Confirmed Signup:</strong> {{ $session->converted ? 'Yes' : 'No' }}</div>
    </div></div></div>
</div>

<div class="card">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h6 fw-bold text-dark mb-0">Chronological Action Timeline ({{ $session->events->count() }} events)</h2>
        <span class="small text-muted">Hover or tap any <i class="fas fa-info-circle"></i> icon to see what an action means.</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light small">
                <tr><th>Time</th><th>Action / Event</th><th>Target / Button</th><th>Form Field</th><th>Step</th><th>Details</th></tr>
            </thead>
            <tbody>
                @forelse($session->events as $event)
                    @php
                        [$evLabel, $evHelp] = $eventGlossary[$event->kind] ?? [ucwords(str_replace('_', ' ', $event->kind)), 'Tracked visitor action on the landing page.'];
                    @endphp
                    <tr>
                        <td class="small text-muted">{{ $event->occurred_at?->format('H:i:s') }}</td>
                        <td class="small">
                            <span class="fw-semibold text-dark">{{ $evLabel }}</span>
                            {!! $tip($evHelp) !!}
                            <code class="text-muted ms-1" style="font-size:11px">{{ $event->kind }}</code>
                        </td>
                        <td class="small">{{ \App\Services\LandingAnalytics::CTA_LABELS[$event->target] ?? ($event->target ?: '—') }}</td>
                        <td class="small">
                            @if($event->field_name)
                                <span class="badge text-bg-light border">{{ $fieldLabels[$event->field_name]['label'] ?? $event->field_name }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="small">{{ $event->step ? 'Step '.$event->step : '—' }}</td>
                        <td class="small text-muted">
                            @if($event->duration_ms !== null) {{ round($event->duration_ms / 1000, 1) }}s @endif
                            @if($event->depth !== null) {{ $event->depth }}% scrolled @endif
                            @if(!empty($event->meta)) {{ json_encode($event->meta) }} @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4 small">No events logged for this session.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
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
