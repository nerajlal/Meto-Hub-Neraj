<div class="table-responsive">
<table class="table table-hover align-middle mb-0 sa-store-table">
    <thead class="table-light small"><tr><th>Store / owner</th><th>Plan / theme</th><th>Subscription</th><th>Trial</th><th>Registered</th><th>Details</th></tr></thead>
    <tbody>
    @forelse($tenants as $store)
        @php
            $state = $overview->describe($store);
        @endphp
        <tr>
            <td><a href="{{ route('super_admin.tenants.show', $store->id) }}" class="fw-semibold text-decoration-none">{{ $store->name }}</a><span class="small text-muted d-block">#{{ $store->id }} · {{ $store->slug }}</span>@if($store->is_frozen)<span class="badge text-bg-danger">Frozen</span>@endif
                @if($store->admin)<span class="small d-block">{{ $store->admin->name }}</span><span class="small text-muted d-block">{{ $store->admin->email }}</span><span class="badge {{ $store->admin->email_verified_at ? 'text-bg-light' : 'text-bg-warning' }}">{{ $store->admin->email_verified_at ? 'Email verified' : 'Email unverified' }}</span>@else<span class="small text-danger d-block">No store owner assigned</span>@endif
            </td>
            <td>
                <span class="fw-semibold">{{ $state['plan_name'] }}</span>
                @if($state['monthly_price'] !== null)
                    <span class="small text-muted d-block">₹{{ number_format($state['monthly_price']) }}/month</span>
                @endif
                <span class="small text-muted d-block">{{ $state['theme_name'] }}</span>
                <details class="mt-2"><summary class="small text-primary" style="cursor:pointer">Edit plan</summary>
                    <form method="POST" action="{{ route('super_admin.tenants.plan.update', $store->id) }}" class="mt-2" style="min-width:210px">@csrf @method('PATCH')
                        <label class="small" for="plan-{{ $store->id }}">Plan</label>
                        <select id="plan-{{ $store->id }}" name="plan" class="form-select form-select-sm mb-2" required>
                            @if(!array_key_exists((string) $store->plan, config('saas.plans', [])))
                                <option value="" disabled selected>{{ $state['plan_name'] }} (Legacy)</option>
                            @endif
                            @foreach(config('saas.plans') as $planKey => $planDef)
                                <option value="{{ $planKey }}" @selected($store->plan === $planKey)>{{ $planDef['name'] }} (₹{{ number_format($planDef['monthly_price']) }}/mo)</option>
                            @endforeach
                        </select>
                        <label class="small" for="plan-reason-{{ $store->id }}">Reason (optional)</label>
                        <input id="plan-reason-{{ $store->id }}" name="reason" maxlength="500" class="form-control form-control-sm mb-2" placeholder="Support upgrade">
                        <button class="btn btn-sm btn-primary">Save plan</button>
                    </form>
                </details>
            </td>
            <td><span class="badge text-bg-{{ $state['badge'] }}">{{ $state['label'] }}</span><span class="small text-muted d-block mt-1">Provider: {{ $state['raw_status'] }}</span>@if($store->razorpay_subscription_id)<code class="small sa-reference">{{ $store->razorpay_subscription_id }}</code>@endif</td>
            <td><span class="small">{{ $state['trial_label'] }}</span><span class="small text-muted d-block">Ends {{ $state['trial_ends_at']->format('d M Y, H:i') }} ({{ config('app.timezone') }})</span>
                <details class="mt-2"><summary class="small text-primary">Edit trial</summary>
                    <form method="POST" action="{{ route('super_admin.tenants.trial.update', $store->id) }}" class="mt-2" style="min-width:220px">@csrf @method('PATCH')
                        <label class="small" for="trial-{{ $store->id }}">Trial ends ({{ config('app.timezone') }})</label>
                        <input id="trial-{{ $store->id }}" type="datetime-local" name="trial_ends_at" value="{{ $state['trial_ends_at']->format('Y-m-d\TH:i') }}" class="form-control form-control-sm mb-2" required>
                        <label class="small" for="trial-reason-{{ $store->id }}">Reason</label><input id="trial-reason-{{ $store->id }}" name="reason" maxlength="500" class="form-control form-control-sm mb-2" required>
                        <button class="btn btn-sm btn-primary">Save trial</button>
                    </form>
                </details></td>
            <td class="small">{{ $store->created_at->format('d M Y') }}</td>
            <td>
                <div class="d-flex flex-column gap-2 align-items-start">
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('super_admin.tenants.show', $store->id) }}">View store</a>
                    <a class="btn btn-sm btn-primary" href="{{ route('admin.dashboard', ['tenant' => $store->id]) }}" target="_blank" rel="noopener noreferrer" aria-label="Open {{ $store->name }} admin in a new tab">Open store admin ↗</a>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteStoreModal{{ $store->id }}">
                        <i class="fas fa-trash-alt me-1"></i> Delete store
                    </button>
                </div>
                <details class="mt-2"><summary class="small text-secondary" style="cursor:pointer">Manage store</summary>
                    <div class="border rounded p-2 mt-2" style="min-width:230px">
                        <form method="POST" action="{{ route('super_admin.tenants.freeze', $store->id) }}" class="mb-0">@csrf @method('PATCH')
                            <input type="hidden" name="frozen" value="{{ $store->is_frozen ? '0' : '1' }}">
                            @unless($store->is_frozen)<label class="small" for="freeze-reason-{{ $store->id }}">Freeze reason (internal, optional)</label><input class="form-control form-control-sm mb-2" id="freeze-reason-{{ $store->id }}" name="reason" maxlength="1000">@endunless
                            <p class="small text-muted">{{ $store->is_frozen ? 'Restore access under normal billing rules.' : 'Block storefront and merchant admin. Data stays saved. Gateway billing continues.' }}</p>
                            <button class="btn btn-sm btn-outline-warning">{{ $store->is_frozen ? 'Unfreeze store' : 'Freeze store' }}</button>
                        </form>
                    </div>
                </details>

                <!-- Delete Store Modal -->
                <div class="modal fade" id="deleteStoreModal{{ $store->id }}" tabindex="-1" aria-labelledby="deleteStoreModalLabel{{ $store->id }}" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <form method="POST" action="{{ route('super_admin.tenants.delete', $store->id) }}">
                                @csrf
                                @method('DELETE')
                                <div class="modal-header bg-danger text-white">
                                    <h5 class="modal-title h6" id="deleteStoreModalLabel{{ $store->id }}"><i class="fas fa-exclamation-triangle me-2"></i> Delete Store: {{ $store->name }}</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body text-start">
                                    <p class="text-danger fw-semibold mb-2">Are you sure you want to delete this store?</p>
                                    <p class="small text-muted mb-3">
                                        This will remove <strong>{{ $store->name }}</strong> (#{{ $store->id }}) from active stores and block access to its storefront and admin panel. Historical order and payment records are retained. Live gateway subscriptions must be cancelled first.
                                    </p>
                                    <div class="mb-3">
                                        <label class="form-label small fw-semibold" for="delete-store-modal-{{ $store->id }}">
                                            To confirm, type <strong class="text-danger">{{ $store->name }}</strong> below:
                                        </label>
                                        <input class="form-control" id="delete-store-modal-{{ $store->id }}" name="confirm_name" placeholder="{{ $store->name }}" required autocomplete="off">
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-trash-alt me-1"></i> Confirm &amp; Delete Store</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="text-center text-muted py-5">No stores match these filters.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
