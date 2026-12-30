@php
    $btnClass = $btnClass ?? 'btn btn-sm btn-link text-secondary p-0';
    $payload = $analytics ?? [];
@endphp

<button type="button"
    class="{{ $btnClass }} admin-analytics-btn"
    data-analytics="{{ json_encode($payload, JSON_UNESCAPED_UNICODE) }}"
    title="View quick analytics"
    aria-label="Analytics for {{ $payload['title'] ?? 'item' }}"
    aria-expanded="false">
    <i class="fas fa-chart-simple" aria-hidden="true"></i><i class="fas fa-caret-down ms-1" style="font-size: 10px;" aria-hidden="true"></i>
</button>
