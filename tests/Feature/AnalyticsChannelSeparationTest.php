<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsChannelSeparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_analytics_separates_online_and_offline_sales_and_supports_channel_filtering(): void
    {
        $tenant = Tenant::create(['name' => 'Channel Store', 'plan' => 'pro', 'theme' => 'template_2']);
        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'type' => 'admin']);

        $onlineProduct = Product::create(['tenant_id' => $tenant->id, 'title' => 'Online Item', 'status' => 'active']);
        $posProduct = Product::create(['tenant_id' => $tenant->id, 'title' => 'Counter Item', 'status' => 'active']);

        $onlineOrder = Order::create([
            'tenant_id' => $tenant->id,
            'order_number' => 'ORD-WEB-100',
            'status' => 'pending',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'subtotal' => 400,
            'total_amount' => 400,
            'customer_name' => 'Web Buyer',
        ]);
        OrderItem::create([
            'order_id' => $onlineOrder->id,
            'product_id' => $onlineProduct->id,
            'name' => 'Online Item',
            'sku' => 'WEB-1',
            'quantity' => 2,
            'price' => 200,
            'total' => 400,
            'type' => 'product',
        ]);

        $posOrder = Order::create([
            'tenant_id' => $tenant->id,
            'order_number' => 'MH-POS-100',
            'status' => 'delivered',
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'subtotal' => 600,
            'total_amount' => 600,
            'customer_name' => 'Walk-in Customer',
        ]);
        OrderItem::create([
            'order_id' => $posOrder->id,
            'product_id' => $posProduct->id,
            'name' => 'Counter Item',
            'sku' => 'POS-1',
            'quantity' => 3,
            'price' => 200,
            'total' => 600,
            'type' => 'product',
        ]);

        // Cancelled POS bill should be excluded from sales/orders
        Order::create([
            'tenant_id' => $tenant->id,
            'order_number' => 'MH-POS-CANCEL',
            'status' => 'cancelled',
            'payment_method' => 'cash',
            'payment_status' => 'pending',
            'subtotal' => 999,
            'total_amount' => 999,
            'customer_name' => 'Walk-in Customer',
        ]);

        // Combined view shows split + total
        $all = $this->actingAs($admin)->get("/{$tenant->id}/admin/analytics");
        $all->assertOk()
            ->assertViewHas('totalSales', 1000.0)
            ->assertViewHas('totalOrders', 2)
            ->assertViewHas('onlineStats', fn ($s) => $s['sales'] === 400.0 && $s['orders'] === 1 && $s['share'] === 40.0)
            ->assertViewHas('offlineStats', fn ($s) => $s['sales'] === 600.0 && $s['orders'] === 1 && $s['share'] === 60.0)
            ->assertSee('Online vs Offline (POS) Breakdown');

        // Online filter
        $online = $this->actingAs($admin)->get("/{$tenant->id}/admin/analytics?channel=online");
        $online->assertOk()
            ->assertViewHas('totalSales', 400.0)
            ->assertViewHas('totalOrders', 1)
            ->assertSee('Online Item')
            ->assertDontSee('Counter Item');

        // Offline filter
        $offline = $this->actingAs($admin)->get("/{$tenant->id}/admin/analytics?channel=offline");
        $offline->assertOk()
            ->assertViewHas('totalSales', 600.0)
            ->assertViewHas('totalOrders', 1)
            ->assertSee('Counter Item')
            ->assertDontSee('Online Item');

        // Drill-down report respects channel filter
        $this->actingAs($admin)->get("/{$tenant->id}/admin/analytics/sales?channel=offline")
            ->assertOk()
            ->assertViewHas('metric', 600.0);

        $this->actingAs($admin)->get("/{$tenant->id}/admin/analytics/sales?channel=online")
            ->assertOk()
            ->assertViewHas('metric', 400.0);

        // CSV export includes Online vs Offline breakdown
        $csv = $this->actingAs($admin)->get("/{$tenant->id}/admin/analytics/export")->assertOk()->streamedContent();
        $this->assertStringContainsString('ONLINE VS OFFLINE BREAKDOWN', $csv);
        $this->assertStringContainsString('"Online Orders",400,1,400', $csv);
        $this->assertStringContainsString('"Offline (POS)",600,1,600', $csv);
    }
}
