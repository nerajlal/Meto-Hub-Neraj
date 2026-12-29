@extends('layouts.admin')

@section('title', 'Billing')

@section('content')
@php
    $currency = $currentTenant->currency ?? '₹';
    $initialTaxRate = round((float) (($posTax['gst_rate'] ?? 0) + ($posTax['sgst_rate'] ?? 0)), 2);
    $initialTaxEnabled = (bool) ($posTax['enabled'] ?? false);
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold text-primary mb-1">Offline Store Billing</h1>
        <p class="text-muted small mb-0">Bill walk-in customers and deduct inventory automatically in real time.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" id="posTaxSettingsBtn" class="btn btn-white border shadow-sm fw-medium d-flex align-items-center gap-2" style="font-size: 13px; border-radius: 6px;" data-bs-toggle="modal" data-bs-target="#posTaxModal">
            <i class="fa-solid fa-percent"></i>
            <span>Tax Settings</span>
            <span id="posTaxHeaderBadge" class="badge {{ $initialTaxEnabled && $initialTaxRate > 0 ? 'bg-success bg-opacity-10 text-success' : 'bg-secondary bg-opacity-10 text-secondary' }}">
                {{ $initialTaxEnabled ? ($initialTaxRate > 0 ? 'ON · '.$initialTaxRate.'%' : 'ON · 0%') : 'OFF' }}
            </span>
        </button>
        <a href="{{ route('admin.orders', ['tenant' => request()->route('tenant')]) }}" class="btn btn-white border shadow-sm fw-medium d-flex align-items-center gap-2" style="font-size: 13px; border-radius: 6px;">
            <i class="fa-solid fa-inbox"></i> All Orders
        </a>
    </div>
</div>

