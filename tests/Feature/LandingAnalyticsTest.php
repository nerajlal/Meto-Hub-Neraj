<?php

namespace Tests\Feature;

use App\Models\LandingAnalyticsRequest;
use App\Models\LandingAnalyticsSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LandingAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function extractConfig(string $html): array
    {
        preg_match('/<script id="landing-config" type="application\/json">(.*?)<\/script>/s', $html, $matches);

        return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_homepage_records_meta_ad_attribution_and_respects_dnt(): void
    {
        $response = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148 Instagram 310.0',
            'Referer' => 'https://l.instagram.com/',
        ])->get('/?utm_source=instagram&utm_medium=paid_social&utm_campaign=meta_dec&utm_content=reel_1&fbclid=abc123');

        $response->assertOk();
        $config = $this->extractConfig($response->getContent());
        $this->assertTrue($config['analytics']['enabled']);
        $this->assertNotEmpty($config['analytics']['token']);

        $req = LandingAnalyticsRequest::firstOrFail();
        $this->assertSame('Instagram Ads', $req->source_category);
        $this->assertSame('meta_dec', $req->utm_campaign);
        $this->assertSame('reel_1', $req->utm_content);
        $this->assertSame('iOS', $req->device);
        $this->assertSame('Instagram In-App Browser', $req->browser);
        $this->assertTrue($req->has_fbclid);

        // DNT=1 disables request logging and client tracking
        $dntResponse = $this->withHeaders(['DNT' => '1'])->get('/?utm_source=facebook&utm_medium=paid');
        $dntConfig = $this->extractConfig($dntResponse->getContent());
        $this->assertFalse($dntConfig['analytics']['enabled']);
        $this->assertDatabaseCount('landing_analytics_requests', 1);
    }

    public function test_event_ingestion_tracks_get_started_and_fields_and_blocks_tampering(): void
    {
        Mail::fake();
        $html = $this->get('/?utm_source=fb&utm_medium=paid_social&utm_campaign=winter_ad')->assertOk()->getContent();
        $analytics = $this->extractConfig($html)['analytics'];
        $browserId = '11111111-1111-4111-8111-111111111111';

        // Forged token rejected
        $this->postJson('/api/landing-analytics/events', [
            'request_id' => $analytics['request_id'],
            'issued_at' => $analytics['issued_at'],
            'token' => 'forged-token',
            'browser_id' => $browserId,
            'events' => [['event_id' => 'evt-forged-12345', 'kind' => 'page_loaded']],
        ])->assertStatus(403);

        // Cross-site request rejected
        $this->withHeaders(['Sec-Fetch-Site' => 'cross-site'])->postJson('/api/landing-analytics/events', [
            'request_id' => $analytics['request_id'],
            'issued_at' => $analytics['issued_at'],
            'token' => $analytics['token'],
            'browser_id' => $browserId,
            'events' => [['event_id' => 'evt-cross-123456', 'kind' => 'page_loaded']],
        ])->assertStatus(403);
        $this->flushHeaders();

        // Valid batch with Get Started click and field focus/fill/skip
        $batch = [
            ['event_id' => 'evt-loaded-0001', 'kind' => 'page_loaded'],
            ['event_id' => 'evt-visible-0002', 'kind' => 'page_visible'],
            ['event_id' => 'evt-interact-003', 'kind' => 'first_interaction'],
            ['event_id' => 'evt-hb-000000004', 'kind' => 'heartbeat', 'duration_ms' => 6000],
            ['event_id' => 'evt-cta-00000005', 'kind' => 'get_started_clicked', 'target' => 'hero_start_trial', 'meta' => ['plan' => 'pro']],
            ['event_id' => 'evt-wiz-00000006', 'kind' => 'wizard_opened', 'target' => 'hero_start_trial', 'step' => 1, 'meta' => ['plan' => 'pro']],
            ['event_id' => 'evt-ff-name-0007', 'kind' => 'field_focused', 'field_name' => 'name', 'step' => 1],
            ['event_id' => 'evt-fl-name-0008', 'kind' => 'field_filled', 'field_name' => 'name', 'step' => 1, 'duration_ms' => 2400],
            ['event_id' => 'evt-ff-mail-0009', 'kind' => 'field_focused', 'field_name' => 'email', 'step' => 1],
            ['event_id' => 'evt-fl-mail-0010', 'kind' => 'field_filled', 'field_name' => 'email', 'step' => 1, 'duration_ms' => 3100],
            ['event_id' => 'evt-ff-wa-000011', 'kind' => 'field_focused', 'field_name' => 'whatsapp', 'step' => 1],
            ['event_id' => 'evt-fs-wa-000012', 'kind' => 'field_skipped', 'field_name' => 'whatsapp', 'step' => 1, 'duration_ms' => 800],
            ['event_id' => 'evt-spoof-000013', 'kind' => 'submission_success'], // must be ignored
        ];

        $this->postJson('/api/landing-analytics/events', [
            'request_id' => $analytics['request_id'],
            'issued_at' => $analytics['issued_at'],
            'token' => $analytics['token'],
            'browser_id' => $browserId,
            'events' => $batch,
        ])->assertOk()->assertJson(['ok' => true, 'accepted' => 12]);

        // Replaying the same batch is idempotent (0 new accepted)
        $this->postJson('/api/landing-analytics/events', [
            'request_id' => $analytics['request_id'],
            'issued_at' => $analytics['issued_at'],
            'token' => $analytics['token'],
            'browser_id' => $browserId,
            'events' => $batch,
        ])->assertOk()->assertJson(['ok' => true, 'accepted' => 0]);

        $session = LandingAnalyticsSession::firstOrFail();
        $this->assertSame('Facebook Ads', $session->source_category);
        $this->assertSame('likely_human', $session->classification);
        $this->assertTrue($session->get_started_clicked);
        $this->assertSame('hero_start_trial', $session->first_cta_source);
        $this->assertTrue($session->wizard_opened);
        $this->assertSame(3, $session->fields_focused_count);
        $this->assertSame(2, $session->fields_filled_count);
        $this->assertFalse($session->converted);

        // Cross-browser reuse of same request_id is rejected
        $this->postJson('/api/landing-analytics/events', [
            'request_id' => $analytics['request_id'],
            'issued_at' => $analytics['issued_at'],
            'token' => $analytics['token'],
            'browser_id' => '22222222-2222-4222-8222-222222222222',
            'events' => [['event_id' => 'evt-other-000001', 'kind' => 'page_loaded']],
        ])->assertStatus(400);

        // Server-confirmed conversion via saas.register
        $this->postJson(route('saas.register'), [
            'name' => 'Asha Menon',
            'email' => 'asha@example.test',
            'whatsapp' => '+919876543210',
            'business' => 'Asha Boutique',
            'country' => 'India',
            'password' => 'Password123',
            'plan' => 'pro',
            'analytics' => [
                'request_id' => $analytics['request_id'],
                'issued_at' => $analytics['issued_at'],
                'token' => $analytics['token'],
                'browser_id' => $browserId,
            ],
        ])->assertStatus(201);

        $session->refresh();
        $this->assertTrue($session->converted);
        $this->assertNotNull($session->converted_tenant_id);
        $this->assertDatabaseHas('landing_analytics_events', [
            'session_id' => $session->id,
            'kind' => 'submission_success',
        ]);

        // Superadmin can view the report & journey; non-superadmin cannot
        $merchant = User::factory()->create(['type' => 'admin']);
        $this->actingAs($merchant)->get('/superadmin/landing-analytics')->assertStatus(403);

        $superAdmin = User::factory()->create(['type' => 'super_admin', 'tenant_id' => null]);
        $this->actingAs($superAdmin)->get('/superadmin/landing-analytics')
            ->assertOk()
            ->assertSee('Homepage, Meta Ads')
            ->assertSee('Facebook Ads')
            ->assertSee('winter_ad')
            ->assertSee('Hero: Start Free Trial')
            ->assertSee('Your Name')
            ->assertSee('Asha Boutique')
            ->assertSee('data-bs-toggle="tooltip"', false);

        $this->actingAs($superAdmin)->get('/superadmin/landing-analytics/sessions/'.$session->id)
            ->assertOk()
            ->assertSee('VST-'.$session->visitor_id)
            ->assertSee('submission_success')
            ->assertSee('Active Ping (Heartbeat)')
            ->assertSee('Hero: Start Free Trial')
            ->assertSee('data-bs-toggle="tooltip"', false);
    }
}
