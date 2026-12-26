<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StoreSubscription;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomDomainTlsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://metohub.cloud', 'store_domains.base' => null]);
    }

    public function test_caddy_allow_domain_requires_secret_or_private_ip_and_allows_valid_custom_domain(): void
    {
        config(['store_domains.caddy_ask_secret' => 'super-secret-ask-token']);

        $store = Tenant::create(['name' => 'Crunchiko', 'theme' => 'template_1', 'plan' => 'pro', 'domain' => 'crunchikosnack.in']);

        // Missing or wrong token rejected
        $this->get('/internal/caddy/allow-domain?domain=crunchikosnack.in')->assertForbidden();
        $this->get('/internal/caddy/allow-domain?token=wrong&domain=crunchikosnack.in')->assertForbidden();

        // Valid custom domain and its www alias return 200 OK with noindex
        $this->get('/internal/caddy/allow-domain?token=super-secret-ask-token&domain=crunchikosnack.in')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/internal/caddy/allow-domain?token=super-secret-ask-token&domain=www.crunchikosnack.in')
            ->assertOk();

        // Platform host allowed
        $this->get('/internal/caddy/allow-domain?token=super-secret-ask-token&domain=metohub.cloud')->assertOk();

        // Unknown / invalid / frozen / expired stores rejected
        $this->get('/internal/caddy/allow-domain?token=super-secret-ask-token&domain=unknown-domain.in')->assertForbidden();
        $this->get('/internal/caddy/allow-domain?token=super-secret-ask-token&domain=127.0.0.1')->assertForbidden();

        $store->forceFill(['is_frozen' => true])->save();
        $this->get('/internal/caddy/allow-domain?token=super-secret-ask-token&domain=crunchikosnack.in')->assertForbidden();

        // Expired base plan store rejected even when domain is saved
        $expiredBase = Tenant::create(['name' => 'Old Base', 'plan' => 'base', 'domain' => 'oldbase.example.com']);
        $expiredBase->forceFill(['created_at' => now()->subDays(90)])->save();
        $this->get('/internal/caddy/allow-domain?token=super-secret-ask-token&domain=oldbase.example.com')->assertForbidden();
    }

    public function test_custom_domain_and_www_alias_route_to_store_and_prevent_duplicate_claims(): void
    {
        $store = Tenant::create(['name' => 'Crunchiko', 'theme' => 'template_1', 'plan' => 'pro', 'domain' => 'crunchikosnack.in']);
        $product = Product::create(['tenant_id' => $store->id, 'title' => 'Banana Chips', 'status' => 'active']);
        $product->variants()->create(['size' => '250g', 'price' => 120, 'stock' => 10]);

        $this->get('https://crunchikosnack.in/')->assertOk()->assertSee('Crunchiko');
        $this->get('https://www.crunchikosnack.in/store/'.$store->slug.'/all-products?sort=new')
            ->assertStatus(301)
            ->assertRedirect('https://crunchikosnack.in/store/'.$store->slug.'/all-products?sort=new');

        // Another tenant cannot claim www.crunchikosnack.in if crunchikosnack.in is already owned
        $other = Tenant::create(['name' => 'Other Store', 'plan' => 'pro']);
        $this->actingAs(User::factory()->create(['tenant_id' => $other->id, 'type' => 'admin']));
        $this->postJson('https://metohub.cloud/'.$other->id.'/admin/settings/domain', ['domain' => 'www.crunchikosnack.in'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('domain');

        // Auto TLS badge message shows when enabled
        config(['store_domains.auto_custom_domain_tls' => true]);
        $this->actingAs(User::factory()->create(['tenant_id' => $store->id, 'type' => 'admin']));
        $this->get('https://metohub.cloud/'.$store->id.'/admin/settings/domain')
            ->assertOk()
            ->assertSee('Saved — automatic HTTPS active once DNS points here');
    }

    public function test_public_ip_cannot_query_allow_domain_without_secret(): void
    {
        config(['store_domains.caddy_ask_secret' => null]);
        Tenant::create(['name' => 'Crunchiko', 'plan' => 'pro', 'domain' => 'crunchikosnack.in']);

        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
            ->get('/internal/caddy/allow-domain?domain=crunchikosnack.in')
            ->assertForbidden();

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/internal/caddy/allow-domain?domain=crunchikosnack.in')
            ->assertOk();
    }
}
