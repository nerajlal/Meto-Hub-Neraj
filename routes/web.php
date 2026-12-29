<?php

use App\Http\Controllers\PageController;
use Illuminate\Support\Facades\Route;

Route::get('/merchant-manifest/{tenant}.webmanifest', function (int $tenant) {
    $store = App\Models\Tenant::findOrFail($tenant);
    return response()->json(['id'=>'/merchant-admin-'.$store->id,'name'=>$store->name.' · MetoHub Admin','short_name'=>'MetoHub Admin',
        'start_url'=>'/'.$store->id.'/admin/notifications','scope'=>'/'.$store->id.'/admin/','display'=>'standalone','background_color'=>'#ffffff','theme_color'=>'#7c3aed',
        'icons'=>[['src'=>'/merchant-icon-192.png','sizes'=>'192x192','type'=>'image/png'],['src'=>'/merchant-icon-512.png','sizes'=>'512x512','type'=>'image/png']],
    ], 200, ['Content-Type'=>'application/manifest+json','X-Robots-Tag'=>'noindex']);
})->whereNumber('tenant');

Route::get('/social/stores/{slug}/thumbnail.png', App\Http\Controllers\StoreShareThumbnailController::class)->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('store.share-thumbnail');

Route::get('/robots.txt', [App\Http\Controllers\SearchController::class, 'robots']);
Route::get('/llms.txt', [App\Http\Controllers\SearchController::class, 'llms']);
Route::get('/sitemap-blogs.xml', [App\Http\Controllers\SearchController::class, 'blogs']);
Route::get('/sitemap-platform.xml', [App\Http\Controllers\SearchController::class, 'platform']);
Route::get('/sitemap.xml', [App\Http\Controllers\SearchController::class, 'index']);
Route::get('/store/{store_slug}/sitemap.xml', [App\Http\Controllers\SearchController::class, 'index']);
Route::get('/store/{store_slug}/sitemap/{type}/{page}.xml', [App\Http\Controllers\SearchController::class, 'part'])->whereIn('type', ['pages','products','collections'])->whereNumber('page');

Route::get('/internal/caddy/allow-domain', App\Http\Controllers\CaddyDomainController::class)->name('internal.caddy.allow-domain');

Route::get('/', function (Illuminate\Http\Request $request) {
    $host = $request->getHost();
    // If it's a known main domain, show the SaaS landing page
    if (in_array($host, ['localhost', '127.0.0.1', 'metohub.com', 'www.metohub.com'])) {
        if ($request->has('demo_tenant')) {
            session(['demo_tenant_id' => $request->demo_tenant]);
        }

        return app(\App\Http\Controllers\LandingController::class)->homepage();
    }

    // Otherwise, assume it's a custom domain or store subdomain and dispatch to the tenant storefront
    $tenant = app(\App\Services\StoreDomains::class)->resolveHostTenant($host);
    if ($tenant) {
        return app(\App\Http\Middleware\IdentifyStorefrontTenant::class)->handle($request,
            fn ($request) => response(app(\App\Http\Controllers\PageController::class)->home($request)));
    }

    // Fallback if domain not found
    return app(\App\Http\Controllers\LandingController::class)->homepage();
})->name('landing');

// Demo routes to set tenant
Route::get('/demo/{tenantId}', function ($tenantId) {
    session(['demo_tenant_id' => $tenantId]);

    return redirect()->route('landing');
})->name('demo.set-tenant');

Route::get('/home1', fn () => redirect()->route('landing', request()->query(), 301))->name('landing.vespr');

Route::get('/home', [App\Http\Controllers\LandingController::class, 'index'])->name('landing.old');
Route::get('/templates', [App\Http\Controllers\LandingController::class, 'templates'])->name('landing.templates');

Route::get('/features', [App\Http\Controllers\LandingController::class, 'features'])->name('landing.features');
Route::get('/solutions', [App\Http\Controllers\LandingController::class, 'solutions'])->name('landing.solutions');
Route::get('/pricing', [App\Http\Controllers\LandingController::class, 'pricing'])->name('landing.pricing');
Route::get('/demo', [App\Http\Controllers\LandingController::class, 'demos'])->name('landing.demos');
Route::get('/themes', [App\Http\Controllers\LandingController::class, 'themes'])->name('landing.themes');
Route::get('/analytics', [App\Http\Controllers\LandingController::class, 'analytics'])->name('landing.analytics');
Route::post('/contact', [App\Http\Controllers\ContactController::class, 'store'])->middleware('throttle:3,1')->name('landing.contact.submit');
Route::get('/contact', [App\Http\Controllers\LandingController::class, 'contact'])->name('landing.contact');
Route::get('/about', [App\Http\Controllers\LandingController::class, 'about'])->name('landing.about');
Route::get('/privacy-policy', [App\Http\Controllers\LandingController::class, 'privacy'])->name('landing.privacy');
Route::get('/terms', [App\Http\Controllers\LandingController::class, 'terms'])->name('landing.terms');
Route::get('/refund-cancellation', [App\Http\Controllers\LandingController::class, 'refund'])->name('landing.refund');
Route::get('/careers', [App\Http\Controllers\LandingController::class, 'careers'])->name('landing.careers');
Route::get('/help-center', [App\Http\Controllers\LandingController::class, 'helpCenter'])->name('landing.help-center');
Route::get('/api-docs', [App\Http\Controllers\LandingController::class, 'apiDocs'])->name('landing.api-docs');
Route::get('/security', [App\Http\Controllers\LandingController::class, 'security'])->name('landing.security');

