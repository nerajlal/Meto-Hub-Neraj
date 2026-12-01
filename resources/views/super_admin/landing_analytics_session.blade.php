@extends('super_admin.layouts.app')
@section('title', 'Visitor Journey VST-'.$session->visitor_id)
@section('content')
@php
    $fieldLabels = \App\Services\LandingAnalytics::TRACKABLE_FIELDS;
@endphp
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
        <div><strong>Meta fbclid present:</strong> {{ $session->has_fbclid ? 'Yes' : 'No' }}</div>
    </div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body small">
        <div class="text-uppercase fw-bold text-muted mb-2" style="font-size:11px">Device &amp; Engagement</div>
        <div><strong>Device:</strong> {{ $session->device }}</div>
        <div><strong>Browser:</strong> {{ $session->browser }}</div>
        <div><strong>Classification:</strong> {{ str_replace('_', ' ', $session->classification) }}</div>
        <div><strong>Active Time:</strong> {{ round($session->active_ms / 1000, 1) }}s</div>
        <div><strong>Max Scroll Depth:</strong> {{ $session->max_scroll_depth }}%</div>
    </div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body small">
        <div class="text-uppercase fw-bold text-muted mb-2" style="font-size:11px">Signup Funnel Progress</div>
        <div><strong>Clicked Get Started:</strong> {{ $session->get_started_clicked ? ($session->first_cta_source ?: 'Yes') : 'No' }}</div>
        <div><strong>Wizard Opened:</strong> {{ $session->wizard_opened ? 'Yes' : 'No' }} (Reached Step {{ $session->wizard_step_reached }})</div>
        <div><strong>Distinct Fields Clicked:</strong> {{ $session->fields_focused_count }}</div>
        <div><strong>Distinct Fields Filled:</strong> {{ $session->fields_filled_count }}</div>
        <div><strong>Confirmed Signup:</strong> {{ $session->converted ? 'Yes' : 'No' }}</div>
    </div></div></div>
</div>

<div class="card">
    <div class="card-header bg-white py-3"><h2 class="h6 fw-bold text-dark mb-0">Chronological Action Timeline ({{ $session->events->count() }} events)</h2></div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light small">
                <tr><th>Time</th><th>Action / Event</th><th>Target / Button</th><th>Form Field</th><th>Step</th><th>Details</th></tr>
            </thead>
            <tbody>
                @forelse($session->events as $event)
                    <tr>
                        <td class="small text-muted">{{ $event->occurred_at?->format('H:i:s') }}</td>
                        <td class="small fw-semibold text-dark"><code>{{ $event->kind }}</code></td>
                        <td class="small">{{ $event->target ?: '—' }}</td>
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