@if ($lastBill)
    <div class="alert alert-success border-0 shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <strong>Bill {{ $lastBill->order_number }} saved!</strong>
            <span class="ms-2 small">{{ $lastBill->customer_name }} · {{ $currency }}{{ number_format($lastBill->total_amount, 2) }} ({{ strtoupper($lastBill->payment_method) }})</span>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.orders.print', ['tenant' => request()->route('tenant'), 'id' => $lastBill->id, 'document' => 'invoice']) }}" target="_blank" rel="noopener" class="btn btn-sm btn-success fw-medium">
                <i class="fa-solid fa-print me-1"></i> Print Invoice
            </a>
            <a href="{{ route('admin.orders.show', ['tenant' => request()->route('tenant'), 'id' => $lastBill->id]) }}" class="btn btn-sm btn-outline-success fw-medium">
                View Order
            </a>
        </div>
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger px-3 py-2 text-danger small mb-4 border-0 rounded-2" style="background-color: #fff1f0; border-left: 3px solid #ff4d4f !important;">
        <ul class="mb-0 ps-3">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-4 align-items-start">
    <!-- Left Column: Product Picker -->
    <div class="col-lg-7">
        <div class="card border shadow-sm p-3 p-md-4" style="border-radius: 10px;">
            <div class="row g-2 align-items-center mb-3">
                <div class="col-sm-7">
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0 text-muted"><i class="fa-solid fa-magnifying-glass"></i></span>
                        <input type="text" id="posSearchInput" class="form-control border-start-0" placeholder="Search product, SKU, size..." autocomplete="off">
                    </div>
                </div>
                <div class="col-sm-5">
                    <select id="posCollectionFilter" class="form-select">
                        <option value="">All Collections</option>
                        @foreach ($collections as $collection)
                            <option value="{{ $collection->id }}">{{ $collection->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div style="max-height: 640px; overflow-y: auto; overflow-x: hidden;">
                <div id="posProductGrid" class="row g-3 mx-0"></div>
            </div>
            <div id="posNoProducts" class="text-center py-5 text-muted small d-none">
                No matching active products found.
            </div>
        </div>
    </div>

<style>
    .pos-product-card {
        overflow: hidden;
        min-width: 0;
    }
    .pos-title-wrap {
        display: block;
        max-width: 100%;
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
        line-height: 1.35;
    }
    .pos-title-text {
        display: inline;
        will-change: transform;
    }
    .pos-product-card:hover .pos-title-wrap[data-overflow="true"],
    .pos-product-card:focus-within .pos-title-wrap[data-overflow="true"] {
        text-overflow: clip;
    }
    .pos-product-card:hover .pos-title-wrap[data-overflow="true"] .pos-title-text,
    .pos-product-card:focus-within .pos-title-wrap[data-overflow="true"] .pos-title-text {
        display: inline-block;
        animation: pos-title-marquee var(--pos-scroll-duration, 4s) ease-in-out infinite alternate;
    }
    @keyframes pos-title-marquee {
        0%, 15% { transform: translateX(0); }
        85%, 100% { transform: translateX(calc(-1 * var(--pos-scroll-distance, 0px))); }
    }
</style>

    <!-- Right Column: Current Counter Bill -->
    <div class="col-lg-5">
        <form method="POST" action="{{ route('admin.pos-billing.store', ['tenant' => request()->route('tenant')]) }}" id="posBillForm" class="card border shadow-sm p-3 p-md-4" style="border-radius: 10px;">
            @csrf

            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Current Bill</h2>
                <button type="button" id="clearCartBtn" class="btn btn-sm btn-link text-danger text-decoration-none p-0 d-none">Clear all</button>
            </div>

            <!-- Optional Walk-in Customer -->
            <div class="bg-light rounded p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small fw-semibold text-secondary">Customer <span class="fw-normal text-muted">(Optional)</span></span>
                </div>
                <div class="row g-2">
                    <div class="col-sm-6 position-relative">
                        <input type="text" class="form-control form-control-sm" id="posCustomerPhone" name="customer_phone" value="{{ old('customer_phone') }}" placeholder="Mobile number" autocomplete="off" aria-autocomplete="list" aria-controls="posPhoneSuggestions">
                        <div id="posPhoneSuggestions" class="list-group position-absolute start-0 end-0 shadow-sm mt-1 d-none" style="z-index: 1050; max-height: 200px; overflow-y: auto;"></div>
                    </div>
                    <div class="col-sm-6">
                        <input type="text" class="form-control form-control-sm" id="posCustomerName" name="customer_name" value="{{ old('customer_name') }}" placeholder="Walk-in Customer">
                    </div>
                </div>
            </div>

            <!-- Bill Items -->
            <div id="posCartItems" class="mb-3" style="max-height: 300px; overflow-y: auto;"></div>
            <div id="posEmptyCart" class="text-center py-4 border rounded bg-light bg-opacity-50 text-muted small mb-3">
                Select products on the left to start billing.
            </div>
            <div id="posHiddenInputs"></div>

            <!-- Totals -->
            <div class="border-top pt-3 mb-3">
                <div class="d-flex justify-content-between small text-secondary mb-2">
                    <span>Items (<span id="posItemCount">0</span>)</span>
                    <span id="posSubtotal">{{ $currency }}0.00</span>
                </div>
                <div class="d-flex justify-content-between align-items-center small text-secondary mb-2 gap-3">
                    <label for="posDiscountInput" class="mb-0">Discount ({{ $currency }})</label>
                    <input type="number" class="form-control form-control-sm text-end" id="posDiscountInput" name="discount_amount" value="{{ old('discount_amount', 0) }}" min="0" step="0.01" style="width: 110px;">
                </div>
                <div id="posTaxSummaryRows"></div>
                <div class="d-flex justify-content-between fw-bold fs-5 text-dark mt-2 pt-2 border-top">
                    <span>Total Payable</span>
                    <span id="posGrandTotal">{{ $currency }}0.00</span>
                </div>
            </div>

            <!-- Payment Mode & Status -->
            <div class="mb-3">
                <label class="form-label small fw-semibold text-secondary mb-2">Payment Method</label>
                <div class="row g-2">
                    @foreach (['cash' => ['Cash', 'money-bill-wave'], 'upi' => ['UPI', 'mobile-screen-button'], 'card' => ['Card', 'credit-card'], 'bank_transfer' => ['Bank', 'building-columns']] as $method => [$label, $icon])
                        <div class="col-3">
                            <input type="radio" class="btn-check" name="payment_method" id="pm_{{ $method }}" value="{{ $method }}" {{ old('payment_method', 'cash') === $method ? 'checked' : '' }}>
                            <label class="btn btn-outline-dark btn-sm w-100 py-2 d-flex flex-column align-items-center gap-1" for="pm_{{ $method }}">
                                <i class="fa-solid fa-{{ $icon }}"></i>
                                <span style="font-size: 11px;">{{ $label }}</span>
                            </label>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-sm-6">
                    <label for="posPaymentStatus" class="form-label small fw-semibold text-secondary mb-1">Payment Status</label>
                    <select name="payment_status" id="posPaymentStatus" class="form-select form-select-sm">
                        <option value="paid" {{ old('payment_status', 'paid') === 'paid' ? 'selected' : '' }}>Paid</option>
                        <option value="pending" {{ old('payment_status') === 'pending' ? 'selected' : '' }}>Pending / Credit</option>
                    </select>
                </div>
                <div class="col-sm-6">
                    <label for="posNotes" class="form-label small fw-semibold text-secondary mb-1">Note (Optional)</label>
                    <input type="text" class="form-control form-control-sm" id="posNotes" name="notes" value="{{ old('notes') }}" placeholder="Counter / receipt note">
                </div>
            </div>

            <button type="submit" id="posSubmitBtn" class="btn btn-dark w-100 py-2 fw-bold shadow-sm" disabled>
                <i class="fa-solid fa-check me-1"></i> Complete Bill & Update Stock
            </button>
        </form>
    </div>
</div>

<!-- Recent Counter Bills (Full Width) -->
<div class="card border shadow-sm overflow-hidden mt-4" style="border-radius: 10px;">
    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0">Recent Counter Bills</h2>
        <span class="text-muted small">Latest 10 POS bills</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="bg-light text-muted text-uppercase">
                <tr>
                    <th class="px-3 py-2 border-0">Bill No</th>
                    <th class="px-3 py-2 border-0">Customer</th>
                    <th class="px-3 py-2 border-0">Payment</th>
                    <th class="px-3 py-2 border-0">Total</th>
                    <th class="px-3 py-2 border-0 text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recentBills as $bill)
                    <tr>
                        <td class="px-3 py-2 fw-semibold">
                            <a href="{{ route('admin.orders.show', ['tenant' => request()->route('tenant'), 'id' => $bill->id]) }}" class="text-decoration-none text-dark">{{ $bill->order_number }}</a>
                            <div class="text-muted" style="font-size: 11px;">{{ $bill->created_at->format('d M, h:i A') }}</div>
                        </td>
                        <td class="px-3 py-2">
                            {{ $bill->customer_name }}
                            @if ($bill->customer_phone)
                                <div class="text-muted" style="font-size: 11px;">{{ $bill->customer_phone }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-2">
                            <span class="badge bg-light text-dark border text-uppercase">{{ $bill->payment_method }}</span>
                            <span class="badge bg-{{ $bill->payment_status === 'paid' ? 'success' : 'warning' }} bg-opacity-10 text-{{ $bill->payment_status === 'paid' ? 'success' : 'warning' }}">{{ ucfirst($bill->payment_status) }}</span>
                        </td>
                        <td class="px-3 py-2 fw-semibold">{{ $currency }}{{ number_format($bill->total_amount, 2) }}</td>
                        <td class="px-3 py-2 text-end text-nowrap">
                            <a href="{{ route('admin.orders.print', ['tenant' => request()->route('tenant'), 'id' => $bill->id, 'document' => 'invoice']) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-dark" title="Print Invoice">
                                <i class="fa-solid fa-print"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">No offline counter bills recorded yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- POS Tax Settings Modal -->
<div class="modal fade" id="posTaxModal" tabindex="-1" aria-labelledby="posTaxModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="posTaxForm" method="POST" action="{{ route('admin.pos-billing.tax-settings', ['tenant' => request()->route('tenant')]) }}" class="modal-content border-0 shadow">
            @csrf
            <div class="modal-header border-bottom">
                <h2 class="modal-title h6 fw-bold" id="posTaxModalLabel">POS Tax Settings (GST / SGST)</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="posTaxErrorAlert" class="alert alert-danger py-2 px-3 small d-none" role="alert"></div>
                <div class="d-flex justify-content-between align-items-center bg-light rounded p-3 mb-3">
                    <div>
                        <div class="fw-semibold text-dark small">Apply Taxes on POS Bills</div>
                        <div class="text-muted" style="font-size: 12px;">Turn on to automatically add GST and SGST on counter bills.</div>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="posTaxEnabledSwitch" name="enabled" value="1" {{ $initialTaxEnabled ? 'checked' : '' }} style="width: 2.6em; height: 1.35em; cursor: pointer;">
                    </div>
                </div>

                <div class="row g-3" id="posTaxRateFields">
                    <div class="col-6">
                        <label for="posTaxGstInput" class="form-label small fw-semibold">GST / CGST (%)</label>
                        <input type="number" class="form-control" id="posTaxGstInput" name="gst_rate" min="0" max="100" step="0.01" value="{{ $posTax['gst_rate'] ?? 0 }}" placeholder="e.g. 9">
                    </div>
                    <div class="col-6">
                        <label for="posTaxSgstInput" class="form-label small fw-semibold">SGST (%)</label>
                        <input type="number" class="form-control" id="posTaxSgstInput" name="sgst_rate" min="0" max="100" step="0.01" value="{{ $posTax['sgst_rate'] ?? 0 }}" placeholder="e.g. 9">
                    </div>
                </div>

                <div id="posTaxPreviewText" class="small text-muted mt-3"></div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="submit" id="posTaxSaveBtn" class="btn btn-sm btn-dark fw-medium px-3">Save Tax Settings</button>
            </div>
        </form>
    </div>
</div>

<script>
    const posCurrency = @json($currency);
    const posCatalog = @json($catalog);
    const posCustomerSuggestions = @json($customerSuggestions);
    let posTaxConfig = @json($posTax);
    const posTaxUpdateUrl = @json(route('admin.pos-billing.tax-settings', ['tenant' => request()->route('tenant')]));
    const posCsrfToken = @json(csrf_token());
    const posCart = new Map();
    const selectedVariants = new Map();

    const searchInput = document.getElementById('posSearchInput');
    const collectionFilter = document.getElementById('posCollectionFilter');
    const productGrid = document.getElementById('posProductGrid');
    const noProductsEl = document.getElementById('posNoProducts');
    const cartItemsEl = document.getElementById('posCartItems');
    const emptyCartEl = document.getElementById('posEmptyCart');
    const hiddenInputsEl = document.getElementById('posHiddenInputs');
    const clearCartBtn = document.getElementById('clearCartBtn');
    const discountInput = document.getElementById('posDiscountInput');
    const submitBtn = document.getElementById('posSubmitBtn');
    const customerPhoneInput = document.getElementById('posCustomerPhone');
    const customerNameInput = document.getElementById('posCustomerName');
    const phoneSuggestionsEl = document.getElementById('posPhoneSuggestions');

    function hidePhoneSuggestions() {
        phoneSuggestionsEl.classList.add('d-none');
        phoneSuggestionsEl.innerHTML = '';
    }

    function applyPhoneSuggestion(phone, name) {
        customerPhoneInput.value = phone;
        customerNameInput.value = name;
        hidePhoneSuggestions();
    }

    function renderPhoneSuggestions() {
        const raw = customerPhoneInput.value.trim();
        const digits = raw.replace(/\D+/g, '');
        const query = raw.toLowerCase();

        if (!raw) {
            hidePhoneSuggestions();
            return;
        }

        const matches = posCustomerSuggestions.filter((item) => {
            const itemPhone = String(item.phone || '');
            const itemDigits = itemPhone.replace(/\D+/g, '');
            return itemPhone.toLowerCase().includes(query) || (digits !== '' && itemDigits.includes(digits));
        }).slice(0, 6);

        if (matches.length === 0) {
            hidePhoneSuggestions();
            return;
        }

        phoneSuggestionsEl.innerHTML = matches.map((item, idx) => `
            <button type="button" class="list-group-item list-group-item-action py-2 px-3 d-flex justify-content-between align-items-center small" data-idx="${idx}">
                <span class="fw-semibold text-dark">${escapeHtml(item.phone)}</span>
                <span class="text-muted text-truncate ms-2">${escapeHtml(item.name)}</span>
            </button>
        `).join('');

        phoneSuggestionsEl.querySelectorAll('button').forEach((btn, idx) => {
            btn.addEventListener('mousedown', (e) => {
                e.preventDefault();
                const picked = matches[idx];
                if (picked) {
                    applyPhoneSuggestion(picked.phone, picked.name);
                }
            });
        });

        phoneSuggestionsEl.classList.remove('d-none');
    }

    customerPhoneInput.addEventListener('input', renderPhoneSuggestions);
    customerPhoneInput.addEventListener('focus', renderPhoneSuggestions);
    customerPhoneInput.addEventListener('blur', () => {
        setTimeout(hidePhoneSuggestions, 120);
    });
    customerPhoneInput.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            hidePhoneSuggestions();
        }
    });

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function cartKey(productId, variantId) {
        return `${productId}:${variantId}`;
    }

    function inCartQty(productId, variantId) {
        const entry = posCart.get(cartKey(productId, variantId));
        return entry ? entry.quantity : 0;
    }

    function addToBill(productId, variantId) {
        const product = posCatalog.find(p => p.id === productId);
        if (!product) return;
        const variant = product.variants.find(v => v.id === variantId) || product.variants[0];
        if (!variant) return;

        const key = cartKey(product.id, variant.id);
        const existing = posCart.get(key);
        const nextQty = (existing ? existing.quantity : 0) + 1;

        if (!product.continue_selling_when_out_of_stock && nextQty > variant.stock) {
            return;
        }

        if (existing) {
            existing.quantity = nextQty;
        } else {
            posCart.set(key, {
                productId: product.id,
                variantId: variant.id,
                title: product.title,
                size: variant.size,
                sku: variant.sku,
                price: Number(variant.price || 0),
                quantity: 1,
                maxStock: variant.stock,
                allowBackorder: Boolean(product.continue_selling_when_out_of_stock),
            });
        }

        renderCart();
        renderProducts();
    }

    function updateCartQty(key, delta) {
        const item = posCart.get(key);
        if (!item) return;

        const nextQty = item.quantity + delta;
        if (nextQty <= 0) {
            posCart.delete(key);
        } else if (item.allowBackorder || nextQty <= item.maxStock) {
            item.quantity = nextQty;
        }

        renderCart();
        renderProducts();
    }

    function updateCartPrice(key, value) {
        const item = posCart.get(key);
        if (!item) return;
        item.price = Math.max(0, Number(value) || 0);
        renderTotalsOnly();
        syncHiddenInputs();
    }

    function removeCartItem(key) {
        posCart.delete(key);
        renderCart();
        renderProducts();
    }

    function syncHiddenInputs() {
        hiddenInputsEl.innerHTML = '';
        let idx = 0;
        posCart.forEach((item) => {
            hiddenInputsEl.insertAdjacentHTML('beforeend', `
                <input type="hidden" name="items[${idx}][product_id]" value="${item.productId}">
                <input type="hidden" name="items[${idx}][variant_id]" value="${item.variantId}">
                <input type="hidden" name="items[${idx}][quantity]" value="${item.quantity}">
                <input type="hidden" name="items[${idx}][price]" value="${item.price}">
            `);
            idx++;
        });
    }

    function formatTaxRateLabel(rate) {
        return Number(rate).toFixed(2).replace(/\.?0+$/, '');
    }

    function updateTaxBadgeAndPreview() {
        const badge = document.getElementById('posTaxHeaderBadge');
        const totalRate = Math.round(((Number(posTaxConfig.gst_rate) || 0) + (Number(posTaxConfig.sgst_rate) || 0)) * 100) / 100;
        if (posTaxConfig.enabled) {
            badge.className = 'badge bg-success bg-opacity-10 text-success';
            badge.textContent = `ON · ${formatTaxRateLabel(totalRate)}%`;
        } else {
            badge.className = 'badge bg-secondary bg-opacity-10 text-secondary';
            badge.textContent = 'OFF';
        }
    }

    function updateTaxModalPreview() {
        const enabled = document.getElementById('posTaxEnabledSwitch').checked;
        const gstInput = document.getElementById('posTaxGstInput');
        const sgstInput = document.getElementById('posTaxSgstInput');
        const rateFields = document.getElementById('posTaxRateFields');
        const preview = document.getElementById('posTaxPreviewText');

        const gst = Math.max(0, Number(gstInput.value) || 0);
        const sgst = Math.max(0, Number(sgstInput.value) || 0);
        const combined = Math.round((gst + sgst) * 100) / 100;

        rateFields.style.opacity = enabled ? '1' : '0.55';
        gstInput.disabled = !enabled;
        sgstInput.disabled = !enabled;

        if (!enabled) {
            preview.textContent = 'Tax is turned off — 0% tax will be added to POS bills.';
        } else {
            preview.textContent = `Combined POS tax: ${formatTaxRateLabel(combined)}% (GST ${formatTaxRateLabel(gst)}% + SGST ${formatTaxRateLabel(sgst)}%).`;
        }
    }

    function renderTotalsOnly() {
        let subtotal = 0;
        let totalUnits = 0;
        posCart.forEach((item) => {
            subtotal += item.price * item.quantity;
            totalUnits += item.quantity;
        });

        const discount = Math.max(0, Number(discountInput.value) || 0);
        const taxable = Math.max(0, subtotal - discount);

        const gstRate = posTaxConfig.enabled ? (Number(posTaxConfig.gst_rate) || 0) : 0;
        const sgstRate = posTaxConfig.enabled ? (Number(posTaxConfig.sgst_rate) || 0) : 0;
        const gstAmount = gstRate > 0 ? Math.round((taxable * (gstRate / 100)) * 100) / 100 : 0;
        const sgstAmount = sgstRate > 0 ? Math.round((taxable * (sgstRate / 100)) * 100) / 100 : 0;
        const total = Math.round((taxable + gstAmount + sgstAmount) * 100) / 100;

        const taxRowsEl = document.getElementById('posTaxSummaryRows');
        let taxHtml = '';
        if (posTaxConfig.enabled && (gstRate > 0 || sgstRate > 0)) {
            if (gstRate > 0) {
                taxHtml += `<div class="d-flex justify-content-between small text-secondary mb-1"><span>GST (${formatTaxRateLabel(gstRate)}%)</span><span>${posCurrency}${gstAmount.toFixed(2)}</span></div>`;
            }
            if (sgstRate > 0) {
                taxHtml += `<div class="d-flex justify-content-between small text-secondary mb-1"><span>SGST (${formatTaxRateLabel(sgstRate)}%)</span><span>${posCurrency}${sgstAmount.toFixed(2)}</span></div>`;
            }
        }
        taxRowsEl.innerHTML = taxHtml;

        document.getElementById('posItemCount').textContent = String(totalUnits);
        document.getElementById('posSubtotal').textContent = `${posCurrency}${subtotal.toFixed(2)}`;
        document.getElementById('posGrandTotal').textContent = `${posCurrency}${total.toFixed(2)}`;
        submitBtn.disabled = posCart.size === 0;
    }

    function renderCart() {
        cartItemsEl.innerHTML = '';
        const hasItems = posCart.size > 0;
        emptyCartEl.classList.toggle('d-none', hasItems);
        clearCartBtn.classList.toggle('d-none', !hasItems);

        posCart.forEach((item, key) => {
            const atLimit = !item.allowBackorder && item.quantity >= item.maxStock;
            const lineTotal = item.price * item.quantity;
            const sizeLabel = item.size ? `<span class="text-muted">· ${escapeHtml(item.size)}</span>` : '';
            cartItemsEl.insertAdjacentHTML('beforeend', `
                <div class="border rounded p-2 mb-2 bg-white">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="small">
                            <div class="fw-semibold text-dark">${escapeHtml(item.title)} ${sizeLabel}</div>
                            <div class="text-muted" style="font-size: 11px;">Stock left: ${item.allowBackorder ? 'Unlimited' : Math.max(0, item.maxStock - item.quantity)}</div>
                        </div>
                        <button type="button" class="btn btn-sm text-danger p-0" onclick="removeCartItem('${key}')" aria-label="Remove item">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                    <div class="d-flex justify-content-between align-items-center gap-2 mt-2">
                        <div class="input-group input-group-sm" style="width: 105px;">
                            <button class="btn btn-outline-secondary" type="button" onclick="updateCartQty('${key}', -1)">-</button>
                            <span class="input-group-text bg-white flex-grow-1 justify-content-center">${item.quantity}</span>
                            <button class="btn btn-outline-secondary" type="button" onclick="updateCartQty('${key}', 1)" ${atLimit ? 'disabled' : ''}>+</button>
                        </div>
                        <div class="d-flex align-items-center gap-1">
                            <span class="small text-muted">${posCurrency}</span>
                            <input type="number" class="form-control form-control-sm text-end" value="${item.price}" min="0" step="0.01" style="width: 78px;" oninput="updateCartPrice('${key}', this.value)" aria-label="Unit price">
                        </div>
                        <div class="small fw-bold text-dark text-end" style="min-width: 68px;">${posCurrency}${lineTotal.toFixed(2)}</div>
                    </div>
                </div>
            `);
        });

        syncHiddenInputs();
        renderTotalsOnly();
    }

    function filteredCatalog() {
        const q = searchInput.value.trim().toLowerCase();
        const collectionId = collectionFilter.value;

        return posCatalog.filter((product) => {
            if (collectionId && String(product.collection_id ?? '') !== collectionId) {
                return false;
            }
            if (!q) return true;
            if (product.title.toLowerCase().includes(q)) return true;
            return product.variants.some((v) =>
                (v.size && v.size.toLowerCase().includes(q)) ||
                (v.sku && v.sku.toLowerCase().includes(q))
            );
        });
    }

    function renderProducts() {
        const list = filteredCatalog();
        productGrid.innerHTML = '';
        noProductsEl.classList.toggle('d-none', list.length > 0);

        list.forEach((product) => {
            const variants = product.variants || [];
            if (variants.length === 0) {
                return;
            }

            const selectId = `pos_var_${product.id}`;
            const selectedVariantId = selectedVariants.get(product.id) ?? variants[0].id;
            const activeVariant = variants.find(v => v.id === selectedVariantId) || variants[0];

            const usedQty = inCartQty(product.id, activeVariant.id);
            const remaining = Math.max(0, activeVariant.stock - usedQty);
            const outOfStock = !product.continue_selling_when_out_of_stock && remaining <= 0;

            const thumb = product.image_url
                ? `<img src="${escapeHtml(product.image_url)}" alt="${escapeHtml(product.title)}" class="rounded border flex-shrink-0" style="width: 48px; height: 48px; object-fit: cover;">`
                : `<div class="rounded border bg-light d-flex align-items-center justify-content-center flex-shrink-0 text-muted" style="width: 48px; height: 48px;"><i class="fa-solid fa-box"></i></div>`;

            let variantControl = '';
            if (variants.length === 1) {
                const metaParts = [
                    activeVariant.size ? escapeHtml(activeVariant.size) : '',
                    activeVariant.sku ? `SKU: ${escapeHtml(activeVariant.sku)}` : '',
                ].filter(Boolean);
                variantControl = metaParts.length
                    ? `<div class="small text-muted mt-2">${metaParts.join(' · ')}</div>`
                    : '';
            } else if (variants.length <= 4) {
                variantControl = `<div class="d-flex flex-wrap gap-1 mt-2">
                    ${variants.map(v => {
                        const isSelected = v.id === activeVariant.id;
                        return `<button type="button" class="btn btn-sm py-0 px-2 ${isSelected ? 'btn-dark' : 'btn-outline-secondary'}" style="font-size: 12px;" onclick="selectProductVariant(${product.id}, ${v.id})">${escapeHtml(v.size || 'Default')}</button>`;
                    }).join('')}
                </div>`;
            } else {
                variantControl = `<select id="${selectId}" class="form-select form-select-sm mt-2" onchange="selectProductVariant(${product.id}, this.value)">
                    ${variants.map(v => `<option value="${v.id}" ${v.id === activeVariant.id ? 'selected' : ''}>${escapeHtml(v.size || 'Default')}</option>`).join('')}
                </select>`;
            }

            const stockBadge = product.continue_selling_when_out_of_stock
                ? `<span class="badge bg-info bg-opacity-10 text-info">Stock: ${remaining}</span>`
                : (remaining > 0
                    ? `<span class="badge bg-success bg-opacity-10 text-success">Stock: ${remaining}</span>`
                    : `<span class="badge bg-danger bg-opacity-10 text-danger">Out of stock</span>`);

            productGrid.insertAdjacentHTML('beforeend', `
                <div class="col-sm-6 px-2" style="min-width: 0;">
                    <div class="pos-product-card border rounded p-3 h-100 d-flex flex-column justify-content-between bg-white">
                        <div style="min-width: 0;">
                            <div class="d-flex gap-2 align-items-start" style="min-width: 0;">
                                ${thumb}
                                <div class="flex-grow-1" style="min-width: 0; overflow: hidden;">
                                    <div class="pos-title-wrap fw-semibold text-dark" title="${escapeHtml(product.title)}">
                                        <span class="pos-title-text">${escapeHtml(product.title)}</span>
                                    </div>
                                    <div class="d-flex align-items-center flex-wrap gap-2 mt-1">
                                        <span class="fw-bold text-primary small">${posCurrency}${Number(activeVariant.price).toFixed(2)}</span>
                                        ${stockBadge}
                                    </div>
                                </div>
                            </div>
                            ${variantControl}
                        </div>
                        <button type="button" class="btn btn-sm ${outOfStock ? 'btn-outline-secondary' : 'btn-dark'} w-100 mt-3" onclick="addToBill(${product.id}, ${activeVariant.id})" ${outOfStock ? 'disabled' : ''}>
                            <i class="fa-solid fa-plus me-1"></i> ${outOfStock ? 'Out of stock' : 'Add to bill'}
                        </button>
                    </div>
                </div>
            `);
        });

        measurePosTitleOverflows();
    }

    function measurePosTitleOverflows() {
        document.querySelectorAll('.pos-title-wrap').forEach((wrap) => {
            delete wrap.dataset.overflow;
            wrap.style.removeProperty('--pos-scroll-distance');
            wrap.style.removeProperty('--pos-scroll-duration');
            const diff = wrap.scrollWidth - wrap.clientWidth;
            if (diff > 2) {
                wrap.dataset.overflow = 'true';
                wrap.style.setProperty('--pos-scroll-distance', `${diff + 8}px`);
                wrap.style.setProperty('--pos-scroll-duration', `${Math.max(2.6, diff / 35)}s`);
            }
        });
    }

    window.addEventListener('resize', measurePosTitleOverflows);

    function selectProductVariant(productId, variantId) {
        selectedVariants.set(productId, Number(variantId));
        renderProducts();
    }

    clearCartBtn.addEventListener('click', () => {
        posCart.clear();
        renderCart();
        renderProducts();
    });

    searchInput.addEventListener('input', renderProducts);
    searchInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            const q = searchInput.value.trim().toLowerCase();
            if (!q) return;
            const list = filteredCatalog();
            if (list.length === 1 && list[0].variants.length > 0) {
                const matchedVariant = list[0].variants.find(v => v.sku && v.sku.toLowerCase() === q) || list[0].variants[0];
                addToBill(list[0].id, matchedVariant.id);
            }
        }
    });
    collectionFilter.addEventListener('change', renderProducts);
    discountInput.addEventListener('input', renderTotalsOnly);

    const posTaxEnabledSwitch = document.getElementById('posTaxEnabledSwitch');
    const posTaxGstInput = document.getElementById('posTaxGstInput');
    const posTaxSgstInput = document.getElementById('posTaxSgstInput');
    const posTaxForm = document.getElementById('posTaxForm');
    const posTaxErrorAlert = document.getElementById('posTaxErrorAlert');
    const posTaxSaveBtn = document.getElementById('posTaxSaveBtn');

    [posTaxEnabledSwitch, posTaxGstInput, posTaxSgstInput].forEach((el) => {
        el.addEventListener('input', updateTaxModalPreview);
        el.addEventListener('change', updateTaxModalPreview);
    });

    posTaxForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        posTaxErrorAlert.classList.add('d-none');
        posTaxSaveBtn.disabled = true;

        try {
            const response = await fetch(posTaxUpdateUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': posCsrfToken,
                },
                body: JSON.stringify({
                    enabled: posTaxEnabledSwitch.checked,
                    gst_rate: Number(posTaxGstInput.value) || 0,
                    sgst_rate: Number(posTaxSgstInput.value) || 0,
                }),
            });
            const data = await response.json();
            if (!response.ok) {
                const msg = data.message || 'Unable to save tax settings.';
                posTaxErrorAlert.textContent = msg;
                posTaxErrorAlert.classList.remove('d-none');
                return;
            }
            posTaxConfig = data.pos_tax;
            updateTaxBadgeAndPreview();
            renderTotalsOnly();

            if (window.bootstrap && window.bootstrap.Modal) {
                const modalEl = document.getElementById('posTaxModal');
                const modalInstance = window.bootstrap.Modal.getInstance(modalEl) || new window.bootstrap.Modal(modalEl);
                modalInstance.hide();
            }
        } catch (err) {
            posTaxErrorAlert.textContent = 'Network error while saving tax settings.';
            posTaxErrorAlert.classList.remove('d-none');
        } finally {
            posTaxSaveBtn.disabled = false;
        }
    });

    updateTaxBadgeAndPreview();
    updateTaxModalPreview();
    renderProducts();
    renderCart();
</script>
@endsection