Route::get('/blogs', [App\Http\Controllers\LandingController::class, 'blogs'])->name('landing.blogs');
Route::get('/blogs/{id}', [App\Http\Controllers\LandingController::class, 'blogShow'])->name('landing.blog.show');
Route::post('/demo-request', [App\Http\Controllers\LandingController::class, 'handleDemoRequest'])->middleware('throttle:3,1')->name('demo.request');
Route::post('/api/landing-analytics/events', [App\Http\Controllers\LandingAnalyticsController::class, 'ingest'])->middleware('throttle:landing-analytics')->name('landing.analytics.events');

Route::post('/payments/razorpay/{tenant}/webhook', App\Http\Controllers\CustomerPaymentWebhookController::class)
    ->whereNumber('tenant')->middleware('throttle:120,1')->name('payment.razorpay.webhook');

Route::post('/payments/paytm/{checkout}/callback', [App\Http\Controllers\AlternativePaymentCallbackController::class, 'paytmCallback'])->whereUuid('checkout')->middleware('throttle:60,1')->name('payment.paytm.callback');
Route::post('/payments/paytm/{tenant}/webhook', [App\Http\Controllers\AlternativePaymentCallbackController::class, 'paytmWebhook'])->whereNumber('tenant')->middleware('throttle:120,1')->name('payment.paytm.webhook');
Route::post('/payments/phonepe/{tenant}/webhook', [App\Http\Controllers\AlternativePaymentCallbackController::class, 'phonepeWebhook'])->whereNumber('tenant')->middleware('throttle:120,1')->name('payment.phonepe.webhook');
Route::get('/payments/return/{checkout}', [App\Http\Controllers\AlternativePaymentCallbackController::class, 'returnPage'])->whereUuid('checkout')->middleware('throttle:30,1')->name('payment.return');

// Shared Actions (Global)
Route::middleware([\App\Http\Middleware\IdentifyStorefrontTenant::class, \App\Http\Middleware\TrackStorefrontCart::class])->group(function () {
    Route::post('/cart/add', [App\Http\Controllers\CartController::class, 'add'])->name('cart.add');
    Route::post('/cart/update', [App\Http\Controllers\CartController::class, 'update'])->name('cart.update');
    Route::post('/cart/remove', [App\Http\Controllers\CartController::class, 'remove'])->name('cart.remove');
    Route::get('/cart/fetch', [App\Http\Controllers\CartController::class, 'fetch'])->name('cart.fetch');
    Route::get('/cart/state', [App\Http\Controllers\CartController::class, 'state'])->name('cart.state');
    Route::post('/order/place', [App\Http\Controllers\OrderController::class, 'store'])->name('order.place');
    Route::post('/payment/initiate', [App\Http\Controllers\OnlinePaymentController::class, 'initiate'])->middleware('throttle:10,1')->name('payment.initiate');
    Route::post('/payment/verify', [App\Http\Controllers\OnlinePaymentController::class, 'verify'])->middleware('throttle:30,1')->name('payment.verify');
    Route::post('/payment/status', [App\Http\Controllers\OnlinePaymentController::class, 'status'])->middleware('throttle:20,1')->name('payment.status');
});

// v1 Nurah Theme Routes
$storefrontRoutes = function () {
    Route::get('/', [PageController::class, 'home'])->name('home');
    Route::get('/collections', [PageController::class, 'collection'])->name('collection');
    Route::get('/products', [PageController::class, 'collection'])->name('products');
    Route::get('/all-products', [PageController::class, 'allProducts'])->name('all-products');
    Route::get('/combos', [PageController::class, 'combos'])->name('combos');
    Route::get('/combo', [PageController::class, 'combo'])->name('combo');
    Route::get('/cosmopolitan', [PageController::class, 'cosmopolitan'])->name('cosmopolitan');
    Route::get('/product', [PageController::class, 'product'])->name('product');
    Route::get('/about', [PageController::class, 'about'])->name('about');
    Route::get('/contact', [PageController::class, 'contact'])->name('contact');
    // Cart drawer is used instead of a separate cart page for v1
    // Route::get('/cart', [App\Http\Controllers\CartController::class, 'index'])->name('cart');
    Route::get('/checkout', [PageController::class, 'checkout'])->name('checkout');
    Route::post('/wishlist/toggle', [App\Http\Controllers\WishlistController::class, 'toggle'])->name('wishlist.toggle');
    Route::get('/wishlist', [App\Http\Controllers\WishlistController::class, 'index'])->name('wishlist');
    Route::get('/shipping-policy', [PageController::class, 'shippingPolicy'])->name('shipping-policy');
    Route::get('/return-policy', [PageController::class, 'returnPolicy'])->name('return-policy');
    Route::get('/terms-of-service', [PageController::class, 'termsOfService'])->name('terms-of-service');
};
Route::prefix('v1')->name('v1.')->middleware([\App\Http\Middleware\IdentifyStorefrontTenant::class])->group($storefrontRoutes);
Route::prefix('store/{store_slug}')->name('storefront.')->middleware([\App\Http\Middleware\IdentifyStorefrontTenant::class])->group($storefrontRoutes);

// Account Routes
Route::middleware([\App\Http\Middleware\IdentifyStorefrontTenant::class, 'auth'])->group(function () {
    Route::get('/account', [App\Http\Controllers\AccountController::class, 'index'])->name('account.index');
    Route::get('/account/profile', [App\Http\Controllers\AccountController::class, 'profile'])->name('account.profile');
    Route::post('/account/address', [App\Http\Controllers\AccountController::class, 'updateAddress'])->name('account.address.update');
    Route::get('/account/orders', [App\Http\Controllers\AccountController::class, 'orders'])->name('account.orders');
    Route::get('/account/reorder', [App\Http\Controllers\AccountController::class, 'reorder'])->name('account.reorder');
    Route::post('/account/orders/reorder/{order}', [App\Http\Controllers\CartController::class, 'reorder'])->name('account.orders.reorder');
});

