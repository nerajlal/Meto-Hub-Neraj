<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantPaymentSetting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    /**
     * Show domain settings view.
     */
    public function domainIndex()
    {
        $tenantId = request()->attributes->get('resolved_tenant_id') ?? auth()->user()->tenant_id ?? session('active_tenant_id') ?? 1;
        $tenant = Tenant::findOrFail($tenantId);

        return view('admin.settings.domain', compact('tenant'));
    }

    /**
     * Update domain settings.
     */
    public function domainUpdate(Request $request)
    {
        $tenantId = request()->attributes->get('resolved_tenant_id') ?? auth()->user()->tenant_id ?? session('active_tenant_id') ?? 1;
        $tenant = Tenant::findOrFail($tenantId);

        if (is_string($request->input('domain'))) {
            $request->merge(['domain' => app(\App\Services\StoreDomains::class)->normalizeHost($request->input('domain'))]);
        }
        $request->validate([
            'domain' => ['nullable', 'string', 'max:253', 'unique:tenants,domain,'.$tenantId, function ($attribute, $value, $fail) use ($tenant, $tenantId) {
                if (! $value) return;
                $domains = app(\App\Services\StoreDomains::class);
                if ($domains->domainConflictExists($value, (int) $tenantId)) {
                    $fail('This domain is already connected to another store.');
                    return;
                }
                if ($domains->withinNamespace($value)) {
                    if (! $domains->availableHostname($value)) {
                        $fail('Choose an available, non-reserved subdomain with up to 63 lowercase letters, numbers, or hyphens.');
                    }
                    return;
                }
                $candidate = clone $tenant;
                $candidate->domain = $value;
                try {
                    app(\App\Services\IntegrationDomainVerification::class)->domain($candidate);
                } catch (\Illuminate\Validation\ValidationException $e) {
                    $fail('Use a valid hostname different from the MetoHub root platform domain.');
                }
                if (! app(\App\Services\PlanAccess::class)->allows($tenant, 'custom_domain')) {
                    $fail('Your current plan supports a free platform subdomain. Upgrade to connect a custom domain.');
                }
            }],
        ]);

        $domain = $request->domain ? strtolower(trim($request->domain)) : null;
        \Illuminate\Support\Facades\DB::transaction(function () use ($tenant, $domain) {
            $changed = $tenant->domain !== $domain;
            $tenant->update(['domain' => $domain]);
            if ($changed) {
                \App\Models\StoreIntegration::where('tenant_id', $tenant->id)->update([
                    'verified_domain' => null, 'domain_token' => null, 'domain_verified_at' => null,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Domain settings updated successfully.');
    }

    /**
     * Show payment settings view.
     */
    public function paymentIndex()
    {
        $tenantId = request()->attributes->get('resolved_tenant_id') ?? auth()->user()->tenant_id ?? session('active_tenant_id');
        $paymentSetting = TenantPaymentSetting::firstOrCreate(['tenant_id' => $tenantId]);

        $paymentIssues = \App\Models\CustomerPayment::where('tenant_id', $tenantId)
            ->whereIn('status', ['review', 'captured', 'creation_unknown'])->latest()->limit(20)->get();
        return view('admin.settings.payment', compact('paymentSetting', 'paymentIssues'));
    }

    /**
     * Update payment settings.
     */
    public function paymentUpdate(Request $request)
    {
        $tenantId = request()->attributes->get('resolved_tenant_id') ?? auth()->user()->tenant_id ?? session('active_tenant_id');
        $paymentSetting = TenantPaymentSetting::firstOrCreate(['tenant_id' => $tenantId]);

        $validated = $request->validate([
            'cod_enabled' => 'nullable|boolean',
            'whatsapp_checkout_enabled' => 'nullable|boolean',
            'razorpay_enabled' => 'nullable|boolean',
            'razorpay_key' => 'nullable|string|max:255',
            'razorpay_secret' => 'nullable|string|max:255',
            'razorpay_webhook_secret' => 'nullable|string|min:16|max:255',
            'phonepe_enabled' => 'nullable|boolean',
            'paytm_enabled' => 'nullable|boolean',
            'paytm_mid' => 'nullable|string|regex:/^[A-Za-z0-9]{4,100}$/',
            'paytm_merchant_key' => 'nullable|string|size:16',
            'paytm_environment' => 'nullable|in:test,live',
            'paytm_website_name' => 'nullable|string|regex:/^[A-Za-z0-9_]{1,100}$/',
            'phonepe_client_id' => 'nullable|string|max:150',
            'phonepe_client_version' => 'nullable|integer|min:1|max:2147483647',
            'phonepe_client_secret' => 'nullable|string|max:255',
            'phonepe_environment' => 'nullable|in:test,live',
            'phonepe_webhook_username' => 'nullable|string|regex:/^[A-Za-z0-9_.@-]{1,100}$/',
            'phonepe_webhook_password' => 'nullable|string|min:16|max:255',
        ]);

        $razorpayKey = $request->input('razorpay_key', $paymentSetting->razorpay_key);
        $razorpaySecret = $request->filled('razorpay_secret') ? $request->razorpay_secret : $paymentSetting->razorpay_secret;
        $webhookSecret = $request->filled('razorpay_webhook_secret') ? $request->razorpay_webhook_secret : $paymentSetting->razorpay_webhook_secret;
        $razorpayCanEnable = !empty($razorpayKey) && !empty($razorpaySecret) && !empty($webhookSecret);
        if ($request->boolean('razorpay_enabled') && !$razorpayCanEnable) {
            throw \Illuminate\Validation\ValidationException::withMessages(['razorpay_enabled' => 'Set the Key ID, Key Secret and webhook secret before enabling Razorpay.']);
        }
        if ($request->boolean('razorpay_enabled') && !preg_match('/^rzp_(test|live)_[a-zA-Z0-9]+$/', (string) $razorpayKey)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['razorpay_key' => 'Enter a valid Razorpay test or live Key ID.']);
        }

        $updateData = [
            'cod_enabled' => $request->boolean('cod_enabled'),
            'whatsapp_checkout_enabled' => $request->boolean('whatsapp_checkout_enabled'),
            'stripe_enabled' => false,
            'razorpay_enabled' => $request->boolean('razorpay_enabled') && $razorpayCanEnable,
            'phonepe_enabled' => $request->boolean('phonepe_enabled'),
            'paytm_enabled' => $request->boolean('paytm_enabled'),
        ];

        if ($request->filled('razorpay_webhook_secret')) $updateData['razorpay_webhook_secret'] = $validated['razorpay_webhook_secret'];

        if ($request->has('razorpay_key')) {
            $updateData['razorpay_key'] = $validated['razorpay_key'] ?? null;
        }
        if ($request->filled('razorpay_secret')) {
            $updateData['razorpay_secret'] = $validated['razorpay_secret'];
        }

        $gatewayFields = ['paytm_mid', 'paytm_merchant_key', 'paytm_environment', 'paytm_website_name',
            'phonepe_client_id', 'phonepe_client_version', 'phonepe_client_secret', 'phonepe_environment',
            'phonepe_webhook_username', 'phonepe_webhook_password'];
        $secretFields = ['paytm_merchant_key', 'phonepe_client_secret', 'phonepe_webhook_password'];
        foreach ($gatewayFields as $field) {
            if (in_array($field, $secretFields, true) && !$request->filled($field)) continue;
            if ($request->has($field)) $updateData[$field] = $validated[$field] ?? null;
        }
        foreach (['paytm' => ['paytm_mid', 'paytm_merchant_key', 'paytm_environment', 'paytm_website_name'],
            'phonepe' => ['phonepe_client_id', 'phonepe_client_version', 'phonepe_client_secret', 'phonepe_environment', 'phonepe_webhook_username', 'phonepe_webhook_password']] as $gateway => $required) {
            if (!$request->boolean($gateway.'_enabled')) continue;
            foreach ($required as $field) {
                if (empty(array_key_exists($field, $updateData) ? $updateData[$field] : $paymentSetting->$field)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([$field => 'Complete all '.$gateway.' merchant credentials before enabling checkout.']);
                }
            }
        }

        $paymentSetting->update($updateData);

        return redirect()->back()->with('success', 'Payment gateway settings updated successfully.');
    }

    public function retryCustomerPayment(Request $request, string $checkout)
    {
        $request->validate(['confirm_not_refunded' => 'required|accepted']);
        $tenantId = $request->attributes->get('resolved_tenant_id');
        $payment = \App\Models\CustomerPayment::where('tenant_id', $tenantId)->where('gateway', 'phonepe')->where('status', 'review')->findOrFail($checkout);
        try {
            $payment = app(\App\Services\AlternativeCustomerGateways::class)->reconcile($payment, app(\App\Services\CustomerPayments::class), true);
        } catch (\Throwable $e) {
            return back()->withErrors(['payment' => 'The provider could not confirm payment. Nothing was fulfilled; check again later.']);
        }
        return back()->with('success', $payment->status === 'completed' ? 'Payment verified and order created.' : 'This payment still requires review.');
    }

    /**
     * Show storefront pages settings view.
     */
    public function storefrontIndex()
    {
        $tenantId = request()->attributes->get('resolved_tenant_id') ?? auth()->user()->tenant_id ?? session('active_tenant_id') ?? 1;
        $tenant = Tenant::findOrFail($tenantId);
        $registeredContact = \App\Models\User::withoutGlobalScopes()->where('tenant_id', $tenant->id)
            ->where('type', 'admin')->oldest('id')->first();
        $contactDefaults = [
            'name' => $registeredContact?->name,
            'email' => $tenant->contact_email ?? $registeredContact?->email,
            'phone' => $tenant->contact_phone ?? $registeredContact?->phone,
            'whatsapp' => $tenant->whatsapp_number ?? preg_replace('/\D/', '', $registeredContact?->phone ?? ''),
        ];

        return view('admin.settings.storefront', compact('tenant', 'contactDefaults'));
    }

    /**
     * Update storefront pages settings.
     */
    public function storefrontUpdate(Request $request)
    {
        $tenantId = request()->attributes->get('resolved_tenant_id') ?? auth()->user()->tenant_id ?? session('active_tenant_id') ?? 1;
        $tenant = Tenant::findOrFail($tenantId);

        $request->validate([
            'store_name' => 'required|string|max:191',
            'trust_badges_text' => 'nullable|string|max:1000',
            'hero_eyebrow' => 'nullable|string|max:120',
            'hero_heading' => 'nullable|string|max:200',
            'hero_description' => 'nullable|string|max:1000',
            'hero_button_label' => 'nullable|string|max:60',
            'about_title' => 'required|string|max:255',
            'about_text' => 'nullable|string',
            'about_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'remove_about_image' => 'nullable|boolean',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:255',
            'whatsapp_number' => 'nullable|string|max:255',
            'contact_address' => 'nullable|string',
            'shipping_policy' => 'nullable|string',
            'return_policy' => 'nullable|string',
            'terms_of_service' => 'nullable|string',
            'mobile_grid_cols' => 'required|integer|in:1,2,3',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,svg,webp|max:2048',
            'favicon' => 'nullable|image|mimes:ico,jpeg,png,jpg,svg,webp|max:1024',
            'primary_color' => 'required|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'dark_color' => 'required|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'accent_color' => 'required|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'currency' => 'required|string|in:INR,USD,EUR,GBP,AED,CAD,AUD',
            'tax_name' => 'nullable|string|max:50',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'delivery_days' => 'nullable|integer|min:0|max:30',
            'delivery_info' => 'nullable|string',
            'default_delivery_fee' => 'nullable|numeric|min:0|max:99999999.99',
            'free_delivery_threshold' => 'nullable|numeric|min:0|max:99999999.99',
            'min_order_value' => 'nullable|numeric|min:0',
        ]);

        $updateData = [
            'name' => $request->input('store_name'),
            'about_title' => $request->about_title,
            'about_text' => $request->about_text,
            'contact_email' => $request->contact_email,
            'contact_phone' => $request->contact_phone,
            'whatsapp_number' => $request->whatsapp_number,
            'contact_address' => $request->contact_address,
            'shipping_policy' => $request->shipping_policy,
            'return_policy' => $request->return_policy,
            'terms_of_service' => $request->terms_of_service,
            'mobile_grid_cols' => $request->mobile_grid_cols,
            'primary_color' => $request->primary_color,
            'dark_color' => $request->dark_color,
            'accent_color' => $request->accent_color,
            'currency' => $request->currency,
            'tax_name' => $request->tax_name,
            'tax_rate' => $request->tax_rate,
            'delivery_days' => $request->delivery_days ?? 2,
            'delivery_info' => $request->delivery_info,
            'default_delivery_fee' => $request->default_delivery_fee ?? 0,
            'free_delivery_threshold' => $request->filled('free_delivery_threshold') ? $request->free_delivery_threshold : null,
            'min_order_value' => $request->min_order_value ?? 0,
        ];

        if ($request->exists('trust_badges_text')) {
            $badges = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $request->input('trust_badges_text'))), fn ($label) => $label !== ''));
            if (count($badges) > 8 || collect($badges)->contains(fn ($label) => mb_strlen($label) > 80)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['trust_badges_text' => 'Use up to 8 labels, each no longer than 80 characters.']);
            }
            $updateData['trust_badges'] = $badges;
        }

        foreach (['hero_eyebrow', 'hero_heading', 'hero_description', 'hero_button_label'] as $field) {
            if ($request->exists($field)) {
                $value = trim((string) $request->input($field));
                $updateData[$field] = $value !== '' ? $value : null;
            }
        }

        if ($request->hasFile('about_image')) {
            $updateData['about_image'] = $request->file('about_image')->store('store-stories', 'public');
        } elseif ($request->boolean('remove_about_image')) {
            $updateData['about_image'] = null;
        }
        $previousAboutImage = $tenant->about_image;

        if ($request->has('remove_logo') && $request->remove_logo == '1') {
            if ($tenant->logo) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($tenant->logo);
            }
            $updateData['logo'] = null;
        } elseif ($request->hasFile('logo')) {
            // Delete old logo if exists
            if ($tenant->logo) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($tenant->logo);
            }
            $updateData['logo'] = $request->file('logo')->store('logos', 'public');
        }

        if ($request->has('remove_favicon') && $request->remove_favicon == '1') {
            if ($tenant->favicon) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($tenant->favicon);
            }
            $updateData['favicon'] = null;
        } elseif ($request->hasFile('favicon')) {
            // Delete old favicon if exists
            if ($tenant->favicon) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($tenant->favicon);
            }
            $updateData['favicon'] = $request->file('favicon')->store('favicons', 'public');
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($tenant, $updateData) {
            $tenant->update($updateData);
            \App\Models\User::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('type', 'admin')
                ->update(['site_name' => $tenant->name]);
        });

        if (array_key_exists('about_image', $updateData) && $previousAboutImage && $previousAboutImage !== $updateData['about_image']) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($previousAboutImage);
        }

        return redirect()->back()->with('success', 'Storefront settings updated successfully.');
    }

    /**
     * Show the checkout fields settings page.
     */
    public function checkoutFields()
    {
        $tenantId = auth()->user()->tenant_id ?? session('active_tenant_id') ?? 1;
        $tenant = Tenant::findOrFail($tenantId);

        $fields = $tenant->checkout_fields ?? [];

        return view('admin.settings.checkout_fields', compact('tenant', 'fields'));
    }

    /**
     * Update the checkout fields configuration.
     */
    public function checkoutFieldsUpdate(Request $request)
    {
        $tenantId = auth()->user()->tenant_id ?? session('active_tenant_id') ?? 1;
        $tenant = Tenant::findOrFail($tenantId);

        $fieldsData = $request->input('fields', []);

        // Ensure standard structure
        $checkoutFields = [
            // Standard Fields
            'name' => [
                'enabled' => isset($fieldsData['name']['enabled']),
                'required' => isset($fieldsData['name']['required']),
            ],
            'email' => [
                'enabled' => isset($fieldsData['email']['enabled']),
                'required' => isset($fieldsData['email']['required']),
            ],
            'phone' => [
                'enabled' => isset($fieldsData['phone']['enabled']),
                'required' => isset($fieldsData['phone']['required']),
            ],
            'use_current_location' => [
                'enabled' => isset($fieldsData['use_current_location']['enabled']),
                'required' => false,
            ],
            'delivery_date' => [
                'enabled' => isset($fieldsData['delivery_date']['enabled']),
                'required' => true,
            ],
            'delivery_time_slot' => [
                'enabled' => isset($fieldsData['delivery_time_slot']['enabled']),
                'required' => true,
            ],
            'cash_on_delivery' => [
                'enabled' => isset($fieldsData['cash_on_delivery']['enabled']),
                'required' => false,
            ],
            'pay_online' => [
                'enabled' => isset($fieldsData['pay_online']['enabled']),
                'required' => false,
            ],
            'address' => [
                'enabled' => isset($fieldsData['address']['enabled']),
                'required' => isset($fieldsData['address']['required']),
            ],
            'city' => [
                'enabled' => isset($fieldsData['city']['enabled']),
                'required' => isset($fieldsData['city']['required']),
            ],
            'state' => [
                'enabled' => isset($fieldsData['state']['enabled']),
                'required' => isset($fieldsData['state']['required']),
            ],
            'pincode' => [
                'enabled' => isset($fieldsData['pincode']['enabled']),
                'required' => isset($fieldsData['pincode']['required']),
            ],

            // Custom Extended Fields
            'company_name' => [
                'enabled' => isset($fieldsData['company_name']['enabled']),
                'required' => isset($fieldsData['company_name']['required']),
            ],
            'gst_number' => [
                'enabled' => isset($fieldsData['gst_number']['enabled']),
                'required' => isset($fieldsData['gst_number']['required']),
            ],
            'alternate_phone' => [
                'enabled' => isset($fieldsData['alternate_phone']['enabled']),
                'required' => isset($fieldsData['alternate_phone']['required']),
            ],
            'landmark' => [
                'enabled' => isset($fieldsData['landmark']['enabled']),
                'required' => isset($fieldsData['landmark']['required']),
            ],
            'order_notes' => [
                'enabled' => isset($fieldsData['order_notes']['enabled']),
                'required' => isset($fieldsData['order_notes']['required']),
            ],
        ];

        $tenant->update(['checkout_fields' => $checkoutFields]);

        return redirect()->back()->with('success', 'Checkout fields configuration updated successfully.');
    }

    /**
     * Update store maintenance mode settings.
     */
    public function updateMaintenance(Request $request)
    {
        $tenantId = request()->attributes->get('resolved_tenant_id') ?? auth()->user()->tenant_id ?? session('active_tenant_id') ?? 1;
        $tenant = Tenant::findOrFail($tenantId);

        $validated = $request->validate([
            'maintenance_mode' => 'nullable',
            'maintenance_message' => 'nullable|string|max:500',
        ]);

        $enabled = $request->boolean('maintenance_mode');

        $tenant->update([
            'maintenance_mode' => $enabled,
            'maintenance_message' => $validated['maintenance_message'] ?? null,
        ]);

        $statusText = $tenant->maintenance_mode ? 'Store maintenance mode is now active.' : 'Store maintenance mode has been turned off.';

        return redirect()->back()->with('success', $statusText);
    }

    /**
     * Submit an account deletion request.
     */
    public function requestAccountDeletion(Request $request)
    {
        $tenantId = request()->attributes->get('resolved_tenant_id') ?? auth()->user()->tenant_id ?? session('active_tenant_id') ?? 1;
        $tenant = Tenant::findOrFail($tenantId);

        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:1000',
            'confirm_email' => ['required', 'email', function ($attr, $value, $fail) {
                if (strtolower(trim($value)) !== strtolower(trim(auth()->user()->email))) {
                    $fail('The confirmation email does not match your account email.');
                }
            }],
        ]);

        $tenant->update([
            'deletion_requested_at' => now(),
            'deletion_reason' => $validated['reason'],
        ]);

        return redirect()->back()->with('success', 'Your account deletion request has been submitted to support. Our team will contact you shortly.');
    }

    /**
     * Permanently delete / deactivate site.
     */
    public function deleteSite(Request $request)
    {
        $tenantId = request()->attributes->get('resolved_tenant_id') ?? auth()->user()->tenant_id ?? session('active_tenant_id') ?? 1;
        $tenant = Tenant::findOrFail($tenantId);

        $request->validate([
            'confirm_store_name' => ['required', function ($attr, $value, $fail) use ($tenant) {
                if (trim($value) !== trim($tenant->name)) {
                    $fail('Confirmation store name does not match.');
                }
            }],
        ]);

        // Soft delete the tenant and revoke active sessions
        $tenant->delete();

        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.common.login')->with('success', 'Your site has been permanently deleted.');
    }
}
