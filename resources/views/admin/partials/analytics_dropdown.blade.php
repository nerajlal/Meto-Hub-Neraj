@php
    $analyticsCurrency = $currentTenant->currency ?? '₹';
@endphp

<div id="adminAnalyticsDropdown"
     class="card border shadow-lg d-none"
     role="dialog"
     aria-label="Item Analytics"
     style="position: fixed; z-index: 1065; width: 315px; max-width: calc(100vw - 24px); border-radius: 10px;">
    <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-start gap-2">
        <div class="min-w-0">
            <div class="d-flex align-items-center gap-1 mb-1">
                <span id="aadTypeBadge" class="badge bg-primary bg-opacity-10 text-primary" style="font-size: 10px;"></span>
                <span id="aadStatusBadge" class="badge" style="font-size: 10px;"></span>
            </div>
            <div id="aadTitle" class="fw-semibold text-dark small text-truncate"></div>
        </div>
        <button type="button" id="aadCloseBtn" class="btn-close mt-1" style="font-size: 10px;" aria-label="Close"></button>
    </div>

    <div class="card-body p-3">
        <div class="row g-2 mb-2">
            <div class="col-6">
                <div class="bg-light rounded p-2 h-100">
                    <div class="text-muted" style="font-size: 11px;">Orders Done</div>
                    <div id="aadOrders" class="fw-bold text-dark fs-6 lh-sm mt-1">0</div>
                    <div id="aadOrdersSplit" class="text-muted mt-1" style="font-size: 10px;"></div>
                </div>
            </div>
            <div class="col-6">
                <div class="bg-light rounded p-2 h-100">
                    <div class="text-muted" style="font-size: 11px;">Currently Carted</div>
                    <div id="aadCarts" class="fw-bold text-dark fs-6 lh-sm mt-1">0</div>
                    <div id="aadCartQty" class="text-muted mt-1" style="font-size: 10px;"></div>
                </div>
            </div>
            <div class="col-6">
                <div class="bg-light rounded p-2 h-100">
                    <div class="text-muted" style="font-size: 11px;">Units Sold</div>
                    <div id="aadUnitsSold" class="fw-bold text-dark fs-6 lh-sm mt-1">0</div>
                </div>
            </div>
            <div class="col-6">
                <div class="bg-light rounded p-2 h-100">
                    <div class="text-muted" style="font-size: 11px;">Revenue</div>
                    <div id="aadRevenue" class="fw-bold text-primary fs-6 lh-sm mt-1">{{ $analyticsCurrency }}0.00</div>
                </div>
            </div>
        </div>

        <div id="aadExtraRow" class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top small text-muted"></div>
    </div>

    <div class="card-footer bg-light border-top py-2 px-3 d-flex justify-content-between align-items-center">
        <a href="{{ route('admin.analytics') }}" class="small fw-medium text-decoration-none">Full Analytics</a>
        <a href="{{ route('admin.orders') }}" class="small fw-medium text-decoration-none text-secondary">View Orders</a>
    </div>
</div>