// User Auth Routes
Route::post('/register', [App\Http\Controllers\AuthController::class, 'register'])->middleware(\App\Http\Middleware\IdentifyStorefrontTenant::class)->name('register');
Route::post('/login', [App\Http\Controllers\AuthController::class, 'login'])->middleware('throttle:5,1')->middleware(\App\Http\Middleware\IdentifyStorefrontTenant::class)->name('login.submit');
Route::post('/logout', [App\Http\Controllers\AuthController::class, 'logout'])->name('logout');
// Google Auth
Route::get('auth/google', [App\Http\Controllers\AuthController::class, 'redirectToGoogle'])->name('google.login');
Route::get('auth/google/callback', [App\Http\Controllers\AuthController::class, 'handleGoogleCallback']);

// Centralized Admin Login Routes

Route::post('/billing/razorpay/webhook', App\Http\Controllers\BillingWebhookController::class)->middleware('throttle:120,1')->name('billing.webhook');

// Super Admin Routes
Route::prefix('superadmin')->name('super_admin.')->group(function () {
    // Guest Routes
    Route::get('/login', [App\Http\Controllers\SuperAdmin\AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [App\Http\Controllers\SuperAdmin\AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.submit');
    Route::post('/logout', [App\Http\Controllers\SuperAdmin\AuthController::class, 'logout'])->name('logout');

    // Protected Routes
    Route::middleware([\App\Http\Middleware\SuperAdminMiddleware::class])->group(function () {
        Route::get('/', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'index'])->name('dashboard');
        Route::get('/payments', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'payments'])->name('payments');
        Route::get('/subscriptions', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'subscriptions'])->name('subscriptions');
        Route::patch('/tenants/{id}/freeze', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'freezeTenant'])->name('tenants.freeze');
        Route::delete('/tenants/{id}', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'deleteTenant'])->name('tenants.delete');
        Route::patch('/tenants/{id}/trial', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'updateTrial'])->middleware('throttle:20,1')->name('tenants.trial.update');
        Route::patch('/tenants/{id}/plan', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'updatePlan'])->middleware('throttle:20,1')->name('tenants.plan.update');
        Route::get('/tenants', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'tenants'])->name('tenants');
        Route::post('/tenants/{id}/billing/refresh', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'refreshBilling'])->middleware('throttle:10,1')->name('tenants.billing.refresh');
        Route::get('/tenants/{id}', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'showTenant'])->name('tenants.show');
        Route::get('/create-tenant', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'createTenant'])->name('create_tenant');
        Route::post('/create-tenant', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'storeTenant'])->name('store_tenant');
        Route::get('/orders', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'orders'])->name('orders');
        Route::get('/customers', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'customers'])->name('customers');
        Route::patch('/themes/{theme}/availability', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'updateThemeAvailability'])->name('themes.availability');
        Route::get('/themes', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'themes'])->name('themes');
        Route::get('/plans', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'plans'])->name('plans');
        Route::get('/status', [App\Http\Controllers\SuperAdmin\DashboardController::class, 'status'])->name('status');
        Route::get('/landing-analytics', [App\Http\Controllers\SuperAdmin\LandingAnalyticsController::class, 'index'])->name('landing_analytics');
        Route::get('/landing-analytics/sessions/{session}', [App\Http\Controllers\SuperAdmin\LandingAnalyticsController::class, 'showSession'])->name('landing_analytics.session');
        Route::post('/landing-analytics/prune', [App\Http\Controllers\SuperAdmin\LandingAnalyticsController::class, 'prune'])->name('landing_analytics.prune');

        // Global Product Images — specific routes MUST come before {id} wildcard
        Route::get('/global-images', [App\Http\Controllers\SuperAdmin\GlobalImageController::class, 'index'])->name('global_images');
        Route::post('/global-images', [App\Http\Controllers\SuperAdmin\GlobalImageController::class, 'store'])->name('global_images.store');
        Route::post('/global-images/csv-import', [App\Http\Controllers\SuperAdmin\GlobalImageController::class, 'csvImport'])->name('global_images.csv_import');
        Route::get('/global-images/sample-csv', [App\Http\Controllers\SuperAdmin\GlobalImageController::class, 'downloadSampleCsv'])->name('global_images.sample_csv');
        Route::post('/global-images/fetch-from-api', [App\Http\Controllers\SuperAdmin\GlobalImageController::class, 'fetchFromOpenFoodFacts'])->name('global_images.fetch_api');
        Route::delete('/global-images/clear-all', [App\Http\Controllers\SuperAdmin\GlobalImageController::class, 'clearAll'])->name('global_images.clear_all');
        Route::delete('/global-images/{id}', [App\Http\Controllers\SuperAdmin\GlobalImageController::class, 'destroy'])->name('global_images.destroy');
    });
});

// Centralized Admin Login Routes
Route::get('/admin/login', [App\Http\Controllers\Admin\AuthController::class, 'showCommonLogin'])->name('admin.common.login');
Route::post('/admin/login', [App\Http\Controllers\Admin\AuthController::class, 'commonLogin'])->middleware('throttle:5,1')->name('admin.common.login.submit');

// Password Reset Routes (OTP-based)
Route::get('/forgot-password', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'showEmailForm'])->name('password.request');
Route::post('/forgot-password', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'sendOtp'])->middleware('throttle:5,1')->name('password.email');
Route::get('/forgot-password/verify', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'showOtpForm'])->name('password.otp');
Route::post('/forgot-password/verify', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'verifyOtp'])->middleware('throttle:5,1')->name('password.otp.verify');
Route::get('/forgot-password/reset', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'showResetForm'])->name('password.reset.form');
Route::post('/forgot-password/reset', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'resetPassword'])->middleware('throttle:5,1')->name('password.update');

