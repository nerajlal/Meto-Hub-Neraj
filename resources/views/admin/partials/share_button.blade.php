@php
    $btnClass = $btnClass ?? 'btn btn-sm btn-link text-secondary p-0';
@endphp

@if($active && $url !== '')
    <button type="button"
        class="{{ $btnClass }} admin-share-btn"
        data-share-url="{{ $url }}"
        data-share-title="{{ $title }}"
        data-share-type="{{ $type }}"
        title="Share {{ strtolower($type) }} link"
        aria-label="Share {{ $title }}">
        <i class="fas fa-share-alt" aria-hidden="true"></i>
    </button>
@else
    <button type="button"
        class="{{ $btnClass }}"
        disabled
        style="opacity: 0.35; cursor: not-allowed;"
        title="Activate to share"
        aria-label="Activate to share {{ $title }}">
        <i class="fas fa-share-alt" aria-hidden="true"></i>
    </button>
@endif
