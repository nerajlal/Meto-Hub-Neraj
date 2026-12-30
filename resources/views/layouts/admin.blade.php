<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>{{ $currentTenant->name ?? 'VESPR' }} Admin - @yield('title', 'Dashboard')</title>
    <link rel="icon" href="{{ isset($currentTenant) && $currentTenant->favicon ? Storage::url($currentTenant->favicon) : 'data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>S</text></svg>' }}">
    @if(isset($currentTenant))
    <link rel="manifest" href="{{ url('/merchant-manifest/'.$currentTenant->id.'.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('merchant-icon-192.png') }}">
    <meta name="theme-color" content="#7c3aed">
    @endif
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts: Inter for Shopify-like look -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { 
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; 
            background-color: var(--sf-bg); 
            color: var(--sf-text);
            -webkit-font-smoothing: antialiased;
        }
        
        body, h1, h2, h3, h4, h5, h6, p, span, a, input, button, select, textarea, td, th {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
        }
        
        /* MetoHub style variables */
        :root {
            --sf-bg: #f5f3ff; /* Extremely light, subtle purple tint to match the brand */
            --sf-sidebar-bg: var(--bs-primary); 
            --sf-card-bg: #ffffff;
            --sf-border: #e1e3e5;
            --sf-text: #202223;
            --sf-text-secondary: #6d7175;
            --sf-accent: #8b5cf6; /* Soft Lavender Purple */
            --sf-accent-hover: #7c3aed;
            --sf-btn-dark: #1a1a1a;
        }

        .shopify-green { color: var(--sf-accent); }
        .bg-shopify-green { background-color: var(--sf-accent); }
        .bg-shopify-green:hover { background-color: var(--sf-accent-hover); }

        /* Override Bootstrap Primary colors to use MetoHub Soft Purple */
        :root {
            --bs-primary: #8B5CF6;
            --bs-primary-rgb: 139, 92, 246;
            --bs-link-color: #8B5CF6;
            --bs-link-hover-color: #7C3AED;
        }

        .btn-primary, .btn-dark {
            --bs-btn-bg: var(--bs-primary);
            --bs-btn-border-color: var(--bs-primary);
            --bs-btn-hover-bg: #7C3AED;
            --bs-btn-hover-border-color: #7C3AED;
            --bs-btn-active-bg: #6D28D9;
            --bs-btn-active-border-color: #6D28D9;
            --bs-btn-disabled-bg: #C4B5FD;
            --bs-btn-disabled-border-color: #C4B5FD;
            color: #fff !important;
        }

        .bg-dark {
            background-color: var(--bs-primary) !important;
        }

        /* Make all table headers primary color */
        table thead th {
            color: var(--bs-primary) !important;
        }

        .btn-primary:hover, .btn-primary:active {
            color: #fff !important;
        }

        .text-primary {
            color: var(--bs-primary) !important;
        }
        
        /* Flat clean cards */
        .card { 
            background-color: var(--sf-card-bg);
            border: 1px solid var(--sf-border) !important;
            border-radius: 8px !important;
            box-shadow: none !important;
        }

        .card-header {
            background-color: transparent !important;
            border-bottom: 1px solid var(--sf-border) !important;
        }
        
        /* Layout overrides for Bootstrap to match previous layout */
        .wrapper { display: flex; height: calc(100vh - 48px); overflow: hidden; }
        .sidebar { 
            width: 240px; 
            flex-shrink: 0; 
            overflow-y: auto; 
            background-color: var(--sf-sidebar-bg) !important; 
            border-right: none !important; 
        }
        .main-content { flex: 1; display: flex; flex-direction: column; min-width: 0; }
        .content-scroll { flex: 1; overflow-y: auto; padding: 2rem 0; }
        
        .content-scroll .container-fluid {
            max-width: 1060px !important;
            margin: 0 auto !important;
            padding: 0 1rem !important;
        }
        @media (min-width: 768px) {
            .content-scroll .container-fluid {
                padding: 0 2rem !important;
            }
        }
        
        /* Custom scrollbar for sidebar */
        .sidebar::-webkit-scrollbar {
            width: 6px;
        }
        .sidebar::-webkit-scrollbar-thumb {
            background-color: rgba(0,0,0,0.1);
            border-radius: 3px;
        }

        @media (max-width: 767.98px) {
            .sidebar {
                position: fixed;
                top: 0;
                left: 0;
                height: 100vh;
                z-index: 1050;
                width: 240px;
                box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            }
            .content-scroll {
                padding-bottom: calc(5.5rem + env(safe-area-inset-bottom, 0px));
            }
        }

        /* Sidebar Item MetoHub Redesign */
        .sidebar-item {
            margin: 2px 8px !important;
            padding: 8px 12px !important;
            font-size: 13px !important;
            font-weight: 500 !important;
            color: rgba(255, 255, 255, 0.7) !important;
            border-left: none !important;
            transition: background-color 0.15s ease, color 0.15s ease;
            border-radius: 6px !important;
            display: flex;
            align-items: center;
            text-decoration: none;
        }

        .sidebar-item i {
            font-size: 16px !important;
            color: rgba(255, 255, 255, 0.5) !important;
            width: 20px;
            text-align: center;
            margin-right: 12px;
            transition: color 0.15s ease;
        }

        .sidebar-item:hover {
            background-color: rgba(255, 255, 255, 0.1) !important;
            color: #ffffff !important;
        }

        .sidebar-item:hover i {
            color: #ffffff !important;
        }

        .sidebar-item.active {
            background-color: rgba(0, 0, 0, 0.2) !important;
            color: #ffffff !important;
            font-weight: 600 !important;
            box-shadow: none !important;
        }

        .sidebar-item.active i {
            color: #ffffff !important;
        }

        .sidebar-item .badge {
            background-color: rgba(0, 0, 0, 0.08) !important;
            color: #202223 !important;
            font-size: 11px !important;
            font-weight: 500 !important;
            padding: 2px 8px !important;
            border-radius: 10px !important;
        }

        .sidebar-heading {
            padding: 16px 20px 4px !important;
            font-size: 11px !important;
            font-weight: 600 !important;
            text-transform: uppercase !important;
            letter-spacing: 0.5px !important;
            color: rgba(255, 255, 255, 0.6) !important;
        }
    </style>
    @yield('styles')
