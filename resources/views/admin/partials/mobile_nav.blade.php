@php
    $isDeliveryBoy = auth()->check() && auth()->user()->type === 'delivery_boy';
    $pendingCount = (int) ($pendingOrdersCount ?? 0);
@endphp

<nav id="adminMobileNav" class="admin-mobile-nav d-md-none" aria-label="Mobile navigation">
    @if($isDeliveryBoy)
        <a href="{{ route('delivery.dashboard', request()->route('tenant') ?? session('active_tenant_id') ?? 1) }}"
           class="mobile-nav-item {{ request()->routeIs('delivery.dashboard', 'delivery.orders.*') ? 'active' : '' }}"
           @if(request()->routeIs('delivery.dashboard', 'delivery.orders.*')) aria-current="page" @endif>
            <i class="fa-solid fa-list-check" aria-hidden="true"></i>
            <span>My Deliveries</span>
        </a>
        <button type="button" class="mobile-nav-item" onclick="toggleSidebar()" aria-controls="adminSidebar" aria-label="Open menu">
            <i class="fa-solid fa-bars" aria-hidden="true"></i>
            <span>Menu</span>
        </button>
    @elseif($billingOnly ?? false)
        <a href="{{ route('admin.billing', ['tenant' => $currentTenant->id]) }}"
           class="mobile-nav-item active"
           aria-current="page">
            <i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i>
            <span>Subscription</span>
        </a>
    @else
        @php
            $homeActive = request()->routeIs('admin.dashboard');
            $ordersActive = request()->routeIs('admin.orders', 'admin.orders.*');
            $productsActive = request()->routeIs('admin.products*', 'admin.collections*', 'admin.bundles*');
            $analyticsActive = request()->routeIs('admin.analytics*');
        @endphp
        <a href="{{ route('admin.dashboard') }}"
           class="mobile-nav-item {{ $homeActive ? 'active' : '' }}"
           @if($homeActive) aria-current="page" @endif>
            <i class="fa-solid fa-house" aria-hidden="true"></i>
            <span>Home</span>
        </a>
        <a href="{{ route('admin.orders') }}"
           class="mobile-nav-item {{ $ordersActive ? 'active' : '' }}"
           @if($ordersActive) aria-current="page" @endif>
            <span class="mobile-nav-icon-wrap">
                <i class="fa-solid fa-inbox" aria-hidden="true"></i>
                @if($pendingCount > 0)
                    <span class="mobile-nav-badge" aria-label="{{ $pendingCount }} pending orders">{{ $pendingCount > 99 ? '99+' : $pendingCount }}</span>
                @endif
            </span>
            <span>Orders</span>
        </a>
        <a href="{{ route('admin.products') }}"
           class="mobile-nav-item {{ $productsActive ? 'active' : '' }}"
           @if($productsActive) aria-current="page" @endif>
            <i class="fa-solid fa-tags" aria-hidden="true"></i>
            <span>Products</span>
        </a>
        <a href="{{ route('admin.analytics') }}"
           class="mobile-nav-item {{ $analyticsActive ? 'active' : '' }}"
           @if($analyticsActive) aria-current="page" @endif>
            <i class="fa-solid fa-chart-simple" aria-hidden="true"></i>
            <span>Analytics</span>
        </a>
        <button type="button" class="mobile-nav-item" data-mobile-menu-toggle onclick="toggleSidebar()" aria-controls="adminSidebar" aria-expanded="false">
            <i class="fa-solid fa-bars" aria-hidden="true"></i>
            <span>Menu</span>
        </button>
    @endif
</nav>

<style>
.admin-mobile-nav {
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 1030;
    display: flex;
    align-items: stretch;
    justify-content: space-around;
    background: #ffffff;
    border-top: 1px solid var(--sf-border, #e1e3e5);
    box-shadow: 0 -4px 16px rgba(15, 23, 42, 0.06);
    padding: 4px 6px calc(4px + env(safe-area-inset-bottom, 0px));
}
.admin-mobile-nav .mobile-nav-item {
    position: relative;
    flex: 1 1 0;
    min-width: 0;
    min-height: 50px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 3px;
    padding: 4px 2px;
    border: 0;
    background: transparent;
    color: var(--sf-text-secondary, #6d7175);
    text-decoration: none;
    font-size: 11px;
    font-weight: 500;
    line-height: 1.1;
    border-radius: 10px;
    transition: color 0.15s ease, background-color 0.15s ease;
    -webkit-tap-highlight-color: transparent;
}
.admin-mobile-nav .mobile-nav-item i {
    font-size: 17px;
    line-height: 1;
}
.admin-mobile-nav .mobile-nav-item span:not(.mobile-nav-icon-wrap):not(.mobile-nav-badge) {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.admin-mobile-nav .mobile-nav-item.active {
    color: var(--sf-accent-hover, #7c3aed);
    font-weight: 600;
}
.admin-mobile-nav .mobile-nav-item.active::before {
    content: "";
    position: absolute;
    top: -4px;
    width: 28px;
    height: 3px;
    border-radius: 0 0 4px 4px;
    background: var(--bs-primary, #8b5cf6);
}
.admin-mobile-nav .mobile-nav-item:active {
    background: rgba(139, 92, 246, 0.08);
}
.admin-mobile-nav .mobile-nav-item:focus-visible {
    outline: 2px solid var(--bs-primary, #8b5cf6);
    outline-offset: -2px;
}
.admin-mobile-nav .mobile-nav-icon-wrap {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.admin-mobile-nav .mobile-nav-badge {
    position: absolute;
    top: -6px;
    right: -12px;
    min-width: 17px;
    height: 17px;
    padding: 0 4px;
    border-radius: 999px;
    background: var(--bs-primary, #8b5cf6);
    color: #ffffff;
    font-size: 10px;
    font-weight: 700;
    line-height: 17px;
    text-align: center;
    border: 1.5px solid #ffffff;
}
</style>
