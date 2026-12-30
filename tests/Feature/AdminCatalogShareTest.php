<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Cart;
use App\Models\Collection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCatalogShareTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_collections_and_bundles_render_working_storefront_share_links(): void
    {
        $tenant = Tenant::create(['name' => 'Share Shop', 'plan' => 'pro', 'theme' => 'template_2']);
        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'type' => 'admin']);

        $activeProduct = Product::create(['tenant_id' => $tenant->id, 'title' => 'Active Soap', 'status' => 'active']);
        ProductVariant::create(['product_id' => $activeProduct->id, 'size' => '50g', 'price' => 40, 'stock' => 10]);
        $draftProduct = Product::create(['tenant_id' => $tenant->id, 'title' => 'Draft Soap', 'status' => 'draft']);

        $activeCollection = Collection::create(['tenant_id' => $tenant->id, 'name' => 'Natural Soaps', 'slug' => 'natural-soaps', 'status' => 1]);
        $draftCollection = Collection::create(['tenant_id' => $tenant->id, 'name' => 'Draft Line', 'slug' => 'draft-line', 'status' => 0]);

        $activeBundle = Bundle::create(['tenant_id' => $tenant->id, 'title' => 'Gift Pack', 'slug' => 'gift-pack', 'type' => 'bundle', 'status' => 'active', 'total_price' => 100]);
        $draftBundle = Bundle::create(['tenant_id' => $tenant->id, 'title' => 'Hidden Pack', 'slug' => 'hidden-pack', 'type' => 'bundle', 'status' => 'draft', 'total_price' => 90]);

        $productShareUrl = $tenant->storefrontUrl(['id' => $activeProduct->id], 'product');
        $collectionShareUrl = $tenant->storefrontUrl(['slug' => $activeCollection->slug], 'collection');
        $bundleShareUrl = $tenant->storefrontUrl(['id' => $activeBundle->id], 'combo');

        // 1. Products page & AJAX table
        $productsPage = $this->actingAs($admin)->get("/{$tenant->id}/admin/products")->assertOk();
        $productsPage->assertSee('id="adminShareLinkModal"', false)
            ->assertSee('data-share-url="'.$productShareUrl.'"', false)
            ->assertDontSee('data-share-url="'.$tenant->storefrontUrl(['id' => $draftProduct->id], 'product').'"', false)
            ->assertSee('title="Activate to share"', false);

        $this->actingAs($admin)
            ->get("/{$tenant->id}/admin/products", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('data-share-url="'.$productShareUrl.'"', false);

        // 2. Collections page & AJAX table
        $collectionsPage = $this->actingAs($admin)->get("/{$tenant->id}/admin/collections")->assertOk();
        $collectionsPage->assertSee('id="adminShareLinkModal"', false)
            ->assertSee('data-share-url="'.$collectionShareUrl.'"', false)
            ->assertDontSee('data-share-url="'.$tenant->storefrontUrl(['slug' => $draftCollection->slug], 'collection').'"', false);

        $this->actingAs($admin)
            ->get("/{$tenant->id}/admin/collections", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('data-share-url="'.$collectionShareUrl.'"', false);

        // 3. Bundles page & AJAX table
        $bundlesPage = $this->actingAs($admin)->get("/{$tenant->id}/admin/bundles")->assertOk();
        $bundlesPage->assertSee('id="adminShareLinkModal"', false)
            ->assertSee('data-share-url="'.$bundleShareUrl.'"', false)
            ->assertDontSee('data-share-url="'.$tenant->storefrontUrl(['id' => $draftBundle->id], 'combo').'"', false);

        $this->actingAs($admin)
            ->get("/{$tenant->id}/admin/bundles", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('data-share-url="'.$bundleShareUrl.'"', false);

        // 4. Generated URLs resolve publicly on the storefront without needing admin to open storefront first
        $this->get($productShareUrl)->assertOk()->assertSee('Active Soap');
        $this->get($collectionShareUrl)->assertOk();
        $this->get($bundleShareUrl)->assertOk()->assertSee('Gift Pack');
    }

    public function test_catalog_pages_compute_accurate_orders_carts_and_wishlist_analytics(): void
    {
        $tenant = Tenant::create(['name' => 'Metric Shop', 'plan' => 'pro', 'theme' => 'template_2']);
        $otherTenant = Tenant::create(['name' => 'Other Shop', 'plan' => 'pro', 'theme' => 'template_2']);
        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'type' => 'admin']);
        $buyer1 = User::factory()->create(['tenant_id' => $tenant->id, 'type' => 'user']);
        $buyer2 = User::factory()->create(['tenant_id' => $tenant->id, 'type' => 'user']);
        $foreignBuyer = User::factory()->create(['tenant_id' => $otherTenant->id, 'type' => 'user']);

        $collection = Collection::create(['tenant_id' => $tenant->id, 'name' => 'Soaps', 'slug' => 'soaps', 'status' => 1]);
        $product = Product::create(['tenant_id' => $tenant->id, 'collection_id' => $collection->id, 'title' => "Men's Rose Soap", 'status' => 'active']);
        $variant = ProductVariant::create(['product_id' => $product->id, 'size' => '50g', 'price' => 50, 'stock' => 20]);
        $bundle = Bundle::create(['tenant_id' => $tenant->id, 'title' => 'Combo 3x', 'slug' => 'combo-3x', 'type' => 'bundle', 'status' => 'active', 'total_price' => 140]);

        // 1 online order (2 units of product) + 1 POS order (3 units of product, 1 bundle) + 1 cancelled order (ignored)
        $onlineOrder = Order::create(['tenant_id' => $tenant->id, 'user_id' => $buyer1->id, 'order_number' => 'ORD-101', 'status' => 'pending', 'subtotal' => 100, 'total_amount' => 100, 'customer_name' => 'B1']);
        OrderItem::create(['order_id' => $onlineOrder->id, 'product_id' => $product->id, 'name' => 'Rose Soap', 'sku' => 'RS', 'quantity' => 2, 'price' => 50, 'total' => 100, 'type' => 'product']);

        $posOrder = Order::create(['tenant_id' => $tenant->id, 'order_number' => 'MH-POS-102', 'status' => 'delivered', 'subtotal' => 290, 'total_amount' => 290, 'customer_name' => 'Walk-in']);
        OrderItem::create(['order_id' => $posOrder->id, 'product_id' => $product->id, 'name' => 'Rose Soap', 'sku' => 'RS', 'quantity' => 3, 'price' => 50, 'total' => 150, 'type' => 'product']);
        OrderItem::create(['order_id' => $posOrder->id, 'bundle_id' => $bundle->id, 'name' => 'Combo 3x', 'sku' => 'CB', 'quantity' => 1, 'price' => 140, 'total' => 140, 'type' => 'bundle']);

        $cancelledOrder = Order::create(['tenant_id' => $tenant->id, 'order_number' => 'ORD-CANC', 'status' => 'cancelled', 'subtotal' => 500, 'total_amount' => 500, 'customer_name' => 'Canc']);
        OrderItem::create(['order_id' => $cancelledOrder->id, 'product_id' => $product->id, 'name' => 'Rose Soap', 'sku' => 'RS', 'quantity' => 10, 'price' => 50, 'total' => 500, 'type' => 'product']);

        // Active saved carts (2 carts, 4 units for product; 1 cart, 2 units for bundle)
        Cart::create(['tenant_id' => $tenant->id, 'user_id' => $buyer1->id, 'product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 1]);
        Cart::create(['tenant_id' => $tenant->id, 'user_id' => $buyer2->id, 'product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 3]);
        Cart::create(['tenant_id' => $tenant->id, 'user_id' => $buyer1->id, 'bundle_id' => $bundle->id, 'quantity' => 2]);

        // Cross-tenant cart must be ignored
        Cart::create(['tenant_id' => $otherTenant->id, 'user_id' => $foreignBuyer->id, 'product_id' => $product->id, 'quantity' => 99]);

        // Wishlists & published review
        Wishlist::create(['tenant_id' => $tenant->id, 'user_id' => $buyer1->id, 'product_id' => $product->id]);
        Review::create(['tenant_id' => $tenant->id, 'product_id' => $product->id, 'name' => 'B1', 'review' => 'Great!', 'rating' => 5, 'status' => 'published']);

        // Verify Products analytics map & dropdown
        $this->actingAs($admin)->get("/{$tenant->id}/admin/products")
            ->assertOk()
            ->assertSee('id="adminAnalyticsDropdown"', false)
            ->assertSee('admin-analytics-btn', false)
            ->assertViewHas('analyticsMap', function ($map) use ($product) {
                $row = $map[$product->id] ?? null;

                return $row
                    && $row['orders'] === 2
                    && $row['online_orders'] === 1
                    && $row['pos_orders'] === 1
                    && $row['units_sold'] === 5
                    && $row['revenue'] === 250.0
                    && $row['carts'] === 2
                    && $row['cart_qty'] === 4
                    && $row['wishlists'] === 1
                    && $row['reviews_count'] === 1
                    && $row['avg_rating'] === 5.0;
            });

        // Verify Collections analytics map & dropdown
        $this->actingAs($admin)->get("/{$tenant->id}/admin/collections")
            ->assertOk()
            ->assertSee('id="adminAnalyticsDropdown"', false)
            ->assertViewHas('analyticsMap', function ($map) use ($collection) {
                $row = $map[$collection->id] ?? null;

                return $row
                    && $row['orders'] === 2
                    && $row['units_sold'] === 5
                    && $row['revenue'] === 250.0
                    && $row['carts'] === 2
                    && $row['cart_qty'] === 4
                    && $row['wishlists'] === 1;
            });

        // Verify Bundles analytics map & dropdown
        $this->actingAs($admin)->get("/{$tenant->id}/admin/bundles")
            ->assertOk()
            ->assertSee('id="adminAnalyticsDropdown"', false)
            ->assertViewHas('analyticsMap', function ($map) use ($bundle) {
                $row = $map[$bundle->id] ?? null;

                return $row
                    && $row['orders'] === 1
                    && $row['pos_orders'] === 1
                    && $row['units_sold'] === 1
                    && $row['revenue'] === 140.0
                    && $row['carts'] === 1
                    && $row['cart_qty'] === 2;
            });
    }
}