// Storefront Customer Auth Routes
Route::post('/customer/login', [App\Http\Controllers\CustomerAuthController::class, 'login'])->middleware('throttle:5,1')->middleware(\App\Http\Middleware\IdentifyStorefrontTenant::class)->name('customer.login');
Route::post('/customer/register', [App\Http\Controllers\CustomerAuthController::class, 'register'])->middleware(\App\Http\Middleware\IdentifyStorefrontTenant::class)->name('customer.register');
Route::post('/customer/logout', [App\Http\Controllers\CustomerAuthController::class, 'logout'])->name('customer.logout');

// Admin Authentication Routes
Route::prefix('{tenant}')->name('admin.')->middleware(['identify_tenant'])->group(function () {
    Route::get('/login', [App\Http\Controllers\Admin\AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [App\Http\Controllers\Admin\AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.submit');
    Route::post('/logout', [App\Http\Controllers\Admin\AuthController::class, 'logout'])->name('logout');
});

// Fallback for auth middleware if 'login' route is missing
Route::get('/login', function () {
    return redirect()->route('admin.common.login');
})->name('login');

// Protected Admin Panel Routes
Route::prefix('{tenant}/admin')->name('admin.')->middleware(['identify_tenant', 'auth', 'tenant_role:admin', \App\Http\Middleware\EnforceSubscription::class])->group(function () {
    Route::get('/settings', [App\Http\Controllers\Admin\SettingsOverviewController::class, 'index'])->name('settings.index');
    Route::get('/', [App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/notifications', [App\Http\Controllers\Admin\OrderNotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [App\Http\Controllers\Admin\OrderNotificationController::class, 'feed'])->middleware('throttle:60,1')->name('notifications.feed');
    Route::post('/notifications/read-all', [App\Http\Controllers\Admin\OrderNotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [App\Http\Controllers\Admin\OrderNotificationController::class, 'read'])->whereNumber('id')->name('notifications.read');
    Route::get('/notifications/{id}/open', [App\Http\Controllers\Admin\OrderNotificationController::class, 'open'])->whereNumber('id')->name('notifications.open');
    Route::post('/notifications/subscribe', [App\Http\Controllers\Admin\OrderNotificationController::class, 'subscribe'])->middleware('throttle:10,1')->name('notifications.subscribe');
    Route::post('/notifications/device-status', [App\Http\Controllers\Admin\OrderNotificationController::class, 'deviceStatus'])->name('notifications.device-status');
    Route::post('/notifications/unsubscribe', [App\Http\Controllers\Admin\OrderNotificationController::class, 'unsubscribe'])->name('notifications.unsubscribe');
    Route::delete('/notifications/devices/{id}', [App\Http\Controllers\Admin\OrderNotificationController::class, 'removeDevice'])->whereNumber('id')->name('notifications.device.remove');
    Route::get('/orders', [App\Http\Controllers\Admin\OrderController::class, 'index'])->name('orders');
    Route::get('/orders/export', [App\Http\Controllers\Admin\OrderController::class, 'export'])->name('orders.export');
    Route::get('/orders/create', [App\Http\Controllers\Admin\OrderController::class, 'create'])->name('orders.create');
    Route::post('/orders', [App\Http\Controllers\Admin\OrderController::class, 'store'])->name('orders.store');
    Route::get('/orders/{id}', [App\Http\Controllers\Admin\OrderController::class, 'show'])->name('orders.show');
    Route::get('/orders/{id}/print', [App\Http\Controllers\Admin\OrderController::class, 'print'])->name('orders.print');
    Route::post('/orders/{id}/mark-paid', [App\Http\Controllers\Admin\OrderController::class, 'markPaid'])->name('orders.mark-paid');
    Route::post('/orders/{id}/update-status', [App\Http\Controllers\Admin\OrderController::class, 'updateStatus'])->name('orders.update-status');
    Route::post('/orders/{id}/assign-delivery', [App\Http\Controllers\Admin\OrderController::class, 'assignDelivery'])->name('orders.assign-delivery');

    Route::get('/pos-billing', [App\Http\Controllers\Admin\PosBillingController::class, 'index'])->name('pos-billing');
    Route::post('/pos-billing', [App\Http\Controllers\Admin\PosBillingController::class, 'store'])->name('pos-billing.store');
    Route::post('/pos-billing/tax-settings', [App\Http\Controllers\Admin\PosBillingController::class, 'updateTaxSettings'])->name('pos-billing.tax-settings');

    Route::get('/collections', [App\Http\Controllers\Admin\CollectionController::class, 'index'])->name('collections');
    Route::get('/collections/create', [App\Http\Controllers\Admin\CollectionController::class, 'create'])->name('collections.create');
    Route::post('/collections', [App\Http\Controllers\Admin\CollectionController::class, 'store'])->name('collections.store');
    Route::get('/collections/{id}', [App\Http\Controllers\Admin\CollectionController::class, 'show'])->name('collections.show');
    Route::get('/collections/{id}/edit', [App\Http\Controllers\Admin\CollectionController::class, 'edit'])->name('collections.edit');
    Route::put('/collections/{id}', [App\Http\Controllers\Admin\CollectionController::class, 'update'])->name('collections.update');
    Route::delete('/collections/{id}', [App\Http\Controllers\Admin\CollectionController::class, 'destroy'])->name('collections.destroy');

    Route::get('/bundles', [App\Http\Controllers\Admin\BundleController::class, 'index'])->name('bundles');
    Route::get('/bundles/create', [App\Http\Controllers\Admin\BundleController::class, 'create'])->name('bundles.create');
    Route::get('/bundles/pool/create', [App\Http\Controllers\Admin\BundleController::class, 'createPool'])->name('bundles.pool.create');
    Route::post('/bundles', [App\Http\Controllers\Admin\BundleController::class, 'store'])->name('bundles.store');
    Route::post('/bundles/pack-of', [App\Http\Controllers\Admin\BundleController::class, 'storePackOf'])->name('bundles.pack-of');
    Route::post('/bundles/pool', [App\Http\Controllers\Admin\BundleController::class, 'storePool'])->name('bundles.pool');
    Route::get('/bundles/{id}/edit', [App\Http\Controllers\Admin\BundleController::class, 'edit'])->name('bundles.edit');
    Route::put('/bundles/{id}', [App\Http\Controllers\Admin\BundleController::class, 'update'])->name('bundles.update');
    Route::delete('/bundles/{id}', [App\Http\Controllers\Admin\BundleController::class, 'destroy'])->name('bundles.destroy');

    Route::get('/products/{id}/variants', [App\Http\Controllers\Admin\ProductController::class, 'getVariants'])->name('products.variants');

    Route::get('/attributes', [App\Http\Controllers\Admin\AttributeController::class, 'index'])->name('attributes');
    Route::post('/attributes', [App\Http\Controllers\Admin\AttributeController::class, 'store'])->name('attributes.store');
    Route::put('/attributes/{id}', [App\Http\Controllers\Admin\AttributeController::class, 'update'])->name('attributes.update');
    Route::delete('/attributes/{id}', [App\Http\Controllers\Admin\AttributeController::class, 'destroy'])->name('attributes.destroy');

    Route::get('/products', [App\Http\Controllers\Admin\ProductController::class, 'index'])->name('products');
    Route::get('/products/sample', [App\Http\Controllers\Admin\ProductController::class, 'downloadSample'])->name('products.sample');
    Route::post('/products/import', [App\Http\Controllers\Admin\ProductController::class, 'import'])->name('products.import');
    Route::get('/products/live-export', [App\Http\Controllers\Admin\ProductController::class, 'liveExport'])->name('products.live-export');
    Route::post('/products/live-import', [App\Http\Controllers\Admin\ProductController::class, 'liveImport'])->name('products.live-import');
    Route::get('/products/create', [App\Http\Controllers\Admin\ProductController::class, 'create'])->name('products.create');
    Route::post('/products', [App\Http\Controllers\Admin\ProductController::class, 'store'])->name('products.store');
    Route::get('/products/{id}/edit', [App\Http\Controllers\Admin\ProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{id}', [App\Http\Controllers\Admin\ProductController::class, 'update'])->name('products.update');
    Route::delete('/products/{id}', [App\Http\Controllers\Admin\ProductController::class, 'destroy'])->name('products.destroy');

    Route::post('/products/dartpos-sync', fn () => abort(503, 'DartPOS synchronization is not available.'))->name('dartpos.sync');

    Route::get('/reviews', [App\Http\Controllers\Admin\ReviewController::class, 'index'])->name('reviews');
    Route::post('/reviews', [App\Http\Controllers\Admin\ReviewController::class, 'store'])->name('reviews.store');
    Route::put('/reviews/{id}', [App\Http\Controllers\Admin\ReviewController::class, 'update'])->name('reviews.update');
    Route::put('/reviews/{id}/status', [App\Http\Controllers\Admin\ReviewController::class, 'updateStatus'])->name('reviews.status');
    Route::delete('/reviews/{id}', [App\Http\Controllers\Admin\ReviewController::class, 'destroy'])->name('reviews.destroy');

    Route::view('/blog', 'admin.blog.index')->name('blog');
    Route::view('/blog/create', 'admin.blog.create')->name('blog.create');
    Route::get('/blog/{id}/edit', function ($id) {
        return view('admin.blog.edit', ['id' => $id]);
    })->name('blog.edit');

    Route::get('/customers', [App\Http\Controllers\Admin\CustomerController::class, 'index'])->name('customers');
    Route::get('/customers/export', [App\Http\Controllers\Admin\CustomerController::class, 'export'])->name('customers.export');
    Route::view('/customers/create', 'admin.customers.create')->name('customers.create');
    Route::get('/customers/{id}', [App\Http\Controllers\Admin\CustomerController::class, 'show'])->name('customers.show');

    Route::get('/billing', [App\Http\Controllers\Admin\BillingController::class, 'index'])->name('billing');
    Route::get('/billing/status', [App\Http\Controllers\Admin\BillingController::class, 'status'])->middleware('throttle:60,1')->name('billing.status');
    Route::post('/billing/subscribe', [App\Http\Controllers\Admin\BillingController::class, 'subscribe'])->middleware('throttle:10,1')->name('billing.subscribe');
    Route::post('/billing/verify', [App\Http\Controllers\Admin\BillingController::class, 'verify'])->middleware('throttle:20,1')->name('billing.verify');
    Route::post('/billing/refresh', [App\Http\Controllers\Admin\BillingController::class, 'refresh'])->middleware('throttle:10,1')->name('billing.refresh');
    Route::post('/billing/cancel', [App\Http\Controllers\Admin\BillingController::class, 'cancel'])->middleware('throttle:5,1')->name('billing.cancel');
    Route::get('/billing/receipts/{payment}', [App\Http\Controllers\Admin\BillingController::class, 'receipt'])->name('billing.receipt');

    Route::get('/carts', [App\Http\Controllers\Admin\CartController::class, 'index'])->name('carts');
    Route::get('/analytics', [App\Http\Controllers\Admin\AnalyticsController::class, 'index'])->name('analytics');
    Route::get('/analytics/export', [App\Http\Controllers\Admin\AnalyticsController::class, 'export'])->name('analytics.export');
    Route::get('/analytics/{type}', [App\Http\Controllers\Admin\AnalyticsController::class, 'show'])->name('analytics.show');

    Route::get('/discounts', [App\Http\Controllers\Admin\DiscountController::class, 'index'])->name('discounts');
    Route::get('/discounts/create', [App\Http\Controllers\Admin\DiscountController::class, 'create'])->name('discounts.create');
    Route::post('/discounts', [App\Http\Controllers\Admin\DiscountController::class, 'store'])->name('discounts.store');
    Route::get('/discounts/{id}/edit', [App\Http\Controllers\Admin\DiscountController::class, 'edit'])->name('discounts.edit');
    Route::put('/discounts/{id}', [App\Http\Controllers\Admin\DiscountController::class, 'update'])->name('discounts.update');
    Route::delete('/discounts/{id}', [App\Http\Controllers\Admin\DiscountController::class, 'destroy'])->name('discounts.destroy');

    Route::post('/custom-prices', [App\Http\Controllers\Admin\CustomPriceController::class, 'store'])->name('custom-prices.store');
    Route::delete('/custom-prices/{id}', [App\Http\Controllers\Admin\CustomPriceController::class, 'destroy'])->name('custom-prices.destroy');
    Route::get('/custom-prices-excel/sample', [App\Http\Controllers\Admin\CustomPriceController::class, 'sampleExcel'])->name('custom-prices.sample-excel');
    Route::post('/custom-prices-excel/import', [App\Http\Controllers\Admin\CustomPriceController::class, 'importExcel'])->name('custom-prices.import-excel');

    // Group Custom Pricing routes
    Route::post('/customer-groups', [App\Http\Controllers\Admin\GroupPricingController::class, 'storeGroup'])->name('customer-groups.store');
    Route::post('/customer-groups/add-users', [App\Http\Controllers\Admin\GroupPricingController::class, 'addUsersToGroup'])->name('customer-groups.add-users');
    Route::delete('/customer-groups/{id}', [App\Http\Controllers\Admin\GroupPricingController::class, 'destroyGroup'])->name('customer-groups.destroy');
    Route::delete('/customer-groups/{groupId}/remove-user/{userId}', [App\Http\Controllers\Admin\GroupPricingController::class, 'removeUserFromGroup'])->name('customer-groups.remove-user');

    Route::post('/group-custom-prices', [App\Http\Controllers\Admin\GroupPricingController::class, 'storeGroupPrice'])->name('group-custom-prices.store');
    Route::delete('/group-custom-prices/{id}', [App\Http\Controllers\Admin\GroupPricingController::class, 'destroyGroupPrice'])->name('group-custom-prices.destroy');

    Route::get('/settings/slider', [App\Http\Controllers\Admin\SliderController::class, 'index'])->name('settings.slider');
    Route::get('/settings/slider/create', [App\Http\Controllers\Admin\SliderController::class, 'create'])->name('settings.slider.create');
    Route::post('/settings/slider', [App\Http\Controllers\Admin\SliderController::class, 'store'])->name('settings.slider.store');
    Route::post('/settings/slider/reorder', [App\Http\Controllers\Admin\SliderController::class, 'reorder'])->name('settings.slider.reorder');
    Route::patch('/settings/slider/{id}/status', [App\Http\Controllers\Admin\SliderController::class, 'updateStatus'])->name('settings.slider.status');
    Route::delete('/settings/slider/{id}', [App\Http\Controllers\Admin\SliderController::class, 'destroy'])->name('settings.slider.destroy');

    // Instagram Reels
    Route::get('/settings/reels', [App\Http\Controllers\Admin\ReelController::class, 'index'])->name('settings.reels');
    Route::get('/settings/reels/create', [App\Http\Controllers\Admin\ReelController::class, 'create'])->name('settings.reels.create');
    Route::post('/settings/reels', [App\Http\Controllers\Admin\ReelController::class, 'store'])->name('settings.reels.store');
    Route::get('/settings/reels/{id}/edit', [App\Http\Controllers\Admin\ReelController::class, 'edit'])->name('settings.reels.edit');
    Route::put('/settings/reels/{id}', [App\Http\Controllers\Admin\ReelController::class, 'update'])->name('settings.reels.update');
    Route::post('/settings/reels/reorder', [App\Http\Controllers\Admin\ReelController::class, 'reorder'])->name('settings.reels.reorder');
    Route::delete('/settings/reels/{id}', [App\Http\Controllers\Admin\ReelController::class, 'destroy'])->name('settings.reels.destroy');

    Route::get('/settings/home-products', [App\Http\Controllers\Admin\HomeProductController::class, 'index'])->name('settings.home-products');
    Route::post('/settings/home-products', [App\Http\Controllers\Admin\HomeProductController::class, 'store'])->name('settings.home-products.store');
    Route::post('/settings/home-products/reorder', [App\Http\Controllers\Admin\HomeProductController::class, 'reorder'])->name('settings.home-products.reorder');
    Route::delete('/settings/home-products/{id}', [App\Http\Controllers\Admin\HomeProductController::class, 'destroy'])->name('settings.home-products.destroy');

    Route::view('/settings/managers', 'admin.settings.managers.index')->name('settings.managers');
    Route::view('/settings/managers/create', 'admin.settings.managers.create')->name('settings.managers.create');

    // Delivery Staff Management
    Route::get('/settings/delivery-staff', [App\Http\Controllers\Admin\DeliveryStaffController::class, 'index'])->name('delivery-staff.index');
    Route::get('/settings/delivery-staff/create', [App\Http\Controllers\Admin\DeliveryStaffController::class, 'create'])->name('delivery-staff.create');
    Route::post('/settings/delivery-staff', [App\Http\Controllers\Admin\DeliveryStaffController::class, 'store'])->name('delivery-staff.store');
    Route::get('/settings/delivery-staff/{id}/edit', [App\Http\Controllers\Admin\DeliveryStaffController::class, 'edit'])->name('delivery-staff.edit');
    Route::put('/settings/delivery-staff/{id}', [App\Http\Controllers\Admin\DeliveryStaffController::class, 'update'])->name('delivery-staff.update');
    Route::delete('/settings/delivery-staff/{id}', [App\Http\Controllers\Admin\DeliveryStaffController::class, 'destroy'])->name('delivery-staff.destroy');

    Route::post('/settings/delivery-partners/{id}/default', [App\Http\Controllers\Admin\DeliveryPartnerController::class, 'setDefault'])->name('settings.delivery-partners.default');

    Route::resource('/settings/delivery-partners', App\Http\Controllers\Admin\DeliveryPartnerController::class, [
        'names' => 'settings.delivery-partners',
    ])->except(['show', 'create', 'edit']);

    Route::post('/settings/theme/colors', [App\Http\Controllers\Admin\ThemeSettingsController::class, 'updateColors'])->name('settings.theme.colors');
    Route::get('/settings/theme', [App\Http\Controllers\Admin\ThemeSettingsController::class, 'index'])->name('settings.theme');
    Route::post('/settings/theme', [App\Http\Controllers\Admin\ThemeSettingsController::class, 'update'])->name('settings.theme.update');

    Route::get('/settings/videos', fn () => redirect()->route('admin.settings.reels'))->name('settings.videos');
    Route::post('/settings/videos', fn () => abort(410, 'Video settings have been retired. Manage Instagram Reels instead.'))->name('settings.videos.update');

    Route::get('/settings/domain', [App\Http\Controllers\Admin\SettingController::class, 'domainIndex'])->name('settings.domain');
    Route::post('/settings/domain', [App\Http\Controllers\Admin\SettingController::class, 'domainUpdate'])->name('settings.domain.update');

    Route::get('/settings/payment', [App\Http\Controllers\Admin\SettingController::class, 'paymentIndex'])->name('settings.payment');
    Route::post('/settings/payment/review/{checkout}', [App\Http\Controllers\Admin\SettingController::class, 'retryCustomerPayment'])->whereUuid('checkout')->name('settings.payment.retry');
    Route::post('/settings/payment', [App\Http\Controllers\Admin\SettingController::class, 'paymentUpdate'])->name('settings.payment.update');

    Route::get('/settings/integrations', [App\Http\Controllers\Admin\IntegrationSettingsController::class, 'index'])->name('settings.integrations');
    Route::post('/settings/integrations', [App\Http\Controllers\Admin\IntegrationSettingsController::class, 'update'])->name('settings.integrations.update');
    Route::post('/settings/integrations/domain/challenge', [App\Http\Controllers\Admin\IntegrationSettingsController::class, 'challenge'])->middleware('throttle:5,1')->name('settings.integrations.domain.challenge');
    Route::post('/settings/integrations/domain/verify', [App\Http\Controllers\Admin\IntegrationSettingsController::class, 'verify'])->middleware('throttle:5,1')->name('settings.integrations.domain.verify');

    Route::get('/settings/seo', [App\Http\Controllers\Admin\SeoSettingsController::class, 'index'])->name('settings.seo');
    Route::post('/settings/seo', [App\Http\Controllers\Admin\SeoSettingsController::class, 'update'])->name('settings.seo.update');

    Route::get('/settings/storefront', [App\Http\Controllers\Admin\SettingController::class, 'storefrontIndex'])->name('settings.storefront');
    Route::post('/settings/storefront', [App\Http\Controllers\Admin\SettingController::class, 'storefrontUpdate'])->name('settings.storefront.update');
    Route::get('/settings/checkout-fields', [App\Http\Controllers\Admin\SettingController::class, 'checkoutFields'])->name('settings.checkout-fields');
    Route::post('/settings/checkout-fields', [App\Http\Controllers\Admin\SettingController::class, 'checkoutFieldsUpdate'])->name('settings.checkout-fields.update');

    Route::post('/settings/maintenance', [App\Http\Controllers\Admin\SettingController::class, 'updateMaintenance'])->name('settings.maintenance.update');
    Route::post('/settings/request-deletion', [App\Http\Controllers\Admin\SettingController::class, 'requestAccountDeletion'])->name('settings.request-deletion');
    Route::post('/settings/delete-site', [App\Http\Controllers\Admin\SettingController::class, 'deleteSite'])->name('settings.delete-site');
});

// Protected Delivery Boy Routes
Route::prefix('{tenant}/delivery')->name('delivery.')->middleware(['identify_tenant', 'auth', 'tenant_role:delivery_boy'])->group(function () {
    Route::get('/', [App\Http\Controllers\DeliveryBoy\DeliveryController::class, 'dashboard'])->name('dashboard');
    Route::get('/orders/{id}', [App\Http\Controllers\DeliveryBoy\DeliveryController::class, 'showOrder'])->name('orders.show');
    Route::post('/orders/{id}/status', [App\Http\Controllers\DeliveryBoy\DeliveryController::class, 'updateStatus'])->name('orders.update-status');
});

// v2 Velvet Theme Routes
Route::prefix('v2')->name('velvet.')->middleware([\App\Http\Middleware\IdentifyStorefrontTenant::class])->group(function () {
    Route::get('/', [PageController::class, 'home'])->name('home');

    Route::get('/all-products', [App\Http\Controllers\PageController::class, 'allProducts'])->name('all-products');

    Route::get('/collection/{slug}', function (Illuminate\Http\Request $request, $slug) {
        $request->query->set('slug', $slug);

        return app(PageController::class)->collection($request);
    })->name('collection');

    Route::get('/combos', [App\Http\Controllers\PageController::class, 'combos'])->name('combos');
    Route::get('/combo', [App\Http\Controllers\PageController::class, 'combo'])->name('combo');

    Route::get('/product/{id}', [PageController::class, 'velvetProduct'])->name('product');

    Route::get('/about', [App\Http\Controllers\PageController::class, 'about'])->name('about');
    Route::get('/contact', [App\Http\Controllers\PageController::class, 'contact'])->name('contact');
    Route::post('/wishlist/toggle', [App\Http\Controllers\WishlistController::class, 'toggle'])->name('wishlist.toggle');
    Route::get('/wishlist', [App\Http\Controllers\WishlistController::class, 'index'])->name('wishlist');
    Route::get('/shipping-policy', [App\Http\Controllers\PageController::class, 'shippingPolicy'])->name('shipping-policy');
    Route::get('/return-policy', [App\Http\Controllers\PageController::class, 'returnPolicy'])->name('return-policy');
    Route::get('/terms-of-service', [App\Http\Controllers\PageController::class, 'termsOfService'])->name('terms-of-service');
});

// v3 Backup Theme Routes
Route::prefix('v3')->name('v3.')->middleware([\App\Http\Middleware\IdentifyStorefrontTenant::class])->group(function () {
    Route::get('/', [PageController::class, 'v3Home'])->name('home');
    Route::get('/collections', [PageController::class, 'v3Collection'])->name('collection');
    Route::get('/all-products', [PageController::class, 'v3AllProducts'])->name('all-products');
    Route::get('/combos', [PageController::class, 'v3Combos'])->name('combos');
    Route::get('/combo', [PageController::class, 'v3Combo'])->name('combo');
    Route::get('/product', [PageController::class, 'v3Product'])->name('product');
    // Cart drawer is used instead of a separate cart page for v3
    // Route::get('/cart', [App\Http\Controllers\CartController::class, 'v3Index'])->name('cart');
    Route::get('/checkout', [PageController::class, 'v3Checkout'])->name('checkout');
    Route::post('/wishlist/toggle', [App\Http\Controllers\WishlistController::class, 'toggle'])->name('wishlist.toggle');
    Route::get('/wishlist', [App\Http\Controllers\WishlistController::class, 'index'])->name('wishlist');
    Route::get('/about', [PageController::class, 'about'])->name('about');
    Route::get('/contact', [PageController::class, 'contact'])->name('contact');
    Route::get('/shipping-policy', [PageController::class, 'shippingPolicy'])->name('shipping-policy');
    Route::get('/return-policy', [PageController::class, 'returnPolicy'])->name('return-policy');
    Route::get('/terms-of-service', [PageController::class, 'termsOfService'])->name('terms-of-service');
});

// v4 Ajmal Theme Routes
Route::prefix('v4')->name('v4.')->middleware([\App\Http\Middleware\IdentifyStorefrontTenant::class])->group(function () {
    Route::get('/', [PageController::class, 'ajmalHome'])->name('home');
    Route::get('/collections', [PageController::class, 'ajmalCollection'])->name('collection');
    Route::get('/all-products', [PageController::class, 'ajmalAllProducts'])->name('all-products');
    Route::get('/product', [PageController::class, 'ajmalProduct'])->name('product');
    Route::get('/combos', [PageController::class, 'ajmalCombos'])->name('combos');
    Route::get('/combo', [PageController::class, 'ajmalCombo'])->name('combo');
    Route::get('/cart', [App\Http\Controllers\CartController::class, 'ajmalCart'])->name('cart');
    Route::get('/checkout', [PageController::class, 'ajmalCheckout'])->name('checkout');
});

// v5 Afnan Theme Routes
Route::prefix('v5')->name('v5.')->middleware([\App\Http\Middleware\IdentifyStorefrontTenant::class])->group(function () {
    Route::get('/', [PageController::class, 'afnanHome'])->name('home');
    Route::get('/collections', [PageController::class, 'afnanCollection'])->name('collection');
    Route::get('/all-products', [PageController::class, 'afnanAllProducts'])->name('all-products');
    Route::get('/product', [PageController::class, 'afnanProduct'])->name('product');
    Route::get('/combos', [PageController::class, 'afnanCombos'])->name('combos');
    Route::get('/combo', [PageController::class, 'afnanCombo'])->name('combo');
    Route::get('/cart', [App\Http\Controllers\CartController::class, 'afnanCart'])->name('cart');
    Route::get('/checkout', [PageController::class, 'afnanCheckout'])->name('checkout');
});

// Storefront Routes

// SaaS Onboarding Routes
Route::prefix('saas')->group(function () {
    Route::post('/register', [App\Http\Controllers\SaaS\RegisterController::class, 'register'])->middleware('throttle:5,1')->name('saas.register');
    Route::get('/verify/{id}/{token}', [App\Http\Controllers\SaaS\RegisterController::class, 'verify'])->middleware(['signed:relative', 'throttle:10,1'])->name('saas.verify');
    Route::post('/verification/resend', [App\Http\Controllers\SaaS\RegisterController::class, 'resend'])->middleware('throttle:3,1')->name('saas.verification.resend');
});
