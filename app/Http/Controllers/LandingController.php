<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class LandingController extends Controller
{
    public function homepage(?Request $request = null)
    {
        $request = $request ?? request();
        $profiles = config('demo_storefronts', []);
        $tenants = \App\Models\Tenant::whereIn('slug', array_keys($profiles))->get()->keyBy('slug');
        $demos = collect($profiles)->map(function ($profile, $slug) use ($tenants) {
            $tenant = $tenants->get($slug);
            return $tenant && isset(app(\App\Services\ThemeAvailability::class)->available()[app(\App\Services\StorefrontTheme::class)->normalize($tenant->theme)]) ? $profile + ['tenant' => $tenant] : null;
        })->filter();
        $landingConfig = [
            'signupThemes' => collect(app(\App\Services\ThemeAvailability::class)->available())->map(fn ($theme) => $theme['name'])->all(),
            'plans' => config('saas.plans'), 'trialDays' => config('saas.trial_days'),
            'register' => route('saas.register'), 'resend' => route('saas.verification.resend'),
            'analytics' => app(\App\Services\LandingAnalytics::class)->pageConfig($request),
        ];

        $reviews = collect(config('landing_reviews', []))->filter(function ($review) {
            return is_array($review) && (($review['approved'] ?? false) === true || ($review['sample'] ?? false) === true)
                && is_string($review['quote'] ?? null) && trim($review['quote']) !== ''
                && is_string($review['name'] ?? null) && trim($review['name']) !== '';
        });

        return view('landing.new-landing1', compact('demos', 'landingConfig', 'reviews'));
    }

    public function index()
    {
        return redirect()->route('landing', request()->query(), 301);
    }

    public function templates()
    {
        return redirect()->route('landing.themes', request()->query(), 301);
    }

    public function features()
    {
        return view('landing.features');
    }
    public function solutions()
    {
        return view('landing.solutions');
    }
    public function pricing()
    {
        return view('landing.pricing');
    }
    public function demos()
    {
        $profiles = config('demo_storefronts', []);
        $tenants = \App\Models\Tenant::whereIn('slug', array_keys($profiles))->get()->keyBy('slug');
        $demos = collect($profiles)->map(function ($profile, $slug) use ($tenants) {
            $tenant = $tenants->get($slug);
            return $tenant && isset(app(\App\Services\ThemeAvailability::class)->available()[app(\App\Services\StorefrontTheme::class)->normalize($tenant->theme)]) ? $profile + ['tenant' => $tenant] : null;
        })->filter();
        return view('landing.demos', compact('demos'));
    }

    public function themes()
    {
        $demos = \App\Models\Tenant::whereIn('slug', array_keys(config('demo_storefronts', [])))->orderBy('id')->get();
        $themes = collect(app(\App\Services\ThemeAvailability::class)->available())->map(function ($theme, $id) use ($demos) {
            $demo = $demos->firstWhere('theme', $id) ?? $demos->first();

            return $theme + ['preview_url' => $demo?->storefrontUrl(['preview' => 1, 'preview_theme' => $id])];
        });

        return view('landing.themes', compact('themes'));
    }
    public function analytics()
    {
        return view('landing.analytics');
    }
    public function contact()
    {
        return view('landing.contact');
    }
    public function about()
    {
        return view('landing.about');
    }
    public function privacy()
    {
        return view('landing.privacy');
    }
    public function terms()
    {
        return view('landing.terms');
    }
    
    public function refund()
    {
        return view('landing.refund');
    }

    public function careers() { return view('landing.careers'); }
    public function helpCenter() { return view('landing.help-center'); }
    public function apiDocs() { return view('landing.api-docs'); }
    public function security() { return view('landing.security'); }

    public function handleDemoRequest(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'business_name' => 'required|string|max:255',
            'target_url' => 'nullable|url:http,https|max:2048'
        ]);

        try {
            $adminEmail = config('marketing.contact.email');
            $senderEmail = config('mail.from.address');
            $appName = config('app.name');

            $messageContent = "New Demo Request Received for {$appName}:\n\n" .
                "Email: {$validated['email']}\n" .
                "Business Name: {$validated['business_name']}\n" .
                "Requested Demo: " . ($validated['target_url'] ?? '') . "\n\n" .
                "Timestamp: " . now()->format('Y-m-d H:i:s');

            Mail::raw($messageContent, function ($message) use ($adminEmail, $appName) {
                $message->to($adminEmail)
                    ->subject("New Lead: Demo Request from {$appName}");
            });

            return response()->json(['success' => true, 'message' => 'Request submitted successfully.']);
        } catch (\Exception $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Unable to send your request. Please try again or contact support.'], 503);
        }
    }
    public function blogs(\App\Services\BlogFeed $feed)
    {
        $result = $feed->load();
        return response()->view('landing.blogs.index', [
            'blogs' => $result['blogs'], 'feedState' => $result['state'],
        ], $result['state'] === 'unavailable' ? 503 : 200);
    }

    public function blogShow($slug, \App\Services\BlogFeed $feed)
    {
        $slug = (string) $slug;
        if (ctype_digit($slug)) {
            $id = (int) $slug;
            if ($id <= 0) {
                abort(404);
            }
            if ((string) $id !== $slug) {
                return redirect()->route('landing.blog.show', ['id' => $id] + request()->query(), 301);
            }
        }
        $result = $feed->load();
        if ($result['state'] === 'unavailable') {
            return response()->view('landing.blogs.index', ['blogs' => [], 'feedState' => 'unavailable'], 503);
        }
        $blogs = collect($result['blogs']);
        $blog = null;
        if (ctype_digit($slug)) {
            $id = (int) $slug;
            $blog = $blogs->firstWhere('id', $id);
            if ($blog && !empty($blog['slug']) && $blog['slug'] !== (string) $id) {
                return redirect()->route('landing.blog.show', ['id' => $blog['slug']] + request()->query(), 301);
            }
        } else {
            $blog = $blogs->firstWhere('slug', $slug);
        }

        abort_unless($blog, 404);
        $recentBlogs = $blogs->where('id', '!=', $blog['id'])->take(3);
        return view('landing.blogs.show', ['blog' => $blog, 'recentBlogs' => $recentBlogs, 'feedState' => $result['state']]);
    }
}