@push('scripts')
<script>
    (function () {
        const panel = document.getElementById('adminAnalyticsDropdown');
        if (!panel) return;

        const currency = @json($analyticsCurrency);
        const closeBtn = document.getElementById('aadCloseBtn');
        let activeTrigger = null;

        function escapeText(value) {
            return String(value ?? '');
        }

        function escapeHtml(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function closeDropdown() {
            panel.classList.add('d-none');
            if (activeTrigger) {
                activeTrigger.setAttribute('aria-expanded', 'false');
                activeTrigger = null;
            }
        }

        function positionPanel(trigger) {
            const rect = trigger.getBoundingClientRect();
            const panelWidth = panel.offsetWidth || 315;
            const panelHeight = panel.offsetHeight || 260;

            let left = rect.right - panelWidth;
            if (left < 12) {
                left = Math.min(rect.left, window.innerWidth - panelWidth - 12);
            }
            left = Math.max(12, Math.min(left, window.innerWidth - panelWidth - 12));

            let top = rect.bottom + 6;
            if (top + panelHeight > window.innerHeight - 12 && rect.top - panelHeight - 6 > 12) {
                top = rect.top - panelHeight - 6;
            }

            panel.style.left = `${left}px`;
            panel.style.top = `${top}px`;
        }

        function populatePanel(data) {
            document.getElementById('aadTypeBadge').textContent = escapeText(data.type || 'Item');

            const statusBadge = document.getElementById('aadStatusBadge');
            const isActive = String(data.status || '').toLowerCase() === 'active';
            statusBadge.className = `badge ${isActive ? 'bg-success bg-opacity-10 text-success' : 'bg-secondary bg-opacity-10 text-secondary'}`;
            statusBadge.textContent = escapeText(data.status || '');

            document.getElementById('aadTitle').textContent = escapeText(data.title || '');
            document.getElementById('aadOrders').textContent = Number(data.orders || 0).toLocaleString();
            document.getElementById('aadOrdersSplit').textContent = `Online: ${Number(data.online_orders || 0)} · POS: ${Number(data.pos_orders || 0)}`;
            document.getElementById('aadCarts').textContent = Number(data.carts || 0).toLocaleString();
            document.getElementById('aadCartQty').textContent = `${Number(data.cart_qty || 0)} unit(s) in carts`;
            document.getElementById('aadUnitsSold').textContent = Number(data.units_sold || 0).toLocaleString();
            document.getElementById('aadRevenue').textContent = `${currency}${Number(data.revenue || 0).toFixed(2)}`;

            const extraRow = document.getElementById('aadExtraRow');
            const parts = [];
            if (typeof data.wishlists !== 'undefined') {
                parts.push(`<span><i class="far fa-heart me-1 text-danger"></i>Wishlisted: <strong>${Number(data.wishlists)}</strong></span>`);
            }
            if (typeof data.stock !== 'undefined') {
                parts.push(`<span><i class="fas fa-boxes me-1 text-secondary"></i>Stock: <strong>${Number(data.stock)}</strong></span>`);
            }
            if (typeof data.catalog_count !== 'undefined') {
                parts.push(`<span><i class="fas fa-layer-group me-1 text-secondary"></i>${escapeHtml(data.catalog_label || 'Items')}: <strong>${Number(data.catalog_count)}</strong></span>`);
            }
            if (typeof data.products_count !== 'undefined') {
                parts.push(`<span><i class="fas fa-cubes me-1 text-secondary"></i>Items: <strong>${Number(data.products_count)}</strong></span>`);
            }
            if (data.reviews_count > 0 && data.avg_rating !== null) {
                parts.push(`<span><i class="fas fa-star me-1 text-warning"></i>${Number(data.avg_rating).toFixed(1)} (${Number(data.reviews_count)})</span>`);
            }
            extraRow.innerHTML = parts.join('');
            extraRow.classList.toggle('d-none', parts.length === 0);
        }

        document.addEventListener('click', (e) => {
            const trigger = e.target.closest('.admin-analytics-btn');
            if (trigger) {
                e.preventDefault();
                e.stopPropagation();

                if (activeTrigger === trigger && !panel.classList.contains('d-none')) {
                    closeDropdown();
                    return;
                }

                let data = {};
                try {
                    data = JSON.parse(trigger.dataset.analytics || '{}');
                } catch (err) {
                    data = {};
                }

                if (activeTrigger) {
                    activeTrigger.setAttribute('aria-expanded', 'false');
                }
                activeTrigger = trigger;
                activeTrigger.setAttribute('aria-expanded', 'true');

                populatePanel(data);
                panel.classList.remove('d-none');
                positionPanel(trigger);
                return;
            }

            if (!panel.contains(e.target)) {
                closeDropdown();
            }
        }, true);

        closeBtn.addEventListener('click', closeDropdown);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeDropdown();
            }
        });
        window.addEventListener('resize', () => {
            if (activeTrigger && !panel.classList.contains('d-none')) {
                positionPanel(activeTrigger);
            }
        });
    })();
</script>
@endpush