</head>
<body class="text-secondary">

    <!-- Top Bar (Full Width) -->
    @include('admin.partials.header')

    <div class="wrapper">
        <!-- Sidebar -->
        @include('admin.partials.sidebar')

        <!-- Main Content -->
        <div class="main-content">
            <!-- Scrollable Content -->
            <main class="content-scroll">
                <div class="container-fluid max-w-xxl p-0">
                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i>{{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif
                    @if($errors->any())
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-circle me-2"></i>
                            <ul class="mb-0 ps-3">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @if(!($billingOnly ?? false) && auth()->user()?->type === 'admin' && request()->routeIs('admin.settings.*', 'admin.delivery-staff.*', 'admin.billing*', 'admin.notifications.*') && !request()->routeIs('admin.settings.index'))
                        <nav aria-label="Settings navigation" class="mb-3 px-2"><a href="{{ route('admin.settings.index') }}" class="small text-decoration-none fw-medium">← Settings overview</a></nav>
                    @endif
                    @if(isset($currentTenant) && in_array(auth()->user()?->type, ['admin', 'super_admin'], true))
                        @php
                            $customerPaymentReviewCount = \App\Models\CustomerPayment::where('tenant_id', $currentTenant->id)->whereIn('status', ['captured', 'review'])->count();
                        @endphp
                        @if($customerPaymentReviewCount)
                            <div class="alert alert-warning" role="alert">
                                {{ $customerPaymentReviewCount }} customer payment(s) need order review.
                                <a href="{{ route('admin.settings.payment', ['tenant' => $currentTenant->id]) }}">Review payments</a>. Do not ask these customers to pay again.
                            </div>
                        @endif
                    @endif
                    @yield('content')

                    <div class="mt-5 pt-4 border-top text-center small text-primary fw-medium">
                        @if(isset($currentTenant))
                            @php
                                $platformDomain = parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost();
                                if (in_array($platformDomain, ['localhost', '127.0.0.1'])) $platformDomain = 'metohub.cloud';
                                $displayDomain = $currentTenant->domain ?? (strtolower(str_replace(' ', '', $currentTenant->slug ?: $currentTenant->name)) . '.' . $platformDomain);
                            @endphp
                            @if($currentTenant->domain)
                                Developed by MetoHub. Running on <a href="http://{{ $displayDomain }}" target="_blank" class="text-decoration-none fw-bold text-primary">{{ $displayDomain }}</a>
                            @else
                                Developed by MetoHub
                            @endif
                        @else
                            Developed by MetoHub
                        @endif
                    </div>
                </div>
            </main>
        </div>
    </div>

    @include('admin.partials.mobile_nav')
    @if(request()->routeIs('admin.products*', 'admin.collections*', 'admin.bundles*'))
        @include('admin.partials.share_link_modal')
        @include('admin.partials.analytics_dropdown')
    @endif

    <!-- Bootstrap Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    @unless($billingOnly ?? false)
    @include('admin.notifications.runtime')
    @endunless
    @stack('scripts')
</body>
</html>
