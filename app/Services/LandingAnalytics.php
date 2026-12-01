<?php

namespace App\Services;

use App\Models\LandingAnalyticsEvent;
use App\Models\LandingAnalyticsRequest;
use App\Models\LandingAnalyticsSession;
use App\Models\LandingAnalyticsVisitor;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LandingAnalytics
{
    public const SESSION_WINDOW_MINUTES = 30;

    public const ALLOWED_EVENT_KINDS = [
        'page_loaded',
        'page_visible',
        'page_hidden',
        'page_exit',
        'first_interaction',
        'heartbeat',
        'scroll',
        'get_started_clicked',
        'wizard_opened',
        'wizard_closed',
        'wizard_step_viewed',
        'wizard_step_completed',
        'field_focused',
        'field_filled',
        'field_skipped',
        'validation_error',
        'submit_clicked',
    ];

    public const TRACKABLE_FIELDS = [
        'plan' => ['label' => 'Plan Selector', 'step' => 'Plan'],
        'name' => ['label' => 'Your Name', 'step' => 'Step 1'],
        'email' => ['label' => 'Email Address', 'step' => 'Step 1'],
        'whatsapp' => ['label' => 'Phone / WhatsApp', 'step' => 'Step 1'],
        'business' => ['label' => 'Business Name', 'step' => 'Step 2'],
        'country' => ['label' => 'Country', 'step' => 'Step 2'],
        'password' => ['label' => 'Password', 'step' => 'Step 3'],
        'password_confirmation' => ['label' => 'Confirm Password', 'step' => 'Step 3'],
    ];

    public const CTA_LABELS = [
        'header_get_started' => 'Header: Get Started',
        'hero_start_trial' => 'Hero: Start Free Trial',
        'pricing_enterprise' => 'Pricing: Enterprise CTA',
        'pricing_pro' => 'Pricing: Pro CTA',
        'pricing_base' => 'Pricing: Base CTA',
        'bottom_create_store' => 'Bottom Banner: Create Store Now',
        'bottom_whatsapp' => 'Bottom Banner: WhatsApp Chat',
        'query_get_started' => 'URL Redirect (?get_started=1)',
    ];

    public function permitted(Request $request): bool
    {
        if (! config('marketing.analytics.first_party_enabled', true)) {
            return false;
        }
        if ($request->header('DNT') === '1' || $request->header('Sec-GPC') === '1') {
            return false;
        }

        return true;
    }

    public function pageConfig(Request $request): array
    {
        if (! $this->permitted($request)) {
            return ['enabled' => false];
        }

        try {
            $ua = (string) $request->userAgent();
            [$device, $browser] = $this->deviceBrowser($ua);
            $attribution = $this->attribute($request, $browser);
            $classification = $this->classify($request, $ua);

            $record = LandingAnalyticsRequest::create([
                'request_uuid' => (string) Str::uuid(),
                'landing_path' => Str::limit('/'.ltrim($request->path(), '/'), 300, ''),
                'source_category' => $attribution['source_category'],
                'utm_source' => $attribution['utm_source'],
                'utm_medium' => $attribution['utm_medium'],
                'utm_campaign' => $attribution['utm_campaign'],
                'utm_content' => $attribution['utm_content'],
                'utm_term' => $attribution['utm_term'],
                'has_fbclid' => $attribution['has_fbclid'],
                'referrer_host' => $attribution['referrer_host'],
                'device' => $device,
                'browser' => $browser,
                'classification' => $classification,
                'requested_at' => now(),
            ]);

            $issuedAt = now()->timestamp;

            return [
                'enabled' => true,
                'request_id' => $record->request_uuid,
                'issued_at' => $issuedAt,
                'token' => $this->signToken($record->request_uuid, $issuedAt),
                'endpoint' => route('landing.analytics.events'),
                'csrf' => csrf_token(),
            ];
        } catch (\Throwable $e) {
            report($e);

            return ['enabled' => false];
        }
    }

    public function signToken(string $requestUuid, int $issuedAt): string
    {
        $payload = $requestUuid.'|'.$issuedAt;

        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }

    public function verifyToken(?string $requestUuid, mixed $issuedAt, ?string $token): bool
    {
        if (! $requestUuid || ! is_numeric($issuedAt) || ! $token) {
            return false;
        }
        if (! preg_match('/^[0-9a-f-]{36}$/i', $requestUuid)) {
            return false;
        }
        $ts = (int) $issuedAt;
        if (abs(now()->timestamp - $ts) > 86400) {
            return false;
        }
        $expected = $this->signToken($requestUuid, $ts);

        return hash_equals($expected, (string) $token);
    }

    public function classify(Request $request, string $userAgent): string
    {
        $user = $request->user();
        if ($user && in_array($user->type, ['super_admin', 'admin'], true)) {
            return 'internal';
        }

        $uaLower = strtolower($userAgent);
        foreach ([
            'facebookexternalhit',
            'facebot',
            'meta-externalagent',
            'googlebot',
            'bingbot',
            'applebot',
            'twitterbot',
            'linkedinbot',
            'slackbot',
            'discordbot',
        ] as $knownBot) {
            if ($uaLower !== '' && str_contains($uaLower, $knownBot)) {
                return 'known_bot';
            }
        }

        foreach ([
            'headless',
            'selenium',
            'playwright',
            'python-requests',
            'curl/',
            'wget/',
            'scanner',
            'bot',
            'crawler',
            'spider',
        ] as $automationMarker) {
            if ($uaLower !== '' && str_contains($uaLower, $automationMarker)) {
                return 'suspected_automated';
            }
        }

        return 'unclassified';
    }

    public function deviceBrowser(string $userAgent): array
    {
        $ua = strtolower($userAgent);
        $device = 'Unknown';
        if (str_contains($ua, 'android')) {
            $device = 'Android';
        } elseif (str_contains($ua, 'iphone') || str_contains($ua, 'ipad') || str_contains($ua, 'ipod')) {
            $device = 'iOS';
        } elseif (str_contains($ua, 'windows') || str_contains($ua, 'macintosh') || str_contains($ua, 'linux')) {
            $device = 'Desktop';
        }

        $browser = 'Unknown';
        if (str_contains($ua, 'instagram')) {
            $browser = 'Instagram In-App Browser';
        } elseif (str_contains($ua, 'fban') || str_contains($ua, 'fbav')) {
            $browser = 'Facebook In-App Browser';
        } elseif (str_contains($ua, 'edg/')) {
            $browser = 'Edge';
        } elseif (str_contains($ua, 'firefox/')) {
            $browser = 'Firefox';
        } elseif (str_contains($ua, 'chrome/') || str_contains($ua, 'crios/')) {
            $browser = 'Chrome';
        } elseif (str_contains($ua, 'safari/')) {
            $browser = 'Safari';
        }

        return [$device, $browser];
    }

    public function attribute(Request $request, string $browser = 'Unknown'): array
    {
        $sanitize = function (?string $value): ?string {
            if ($value === null) {
                return null;
            }
            $value = trim($value);
            if ($value === '') {
                return null;
            }
            if (str_contains($value, '@') || preg_match('/\d{7,}/', $value)) {
                return '[redacted]';
            }

            return Str::limit($value, 100, '');
        };

        $utmSource = $sanitize($request->query('utm_source'));
        $utmMedium = $sanitize($request->query('utm_medium'));
        $utmCampaign = $sanitize($request->query('utm_campaign'));
        $utmContent = $sanitize($request->query('utm_content'));
        $utmTerm = $sanitize($request->query('utm_term'));
        $hasFbclid = $request->filled('fbclid');

        $referer = (string) $request->headers->get('referer', '');
        $refererHost = null;
        if ($referer !== '') {
            $parsedHost = parse_url($referer, PHP_URL_HOST);
            if (is_string($parsedHost) && $parsedHost !== '' && strcasecmp($parsedHost, $request->getHost()) !== 0) {
                $refererHost = Str::limit(strtolower($parsedHost), 150, '');
            }
        }

        $sourceLower = strtolower((string) $utmSource);
        $mediumLower = strtolower((string) $utmMedium);
        $refLower = strtolower((string) $refererHost);

        $isPaid = in_array($mediumLower, ['paid', 'paid_social', 'cpc', 'ppc', 'paid-social', 'ads', 'paidsocial'], true);
        $isInstagram = in_array($sourceLower, ['instagram', 'ig'], true) || str_contains($refLower, 'instagram.com');
        $isFacebook = in_array($sourceLower, ['facebook', 'fb'], true) || str_contains($refLower, 'facebook.com') || str_contains($refLower, 'fb.com');
        $isMeta = in_array($sourceLower, ['meta', 'facebook_instagram'], true);

        if ($isPaid && $isInstagram) {
            $category = 'Instagram Ads';
        } elseif ($isPaid && $isFacebook) {
            $category = 'Facebook Ads';
        } elseif ($isPaid && $isMeta) {
            $category = 'Meta Ads';
        } elseif ($hasFbclid && ($isInstagram || $browser === 'Instagram In-App Browser')) {
            $category = 'Instagram Ads';
        } elseif ($hasFbclid && ($isFacebook || $browser === 'Facebook In-App Browser')) {
            $category = 'Facebook Ads';
        } elseif ($hasFbclid) {
            $category = 'Meta Ads';
        } elseif ($isInstagram) {
            $category = 'Instagram Organic';
        } elseif ($isFacebook) {
            $category = 'Facebook Organic';
        } elseif ($sourceLower === 'whatsapp' || $refLower === 'wa.me' || str_ends_with($refLower, '.whatsapp.com')) {
            $category = 'WhatsApp';
        } elseif (! $isPaid && ($sourceLower === 'google' || preg_match('/(^|\.)google\.[a-z.]+$/', $refLower))) {
            $category = 'Google Search';
        } elseif ($utmSource || $utmMedium || $utmCampaign || $utmContent || $utmTerm) {
            $category = 'Other campaigns';
        } elseif ($refererHost) {
            $category = 'Referral';
        } else {
            $category = 'Direct or unknown';
        }

        return [
            'source_category' => $category,
            'utm_source' => $utmSource,
            'utm_medium' => $utmMedium,
            'utm_campaign' => $utmCampaign,
            'utm_content' => $utmContent,
            'utm_term' => $utmTerm,
            'has_fbclid' => $hasFbclid,
            'referrer_host' => $refererHost,
        ];
    }

    public function ingest(Request $request): array
    {
        if (! $this->permitted($request)) {
            return ['accepted' => 0, 'status' => 200];
        }

        if ($request->header('Sec-Fetch-Site') === 'cross-site') {
            abort(403, 'Cross-site analytics rejected.');
        }

        $rawContent = (string) $request->getContent();
        if (strlen($rawContent) > 24000) {
            abort(413, 'Analytics payload too large.');
        }

        $payload = json_decode($rawContent, true);
        if (! is_array($payload)) {
            $payload = $request->all();
        }

        $requestUuid = $payload['request_id'] ?? null;
        $issuedAt = $payload['issued_at'] ?? null;
        $token = $payload['token'] ?? null;
        $browserId = $payload['browser_id'] ?? null;
        $storageMode = ($payload['storage'] ?? 'local') === 'memory' ? 'memory' : 'local';
        $events = $payload['events'] ?? [];

        if (! $this->verifyToken($requestUuid, $issuedAt, $token)) {
            abort(403, 'Invalid analytics token.');
        }
        if (! is_string($browserId) || ! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $browserId)) {
            abort(422, 'Invalid browser identity.');
        }
        if (! is_array($events) || count($events) < 1 || count($events) > 30) {
            abort(422, 'Invalid event batch.');
        }

        $sanitizedEvents = [];
        foreach ($events as $item) {
            if (! is_array($item)) {
                continue;
            }
            $eventId = $item['event_id'] ?? null;
            $kind = $item['kind'] ?? null;
            if (! is_string($eventId) || ! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $eventId)) {
                continue;
            }
            if (! is_string($kind) || ! in_array($kind, self::ALLOWED_EVENT_KINDS, true)) {
                continue;
            }

            $fieldName = isset($item['field_name']) && is_string($item['field_name'])
                && array_key_exists($item['field_name'], self::TRACKABLE_FIELDS)
                ? $item['field_name'] : null;

            $target = isset($item['target']) && is_string($item['target'])
                && preg_match('/^[A-Za-z0-9_.:-]{1,100}$/', $item['target'])
                ? $item['target'] : null;

            $step = isset($item['step']) && is_numeric($item['step'])
                ? max(1, min(3, (int) $item['step'])) : null;

            $durationMs = isset($item['duration_ms']) && is_numeric($item['duration_ms'])
                ? max(0, min(60000, (int) $item['duration_ms'])) : null;

            $depth = isset($item['depth']) && is_numeric($item['depth'])
                ? max(0, min(100, (int) $item['depth'])) : null;

            $meta = null;
            if (isset($item['meta']) && is_array($item['meta'])) {
                $allowedMeta = [];
                if (isset($item['meta']['plan']) && is_string($item['meta']['plan']) && preg_match('/^[a-z0-9_-]{1,32}$/', $item['meta']['plan'])) {
                    $allowedMeta['plan'] = $item['meta']['plan'];
                }
                if (! empty($allowedMeta)) {
                    $meta = $allowedMeta;
                }
            }

            $sanitizedEvents[] = [
                'event_id' => $eventId,
                'kind' => $kind,
                'target' => $target,
                'field_name' => $fieldName,
                'step' => $step,
                'duration_ms' => $durationMs,
                'depth' => $depth,
                'meta' => $meta,
            ];
        }

        if (empty($sanitizedEvents)) {
            return ['accepted' => 0, 'status' => 200];
        }

        $accepted = DB::transaction(function () use ($requestUuid, $browserId, $storageMode, $sanitizedEvents) {
            $now = now();
            $reqRow = LandingAnalyticsRequest::where('request_uuid', $requestUuid)->lockForUpdate()->first();
            if (! $reqRow) {
                abort(400, 'Unknown analytics request.');
            }

            $visitor = LandingAnalyticsVisitor::where('browser_id', $browserId)->lockForUpdate()->first();
            if (! $visitor) {
                $visitor = LandingAnalyticsVisitor::create([
                    'browser_id' => $browserId,
                    'storage_mode' => $storageMode,
                    'first_source_category' => $reqRow->source_category,
                    'first_utm_source' => $reqRow->utm_source,
                    'first_utm_medium' => $reqRow->utm_medium,
                    'first_utm_campaign' => $reqRow->utm_campaign,
                    'first_utm_content' => $reqRow->utm_content,
                    'first_referrer_host' => $reqRow->referrer_host,
                    'first_device' => $reqRow->device,
                    'first_browser' => $reqRow->browser,
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                ]);
            } else {
                $visitor->last_seen_at = $now;
                $visitor->save();
            }

            // Cross-browser guard: reject if this request_id is already owned by another visitor
            $existingForRequest = LandingAnalyticsSession::where('request_id', $reqRow->id)->first();
            if ($existingForRequest && (int) $existingForRequest->visitor_id !== (int) $visitor->id) {
                abort(400, 'Request bound to another browser.');
            }

            // Deduplicate batch before mutating session state
            $existingIds = LandingAnalyticsEvent::whereIn('event_id', array_column($sanitizedEvents, 'event_id'))
                ->pluck('event_id')
                ->all();
            $newEvents = array_values(array_filter($sanitizedEvents, fn ($e) => ! in_array($e['event_id'], $existingIds, true)));
            if (empty($newEvents)) {
                return 0;
            }

            $session = LandingAnalyticsSession::where('visitor_id', $visitor->id)
                ->orderByDesc('last_seen_at')
                ->lockForUpdate()
                ->first();

            $cutoff = $now->copy()->subMinutes(self::SESSION_WINDOW_MINUTES);
            if (! $session || $session->last_seen_at->lt($cutoff)) {
                $session = LandingAnalyticsSession::create([
                    'visitor_id' => $visitor->id,
                    'request_id' => $reqRow->id,
                    'source_category' => $reqRow->source_category,
                    'utm_source' => $reqRow->utm_source,
                    'utm_medium' => $reqRow->utm_medium,
                    'utm_campaign' => $reqRow->utm_campaign,
                    'utm_content' => $reqRow->utm_content,
                    'utm_term' => $reqRow->utm_term,
                    'has_fbclid' => $reqRow->has_fbclid,
                    'referrer_host' => $reqRow->referrer_host,
                    'device' => $reqRow->device,
                    'browser' => $reqRow->browser,
                    'classification' => $reqRow->classification,
                    'started_at' => $now,
                    'last_seen_at' => $now,
                ]);
            }

            $prevLastSeen = $session->last_seen_at ?? $session->started_at;
            $elapsedMs = max(5000, min(30000, (int) ($prevLastSeen->diffInMilliseconds($now))));

            foreach ($newEvents as $event) {
                LandingAnalyticsEvent::create([
                    'session_id' => $session->id,
                    'event_id' => $event['event_id'],
                    'kind' => $event['kind'],
                    'target' => $event['target'],
                    'field_name' => $event['field_name'],
                    'step' => $event['step'],
                    'duration_ms' => $event['duration_ms'],
                    'depth' => $event['depth'],
                    'meta' => $event['meta'],
                    'occurred_at' => $now,
                ]);

                switch ($event['kind']) {
                    case 'page_loaded':
                        $session->loaded = true;
                        break;
                    case 'page_visible':
                        $session->visible = true;
                        break;
                    case 'first_interaction':
                        $session->interacted = true;
                        break;
                    case 'scroll':
                        if ($event['depth'] !== null) {
                            $session->max_scroll_depth = max((int) $session->max_scroll_depth, $event['depth']);
                        }
                        $session->interacted = true;
                        break;
                    case 'heartbeat':
                        if ($event['duration_ms'] !== null) {
                            $session->active_ms += min($event['duration_ms'], $elapsedMs);
                        }
                        break;
                    case 'get_started_clicked':
                        $session->get_started_clicked = true;
                        $session->interacted = true;
                        if (! $session->first_cta_source && $event['target']) {
                            $session->first_cta_source = $event['target'];
                        }
                        break;
                    case 'wizard_opened':
                        $session->wizard_opened = true;
                        $session->interacted = true;
                        $session->wizard_step_reached = max((int) $session->wizard_step_reached, 1);
                        if (! $session->first_cta_source && $event['target']) {
                            $session->first_cta_source = $event['target'];
                        }
                        break;
                    case 'wizard_step_viewed':
                        if ($event['step'] !== null) {
                            $session->wizard_step_reached = max((int) $session->wizard_step_reached, $event['step']);
                        }
                        break;
                    case 'wizard_step_completed':
                        if ($event['step'] === 1) {
                            $session->step1_completed = true;
                            $session->wizard_step_reached = max((int) $session->wizard_step_reached, 2);
                        } elseif ($event['step'] === 2) {
                            $session->step2_completed = true;
                            $session->wizard_step_reached = max((int) $session->wizard_step_reached, 3);
                        }
                        break;
                    case 'field_focused':
                    case 'field_filled':
                        $session->interacted = true;
                        $session->wizard_opened = true;
                        break;
                    case 'submit_clicked':
                        $session->submission_attempted = true;
                        $session->interacted = true;
                        break;
                }
            }

            // Recompute distinct fields focused & filled on this session
            $session->fields_focused_count = LandingAnalyticsEvent::where('session_id', $session->id)
                ->where('kind', 'field_focused')
                ->whereNotNull('field_name')
                ->distinct()
                ->count('field_name');
            $session->fields_filled_count = LandingAnalyticsEvent::where('session_id', $session->id)
                ->where('kind', 'field_filled')
                ->whereNotNull('field_name')
                ->distinct()
                ->count('field_name');

            // Detect abnormal automated burst (>180 events in last 60s)
            if (! in_array($session->classification, ['internal', 'known_bot'], true)) {
                $recentCount = LandingAnalyticsEvent::where('session_id', $session->id)
                    ->where('occurred_at', '>=', $now->copy()->subMinute())
                    ->count();
                if ($recentCount > 180) {
                    $session->classification = 'suspected_automated';
                } elseif (
                    $session->classification === 'unclassified'
                    && $session->loaded
                    && ($session->visible || $session->get_started_clicked || $session->wizard_opened)
                    && $session->interacted
                    && ($session->active_ms >= 5000 || $session->get_started_clicked || $session->wizard_opened)
                ) {
                    $session->classification = 'likely_human';
                }
            }

            $session->last_seen_at = $now;
            $session->save();

            return count($newEvents);
        });

        return ['accepted' => $accepted, 'status' => 200];
    }

    public function recordConversion(?array $analytics, int $tenantId): void
    {
        $session = $this->resolveSessionForServerEvent($analytics);
        if (! $session) {
            return;
        }

        try {
            DB::transaction(function () use ($session, $tenantId) {
                $locked = LandingAnalyticsSession::lockForUpdate()->find($session->id);
                if (! $locked) {
                    return;
                }
                $eventId = 'conv-tenant-'.$tenantId;
                if (! LandingAnalyticsEvent::where('event_id', $eventId)->exists()) {
                    LandingAnalyticsEvent::create([
                        'session_id' => $locked->id,
                        'event_id' => $eventId,
                        'kind' => 'submission_success',
                        'target' => 'saas_register',
                        'step' => 3,
                        'meta' => ['tenant_id' => $tenantId],
                        'occurred_at' => now(),
                    ]);
                }
                $locked->converted = true;
                $locked->converted_tenant_id = $tenantId;
                $locked->submission_attempted = true;
                $locked->wizard_opened = true;
                $locked->step1_completed = true;
                $locked->step2_completed = true;
                $locked->wizard_step_reached = 3;
                if ($locked->classification === 'unclassified') {
                    $locked->classification = 'likely_human';
                }
                $locked->last_seen_at = now();
                $locked->save();
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function recordSubmissionFailed(?array $analytics, array $failedFields): void
    {
        $session = $this->resolveSessionForServerEvent($analytics);
        if (! $session) {
            return;
        }

        try {
            $safeFields = array_values(array_filter(
                array_keys($failedFields),
                fn ($f) => is_string($f) && array_key_exists($f, self::TRACKABLE_FIELDS)
            ));
            LandingAnalyticsEvent::create([
                'session_id' => $session->id,
                'event_id' => 'srv-fail-'.Str::uuid(),
                'kind' => 'submission_failed',
                'target' => 'saas_register',
                'field_name' => $safeFields[0] ?? null,
                'meta' => ! empty($safeFields) ? ['fields' => $safeFields] : null,
                'occurred_at' => now(),
            ]);
            $session->submission_attempted = true;
            $session->last_seen_at = now();
            $session->save();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function resolveSessionForServerEvent(?array $analytics): ?LandingAnalyticsSession
    {
        if (! is_array($analytics)) {
            return null;
        }
        $requestUuid = $analytics['request_id'] ?? null;
        $issuedAt = $analytics['issued_at'] ?? null;
        $token = $analytics['token'] ?? null;
        $browserId = $analytics['browser_id'] ?? null;

        if (! $this->verifyToken($requestUuid, $issuedAt, $token)) {
            return null;
        }
        if (! is_string($browserId) || ! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $browserId)) {
            return null;
        }

        $visitor = LandingAnalyticsVisitor::where('browser_id', $browserId)->first();
        if ($visitor) {
            $session = LandingAnalyticsSession::where('visitor_id', $visitor->id)
                ->orderByDesc('last_seen_at')
                ->first();
            if ($session) {
                return $session;
            }
        }

        // Fallback: visitor completed signup before client batch flushed
        $reqRow = LandingAnalyticsRequest::where('request_uuid', $requestUuid)->first();
        if (! $reqRow) {
            return null;
        }
        $now = now();
        $visitor = $visitor ?: LandingAnalyticsVisitor::create([
            'browser_id' => $browserId,
            'storage_mode' => 'local',
            'first_source_category' => $reqRow->source_category,
            'first_utm_source' => $reqRow->utm_source,
            'first_utm_medium' => $reqRow->utm_medium,
            'first_utm_campaign' => $reqRow->utm_campaign,
            'first_utm_content' => $reqRow->utm_content,
            'first_referrer_host' => $reqRow->referrer_host,
            'first_device' => $reqRow->device,
            'first_browser' => $reqRow->browser,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
        ]);

        return LandingAnalyticsSession::create([
            'visitor_id' => $visitor->id,
            'request_id' => $reqRow->id,
            'source_category' => $reqRow->source_category,
            'utm_source' => $reqRow->utm_source,
            'utm_medium' => $reqRow->utm_medium,
            'utm_campaign' => $reqRow->utm_campaign,
            'utm_content' => $reqRow->utm_content,
            'utm_term' => $reqRow->utm_term,
            'has_fbclid' => $reqRow->has_fbclid,
            'referrer_host' => $reqRow->referrer_host,
            'device' => $reqRow->device,
            'browser' => $reqRow->browser,
            'classification' => $reqRow->classification === 'unclassified' ? 'likely_human' : $reqRow->classification,
            'loaded' => true,
            'visible' => true,
            'interacted' => true,
            'started_at' => $now,
            'last_seen_at' => $now,
        ]);
    }

    public function report(array $filters): array
    {
        [$from, $to] = $this->resolvePeriod($filters);

        $requestQuery = LandingAnalyticsRequest::query();
        $sessionQuery = LandingAnalyticsSession::query();

        if ($from && $to) {
            $requestQuery->whereBetween('requested_at', [$from, $to]);
            $sessionQuery->whereBetween('started_at', [$from, $to]);
        }

        // Traffic quality filter (default: exclude bots & internal)
        $traffic = $filters['traffic'] ?? 'real';
        if ($traffic === 'real') {
            $requestQuery->whereNotIn('classification', ['known_bot', 'suspected_automated', 'internal']);
            $sessionQuery->whereNotIn('classification', ['known_bot', 'suspected_automated', 'internal']);
        } elseif ($traffic === 'human_only') {
            $requestQuery->where('classification', 'likely_human');
            $sessionQuery->where('classification', 'likely_human');
        } elseif ($traffic === 'bots_internal') {
            $requestQuery->whereIn('classification', ['known_bot', 'suspected_automated', 'internal']);
            $sessionQuery->whereIn('classification', ['known_bot', 'suspected_automated', 'internal']);
        }

        // Source filter
        $source = $filters['source'] ?? 'all';
        if ($source === 'meta_all') {
            $metaSources = ['Instagram Ads', 'Facebook Ads', 'Meta Ads'];
            $requestQuery->whereIn('source_category', $metaSources);
            $sessionQuery->whereIn('source_category', $metaSources);
        } elseif ($source !== 'all' && $source !== '') {
            $requestQuery->where('source_category', $source);
            $sessionQuery->where('source_category', $source);
        }

        // Campaign filter
        if (! empty($filters['campaign'])) {
            $requestQuery->where('utm_campaign', $filters['campaign']);
            $sessionQuery->where('utm_campaign', $filters['campaign']);
        }

        // Device filter
        if (! empty($filters['device']) && $filters['device'] !== 'all') {
            $requestQuery->where('device', $filters['device']);
            $sessionQuery->where('device', $filters['device']);
        }

        // Outcome filter (only applies to session metrics & session list)
        $sessionIdsForCohort = (clone $sessionQuery)->pluck('id');
        $totalRequests = (clone $requestQuery)->count();

        $allSessionsInScope = (clone $sessionQuery)->get([
            'id',
            'visitor_id',
            'source_category',
            'utm_campaign',
            'utm_content',
            'device',
            'browser',
            'classification',
            'loaded',
            'interacted',
            'active_ms',
            'get_started_clicked',
            'first_cta_source',
            'wizard_opened',
            'wizard_step_reached',
            'step1_completed',
            'step2_completed',
            'fields_focused_count',
            'fields_filled_count',
            'submission_attempted',
            'converted',
        ]);

        $totalSessions = $allSessionsInScope->count();
        $uniqueVisitors = $allSessionsInScope->pluck('visitor_id')->unique()->count();
        $metaSessions = $allSessionsInScope->whereIn('source_category', ['Instagram Ads', 'Facebook Ads', 'Meta Ads'])->count();
        $likelyHumanSessions = $allSessionsInScope->where('classification', 'likely_human')->count();
        $engagedSessions = $allSessionsInScope->filter(fn ($s) => $s->interacted && $s->active_ms >= 5000)->count();
        $getStartedSessions = $allSessionsInScope->where('get_started_clicked', true)->count();
        $wizardOpenedSessions = $allSessionsInScope->where('wizard_opened', true)->count();
        $focusedAnyFieldSessions = $allSessionsInScope->where('fields_focused_count', '>', 0)->count();
        $step1CompletedSessions = $allSessionsInScope->where('step1_completed', true)->count();
        $step2CompletedSessions = $allSessionsInScope->where('step2_completed', true)->count();
        $submissionAttemptedSessions = $allSessionsInScope->where('submission_attempted', true)->count();
        $convertedSessions = $allSessionsInScope->where('converted', true)->count();

        $pct = fn (int $num, int $den) => $den > 0 ? round(($num / $den) * 100, 1) : 0.0;

        $summary = [
            'total_requests' => $totalRequests,
            'unique_visitors' => $uniqueVisitors,
            'total_sessions' => $totalSessions,
            'meta_sessions' => $metaSessions,
            'meta_share' => $pct($metaSessions, $totalSessions),
            'likely_human_sessions' => $likelyHumanSessions,
            'engaged_sessions' => $engagedSessions,
            'get_started_sessions' => $getStartedSessions,
            'get_started_ctr' => $pct($getStartedSessions, $totalSessions),
            'wizard_opened_sessions' => $wizardOpenedSessions,
            'focused_any_field_sessions' => $focusedAnyFieldSessions,
            'step1_completed_sessions' => $step1CompletedSessions,
            'step2_completed_sessions' => $step2CompletedSessions,
            'submission_attempted_sessions' => $submissionAttemptedSessions,
            'converted_sessions' => $convertedSessions,
            'overall_conversion_rate' => $pct($convertedSessions, $totalSessions),
            'cta_to_signup_rate' => $pct($convertedSessions, $getStartedSessions),
            'avg_active_seconds' => $totalSessions > 0 ? round(($allSessionsInScope->avg('active_ms') ?? 0) / 1000, 1) : 0.0,
        ];

        $funnel = [
            ['label' => 'Homepage Loaded', 'count' => $totalSessions, 'rate' => 100.0],
            ['label' => 'Engaged / Interacted', 'count' => $allSessionsInScope->where('interacted', true)->count(), 'rate' => $pct($allSessionsInScope->where('interacted', true)->count(), $totalSessions)],
            ['label' => 'Clicked Get Started', 'count' => $getStartedSessions, 'rate' => $pct($getStartedSessions, $totalSessions)],
            ['label' => 'Opened Signup Wizard', 'count' => $wizardOpenedSessions, 'rate' => $pct($wizardOpenedSessions, $totalSessions)],
            ['label' => 'Clicked / Focused a Field', 'count' => $focusedAnyFieldSessions, 'rate' => $pct($focusedAnyFieldSessions, $totalSessions)],
            ['label' => 'Completed Step 1 (About You)', 'count' => $step1CompletedSessions, 'rate' => $pct($step1CompletedSessions, $totalSessions)],
            ['label' => 'Completed Step 2 (Business)', 'count' => $step2CompletedSessions, 'rate' => $pct($step2CompletedSessions, $totalSessions)],
            ['label' => 'Clicked Create Store', 'count' => $submissionAttemptedSessions, 'rate' => $pct($submissionAttemptedSessions, $totalSessions)],
            ['label' => 'Store Created (Confirmed)', 'count' => $convertedSessions, 'rate' => $pct($convertedSessions, $totalSessions)],
        ];

        // CTA button breakdown (all get_started_clicked events for cohort)
        $ctaBreakdown = [];
        if ($sessionIdsForCohort->isNotEmpty()) {
            $ctaEvents = LandingAnalyticsEvent::whereIn('session_id', $sessionIdsForCohort)
                ->where('kind', 'get_started_clicked')
                ->get(['session_id', 'target']);

            $sessionsById = $allSessionsInScope->keyBy('id');
            foreach ($ctaEvents->groupBy(fn ($e) => $e->target ?: 'unknown') as $target => $rows) {
                $uniqueSessIds = $rows->pluck('session_id')->unique();
                $sessCount = $uniqueSessIds->count();
                $convertedCount = $uniqueSessIds->filter(fn ($id) => (bool) ($sessionsById->get($id)?->converted))->count();
                $ctaBreakdown[] = [
                    'target' => $target,
                    'label' => self::CTA_LABELS[$target] ?? Str::headline(str_replace('_', ' ', $target)),
                    'clicks' => $rows->count(),
                    'sessions' => $sessCount,
                    'converted' => $convertedCount,
                    'conversion_rate' => $pct($convertedCount, $sessCount),
                ];
            }
            usort($ctaBreakdown, fn ($a, $b) => $b['sessions'] <=> $a['sessions']);
        }

        // Field-by-field interaction breakdown
        $fieldFunnel = [];
        $fieldEvents = $sessionIdsForCohort->isNotEmpty()
            ? LandingAnalyticsEvent::whereIn('session_id', $sessionIdsForCohort)
                ->whereIn('kind', ['field_focused', 'field_filled', 'field_skipped', 'validation_error'])
                ->whereNotNull('field_name')
                ->get(['session_id', 'kind', 'field_name', 'duration_ms'])
            : collect();

        foreach (self::TRACKABLE_FIELDS as $fieldName => $meta) {
            $rows = $fieldEvents->where('field_name', $fieldName);
            $focused = $rows->where('kind', 'field_focused');
            $filled = $rows->where('kind', 'field_filled');
            $skipped = $rows->where('kind', 'field_skipped');
            $errors = $rows->where('kind', 'validation_error');

            $focusedSessions = $focused->pluck('session_id')->unique()->count();
            $filledSessions = $filled->pluck('session_id')->unique()->count();
            $skippedSessions = $skipped->pluck('session_id')->unique()->count();
            $errorSessions = $errors->pluck('session_id')->unique()->count();
            $avgDuration = $filled->whereNotNull('duration_ms')->avg('duration_ms');

            $fieldFunnel[] = [
                'field_name' => $fieldName,
                'label' => $meta['label'],
                'step' => $meta['step'],
                'focused_sessions' => $focusedSessions,
                'focus_events' => $focused->count(),
                'filled_sessions' => $filledSessions,
                'skipped_sessions' => $skippedSessions,
                'error_sessions' => $errorSessions,
                'fill_rate' => $pct($filledSessions, $focusedSessions),
                'avg_seconds' => $avgDuration ? round($avgDuration / 1000, 1) : 0.0,
            ];
        }

        // Source & Campaign breakdowns
        $sources = $allSessionsInScope->groupBy('source_category')->map(function ($group, $name) use ($pct) {
            $count = $group->count();
            $cta = $group->where('get_started_clicked', true)->count();
            $conv = $group->where('converted', true)->count();

            return [
                'source' => $name,
                'sessions' => $count,
                'get_started' => $cta,
                'wizard_opened' => $group->where('wizard_opened', true)->count(),
                'converted' => $conv,
                'cta_rate' => $pct($cta, $count),
                'conversion_rate' => $pct($conv, $count),
            ];
        })->sortByDesc('sessions')->values();

        $campaigns = $allSessionsInScope->filter(fn ($s) => ! empty($s->utm_campaign))
            ->groupBy(fn ($s) => $s->utm_campaign.'||'.($s->utm_content ?? ''))
            ->map(function ($group) use ($pct) {
                $first = $group->first();
                $count = $group->count();
                $cta = $group->where('get_started_clicked', true)->count();
                $conv = $group->where('converted', true)->count();

                return [
                    'campaign' => $first->utm_campaign,
                    'content' => $first->utm_content ?: '—',
                    'source' => $first->source_category,
                    'sessions' => $count,
                    'get_started' => $cta,
                    'converted' => $conv,
                    'conversion_rate' => $pct($conv, $count),
                ];
            })->sortByDesc('sessions')->values();

        $browsers = $allSessionsInScope->groupBy('browser')->map->count()->sortDesc();
        $devices = $allSessionsInScope->groupBy('device')->map->count()->sortDesc();

        // Paginated visitor sessions list (with outcome filter applied)
        $listQuery = (clone $sessionQuery)->with(['convertedTenant:id,name,slug'])->latest('last_seen_at');
        $outcome = $filters['outcome'] ?? 'all';
        if ($outcome === 'converted') {
            $listQuery->where('converted', true);
        } elseif ($outcome === 'abandoned_wizard') {
            $listQuery->where('wizard_opened', true)->where('converted', false);
        } elseif ($outcome === 'clicked_cta') {
            $listQuery->where('get_started_clicked', true);
        } elseif ($outcome === 'filled_fields') {
            $listQuery->where('fields_filled_count', '>', 0);
        }

        $sessions = $listQuery->paginate(20)->withQueryString();

        // Attach focused/filled field names per displayed session for instant glance in SuperAdmin table
        $displayedIds = $sessions->getCollection()->pluck('id');
        $sessionFieldMap = [];
        if ($displayedIds->isNotEmpty()) {
            $rows = LandingAnalyticsEvent::whereIn('session_id', $displayedIds)
                ->whereIn('kind', ['field_focused', 'field_filled'])
                ->whereNotNull('field_name')
                ->get(['session_id', 'kind', 'field_name']);
            foreach ($rows as $row) {
                $sessionFieldMap[$row->session_id][$row->kind][] = $row->field_name;
            }
            foreach ($sessionFieldMap as $sid => $kinds) {
                foreach ($kinds as $k => $list) {
                    $sessionFieldMap[$sid][$k] = array_values(array_unique($list));
                }
            }
        }

        $availableCampaigns = LandingAnalyticsSession::whereNotNull('utm_campaign')
            ->where('utm_campaign', '!=', '')
            ->distinct()
            ->orderBy('utm_campaign')
            ->pluck('utm_campaign');

        return compact(
            'summary',
            'funnel',
            'ctaBreakdown',
            'fieldFunnel',
            'sources',
            'campaigns',
            'browsers',
            'devices',
            'sessions',
            'sessionFieldMap',
            'availableCampaigns',
            'from',
            'to'
        );
    }

    public function pruneOlderThan(int $days): int
    {
        if ($days <= 0) {
            LandingAnalyticsEvent::query()->delete();
            LandingAnalyticsSession::query()->delete();
            LandingAnalyticsVisitor::query()->delete();

            return LandingAnalyticsRequest::query()->delete();
        }

        $cutoff = now()->subDays($days);
        $deletedSessions = LandingAnalyticsSession::where('last_seen_at', '<', $cutoff)->delete();
        LandingAnalyticsRequest::where('requested_at', '<', $cutoff)->delete();
        LandingAnalyticsVisitor::whereDoesntHave('sessions')->delete();

        return $deletedSessions;
    }

    private function resolvePeriod(array $filters): array
    {
        $period = $filters['period'] ?? '7d';
        $now = now();

        return match ($period) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            '30d' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
            'custom' => [
                ! empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : $now->copy()->subDays(6)->startOfDay(),
                ! empty($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : $now->copy()->endOfDay(),
            ],
            'all' => [null, null],
            default => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
        };
    }
}
