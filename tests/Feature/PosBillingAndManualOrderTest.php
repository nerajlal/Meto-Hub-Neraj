<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosBillingAndManualOrderTest extends TestCase
{
    use RefreshDatabase;

    private function createMerchantWithProduct(int $stock = 10, float $price = 250.0, bool $allowBackorder = false): array
    {
        $tenant = Tenant::create(['name' => 'Fresh Mart', 'plan' => 'pro', 'theme' => 'template_2']);
        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'type' => 'admin']);
        $product = Product::create([
            'tenant_id' => $tenant->id,
            'title' => 'Almond Pack',
            'status' => 'active',
            'continue_selling_when_out_of_stock' => $allowBackorder,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'size' => '500g',
            'price' => $price,
            'stock' => $stock,
            'sku' => 'ALM-500',
        ]);

        return [$tenant, $admin, $product, $variant];
    }

    public function test_pos_billing_page_renders_and_sidebar_shows_billing_and_subscription(): void
    {
        [$tenant, $admin] = $this->createMerchantWithProduct();

        $response = $this->actingAs($admin)->get("/{$tenant->id}/admin/pos-billing");
        $response->assertOk();
        $response->assertSee('Offline Store Billing');
        $response->assertSee('<span>Billing</span>', false);
        $response->assertSee('<span>Subscription</span>', false);
        $response->assertDontSee('<span>Billing</span></a></li><li class="px-3', false);
    }

    public function test_admin_can_complete_walkin_pos_bill_and_deduct_then_restore_stock_on_cancel(): void
    {
        [$tenant, $admin, $product, $variant] = $this->createMerchantWithProduct(stock: 8, price: 120);

        $response = $this->actingAs($admin)->post("/{$tenant->id}/admin/pos-billing", [
            'customer_name' => '',
            'customer_phone' => '',
            'payment_method' => 'upi',
            'payment_status' => 'paid',
            'discount_amount' => 40,
            'notes' => 'Counter sale',
            'items' => [
                [
                    'product_id' => $product->id,
                    'variant_id' => $variant->id,
                    'quantity' => 3,
                    'price' => 120,
                ],
            ],
        ]);

        $response->assertRedirect("/{$tenant->id}/admin/pos-billing");

        $order = Order::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertStringStartsWith('MH-POS-', $order->order_number);
        $this->assertSame('Walk-in Customer', $order->customer_name);
        $this->assertNull($order->customer_email);
        $this->assertNull($order->customer_phone);
        $this->assertNull($order->shipping_address);
        $this->assertSame('delivered', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('upi', $order->payment_method);
        $this->assertSame(360.0, (float) $order->subtotal);
        $this->assertSame(320.0, (float) $order->total_amount);

        $this->assertSame(5, $variant->fresh()->stock);

        // Order show, orders list, and invoice print views handle null email/address cleanly.
        $this->actingAs($admin)->get("/{$tenant->id}/admin/orders")->assertOk()->assertSee($order->order_number)->assertSee('POS');
        $this->actingAs($admin)->get("/{$tenant->id}/admin/orders/{$order->id}")->assertOk()->assertSee('No contact details provided');
        $this->actingAs($admin)->get("/{$tenant->id}/admin/orders/{$order->id}/print?document=invoice")->assertOk()->assertSee('Walk-in Customer');

        // Cancelling the POS order restores reserved inventory.
        $this->actingAs($admin)
            ->postJson("/{$tenant->id}/admin/orders/{$order->id}/update-status", ['status' => 'cancelled'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(8, $variant->fresh()->stock);
    }

    public function test_pos_billing_blocks_insufficient_stock_and_cross_tenant_products(): void
    {
        [$tenantA, $adminA, $productA, $variantA] = $this->createMerchantWithProduct(stock: 2, price: 100);
        [, , $otherProduct, $otherVariant] = $this->createMerchantWithProduct(stock: 5, price: 100);

        // Exceeds available stock
        $this->actingAs($adminA)
            ->post("/{$tenantA->id}/admin/pos-billing", [
                'payment_method' => 'cash',
                'items' => [
                    [
                        'product_id' => $productA->id,
                        'variant_id' => $variantA->id,
                        'quantity' => 5,
                        'price' => 100,
                    ],
                ],
            ])
            ->assertSessionHasErrors('items');

        $this->assertSame(2, $variantA->fresh()->stock);

        // Cross-tenant product rejected
        $this->actingAs($adminA)
            ->post("/{$tenantA->id}/admin/pos-billing", [
                'payment_method' => 'cash',
                'items' => [
                    [
                        'product_id' => $otherProduct->id,
                        'variant_id' => $otherVariant->id,
                        'quantity' => 1,
                        'price' => 100,
                    ],
                ],
            ])
            ->assertSessionHasErrors('items.0.product_id');

        $this->assertSame(5, $otherVariant->fresh()->stock);
    }

    public function test_manual_create_order_works_with_only_name_phone_and_items(): void
    {
        [$tenant, $admin, $product, $variant] = $this->createMerchantWithProduct(stock: 6, price: 150);

        $response = $this->actingAs($admin)->post("/{$tenant->id}/admin/orders", [
            'customer_type' => 'new',
            'customer_name' => 'Rahul',
            'customer_phone' => '9876543210',
            'payment_status' => 'pending',
            'payment_method' => 'cod',
            'status' => 'pending',
            'items' => [
                [
                    'product_id' => $product->id,
                    'variant_id' => $variant->id,
                    'quantity' => 2,
                    'price' => 150,
                ],
            ],
        ]);

        $response->assertRedirect("/{$tenant->id}/admin/orders");

        $order = Order::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertStringStartsWith('MH-MAN-', $order->order_number);
        $this->assertSame('Rahul', $order->customer_name);
        $this->assertSame('9876543210', $order->customer_phone);
        $this->assertNull($order->customer_email);
        $this->assertNull($order->shipping_address);
        $this->assertSame(300.0, (float) $order->total_amount);
        $this->assertSame(4, $variant->fresh()->stock);
    }
}
