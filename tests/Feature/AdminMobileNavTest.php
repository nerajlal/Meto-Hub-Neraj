<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMobileNavTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchant_admin_renders_mobile_bottom_nav_with_pending_orders_badge(): void
    {
        $tenant = Tenant::create(['name' => 'Mobile Store', 'plan' => 'pro', 'theme' => 'template_2']);
        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'type' => 'admin']);
        $customer = User::factory()->create(['tenant_id' => $tenant->id, 'type' => 'user']);

        Order::create([
            'tenant_id' => $tenant->id,
            'user_id' => $customer->id,
            'order_number' => 'ORD-MOB-1',
            'status' => 'pending',
            'total_amount' => 250,
            'subtotal' => 250,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'customer_name' => 'Test Buyer',
            'customer_email' => $customer->email,
            'customer_phone' => '9000000000',
            'shipping_address' => ['address' => '123 Street', 'city' => 'Kochi'],
        ]);

        $html = $this->actingAs($admin)->get("/{$tenant->id}/admin")->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        $links = $xpath->query('//*[@id="adminMobileNav"]//a');
        $buttons = $xpath->query('//*[@id="adminMobileNav"]//button');

        $this->assertCount(4, $links);
        $this->assertCount(1, $buttons);

        $labels = [];
        foreach ($links as $link) {
            $labels[] = trim(preg_replace('/\s+/', ' ', $link->textContent));
        }

        $this->assertStringContainsString('Home', $labels[0]);
        $this->assertStringContainsString('Orders', $labels[1]);
        $this->assertStringContainsString('1', $labels[1]);
        $this->assertSame('Products', $labels[2]);
        $this->assertSame('Analytics', $labels[3]);
        $this->assertSame('Menu', trim($buttons->item(0)->textContent));
    }

    public function test_expired_admin_mobile_nav_shows_billing_only(): void
    {
        $this->travelTo(Carbon::parse('2026-10-21 12:00:00'));
        $tenant = Tenant::create(['name' => 'Expired Store', 'plan' => 'pro', 'theme' => 'template_2']);
        $tenant->forceFill(['created_at' => now()->subDays(config('saas.trial_days') + 5), 'subscription_status' => 'cancelled'])->save();
        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'type' => 'admin']);

        $html = $this->actingAs($admin)->get("/{$tenant->id}/admin/billing")->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        $links = $xpath->query('//*[@id="adminMobileNav"]//a');
        $buttons = $xpath->query('//*[@id="adminMobileNav"]//button');

        $this->assertCount(1, $links);
        $this->assertCount(0, $buttons);
        $this->assertSame('Subscription', trim($links->item(0)->textContent));
    }

    public function test_delivery_boy_mobile_nav_only_shows_deliveries_and_menu(): void
    {
        $tenant = Tenant::create(['name' => 'Delivery Store', 'plan' => 'pro', 'theme' => 'template_2']);
        $deliveryBoy = User::factory()->create(['tenant_id' => $tenant->id, 'type' => 'delivery_boy']);

        $html = $this->actingAs($deliveryBoy)->get("/{$tenant->id}/delivery")->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        $links = $xpath->query('//*[@id="adminMobileNav"]//a');
        $buttons = $xpath->query('//*[@id="adminMobileNav"]//button');

        $this->assertCount(1, $links);
        $this->assertCount(1, $buttons);
        $this->assertSame('My Deliveries', trim($links->item(0)->textContent));
        $this->assertSame('Menu', trim($buttons->item(0)->textContent));
    }
}
