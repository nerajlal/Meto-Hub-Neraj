@extends('layouts.admin')
@section('title', $title)
@section('content')
@php
    $currency = $currentTenant->currency ?? '₹';
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
        <a href="{{ route('admin.analytics', ['channel' => $channel]) }}" class="text-secondary text-decoration-none">Back to Analytics</a>
        <h1 class="h3 mt-3 mb-1">{{ $title }} Report</h1>
        <p class="text-muted mb-0">Last 30 days · {{ $channelLabel }}</p>
    </div>
    @if($metric !== null)
    <div class="btn-group btn-group-sm shadow-sm" role="group" aria-label="Channel filter">
        <a href="{{ route('admin.analytics.show', ['type' => $type, 'channel' => 'all']) }}" class="btn {{ $channel === 'all' ? 'btn-dark' : 'btn-white border text-secondary' }}">All</a>
        <a href="{{ route('admin.analytics.show', ['type' => $type, 'channel' => 'online']) }}" class="btn {{ $channel === 'online' ? 'btn-dark' : 'btn-white border text-secondary' }}">Online</a>
        <a href="{{ route('admin.analytics.show', ['type' => $type, 'channel' => 'offline']) }}" class="btn {{ $channel === 'offline' ? 'btn-dark' : 'btn-white border text-secondary' }}">Offline (POS)</a>
    </div>
    @endif
</div>
<div class="card border shadow-sm p-4 mb-4">
    @if($metric === null)
        <p class="mb-0 text-muted">Session tracking is not configured for this store.</p>
    @else
        <div class="h2 mb-0">{{ $money ? $currency : '' }}{{ number_format($metric, $money ? 2 : 0) }}</div>
    @endif
</div>
@if($metric !== null)
<div class="card border shadow-sm">
    <div class="card-header">Daily Breakdown</div>
    <table class="table mb-0">
        <thead>
            <tr>
                <th>Date</th>
                @if($channel === 'all')
                    <th class="text-end">Online</th>
                    <th class="text-end">Offline (POS)</th>
                @endif
                <th class="text-end">{{ $title }}</th>
            </tr>
        </thead>
        <tbody>
        @forelse($daily as $row)
            <tr>
                <td>{{ $row['date'] }}</td>
                @if($channel === 'all')
                    <td class="text-end text-muted">{{ $money ? $currency : '' }}{{ number_format($row['online_value'], $money ? 2 : 0) }}</td>
                    <td class="text-end text-muted">{{ $money ? $currency : '' }}{{ number_format($row['offline_value'], $money ? 2 : 0) }}</td>
                @endif
                <td class="text-end fw-medium">{{ $money ? $currency : '' }}{{ number_format($row['value'], $money ? 2 : 0) }}</td>
            </tr>
        @empty
            <tr><td colspan="{{ $channel === 'all' ? 4 : 2 }}" class="text-muted">No orders in this period.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endif
@endsection
