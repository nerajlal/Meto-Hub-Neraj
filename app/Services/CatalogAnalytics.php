<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\OrderItem;
use App\Models\Review;
use App\Models\Wishlist;
use Illuminate\Support\Facades\DB;

class CatalogAnalytics
{
    /** Compute aggregated order, cart, wishlist, review, and stock stats for a page of products. */
    public function forProducts(iterable $products, int $tenantId): array
    {
        $collection = collect($products);
        $ids = $collection->pluck('id')->filter()->values()->all();
        if ($ids === []) {
            return [];
        }

        $orderStats = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.tenant_id', $tenantId)
            ->where('orders.status', '!=', 'cancelled')
            ->whereIn('order_items.product_id', $ids)
            ->groupBy('order_items.product_id')
            ->select([
                'order_items.product_id as item_id',
                DB::raw('COUNT(DISTINCT order_items.order_id) as orders_count'),
                DB::raw("COUNT(DISTINCT CASE WHEN orders.order_number LIKE 'MH-POS-%' THEN order_items.order_id END) as pos_orders_count"),
                DB::raw('COALESCE(SUM(order_items.quantity), 0) as units_sold'),
                DB::raw('COALESCE(SUM(order_items.total), 0) as revenue'),
            ])
            ->get()
            ->keyBy('item_id');

        $cartStats = Cart::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('product_id', $ids)
            ->groupBy('product_id')
            ->select([
                'product_id as item_id',
                DB::raw('COUNT(*) as carts_count'),
                DB::raw('COALESCE(SUM(quantity), 0) as cart_qty'),
            ])
            ->get()
            ->keyBy('item_id');

        $wishlistStats = Wishlist::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('product_id', $ids)
            ->groupBy('product_id')
            ->select([
                'product_id as item_id',
                DB::raw('COUNT(*) as wishlists_count'),
            ])
            ->get()
            ->keyBy('item_id');

        $reviewStats = Review::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', 'published')
            ->whereIn('product_id', $ids)
            ->groupBy('product_id')
            ->select([
                'product_id as item_id',
                DB::raw('COUNT(*) as reviews_count'),
                DB::raw('AVG(rating) as avg_rating'),
            ])
            ->get()
            ->keyBy('item_id');

        $map = [];
        foreach ($collection as $product) {
            $id = $product->id;
            $ordersRow = $orderStats->get($id);
            $cartRow = $cartStats->get($id);
            $wishlistRow = $wishlistStats->get($id);
            $reviewRow = $reviewStats->get($id);

            $ordersCount = (int) ($ordersRow->orders_count ?? 0);
            $posOrders = (int) ($ordersRow->pos_orders_count ?? 0);

            $map[$id] = [
                'type' => 'Product',
                'title' => $product->title,
                'status' => ucfirst((string) $product->status),
                'orders' => $ordersCount,
                'online_orders' => max(0, $ordersCount - $posOrders),
                'pos_orders' => $posOrders,
                'units_sold' => (int) ($ordersRow->units_sold ?? 0),
                'revenue' => round((float) ($ordersRow->revenue ?? 0), 2),
                'carts' => (int) ($cartRow->carts_count ?? 0),
                'cart_qty' => (int) ($cartRow->cart_qty ?? 0),
                'wishlists' => (int) ($wishlistRow->wishlists_count ?? 0),
                'stock' => (int) $product->variants->sum('stock'),
                'reviews_count' => (int) ($reviewRow->reviews_count ?? 0),
                'avg_rating' => $reviewRow && $reviewRow->avg_rating !== null ? round((float) $reviewRow->avg_rating, 1) : null,
            ];
        }

        return $map;
    }

    /** Compute aggregated order, cart, and wishlist stats for a page of collections. */
    public function forCollections(iterable $collections, int $tenantId): array
    {
        $list = collect($collections);
        if ($list->isEmpty()) {
            return [];
        }

        $regularIds = $list->reject->isOfferCollection()->pluck('id')->filter()->values()->all();
        $offerIds = $list->filter->isOfferCollection()->pluck('id')->filter()->values()->all();

        $regularOrders = $regularIds === [] ? collect() : OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.tenant_id', $tenantId)
            ->where('orders.status', '!=', 'cancelled')
            ->whereIn('products.collection_id', $regularIds)
            ->groupBy('products.collection_id')
            ->select([
                'products.collection_id as item_id',
                DB::raw('COUNT(DISTINCT order_items.order_id) as orders_count'),
                DB::raw("COUNT(DISTINCT CASE WHEN orders.order_number LIKE 'MH-POS-%' THEN order_items.order_id END) as pos_orders_count"),
                DB::raw('COALESCE(SUM(order_items.quantity), 0) as units_sold'),
                DB::raw('COALESCE(SUM(order_items.total), 0) as revenue'),
            ])
            ->get()
            ->keyBy('item_id');

        $regularCarts = $regularIds === [] ? collect() : Cart::withoutGlobalScopes()
            ->join('products', 'products.id', '=', 'carts.product_id')
            ->where('carts.tenant_id', $tenantId)
            ->whereIn('products.collection_id', $regularIds)
            ->groupBy('products.collection_id')
            ->select([
                'products.collection_id as item_id',
                DB::raw('COUNT(*) as carts_count'),
                DB::raw('COALESCE(SUM(carts.quantity), 0) as cart_qty'),
            ])
            ->get()
            ->keyBy('item_id');

        $regularWishlists = $regularIds === [] ? collect() : Wishlist::query()
            ->join('products', 'products.id', '=', 'wishlists.product_id')
            ->where('wishlists.tenant_id', $tenantId)
            ->whereIn('products.collection_id', $regularIds)
            ->groupBy('products.collection_id')
            ->select([
                'products.collection_id as item_id',
                DB::raw('COUNT(*) as wishlists_count'),
            ])
            ->get()
            ->keyBy('item_id');

        $offerOrders = $offerIds === [] ? collect() : OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('bundles', 'bundles.id', '=', 'order_items.bundle_id')
            ->where('orders.tenant_id', $tenantId)
            ->where('orders.status', '!=', 'cancelled')
            ->whereIn('bundles.collection_id', $offerIds)
            ->groupBy('bundles.collection_id')
            ->select([
                'bundles.collection_id as item_id',
                DB::raw('COUNT(DISTINCT order_items.order_id) as orders_count'),
                DB::raw("COUNT(DISTINCT CASE WHEN orders.order_number LIKE 'MH-POS-%' THEN order_items.order_id END) as pos_orders_count"),
                DB::raw('COALESCE(SUM(order_items.quantity), 0) as units_sold'),
                DB::raw('COALESCE(SUM(order_items.total), 0) as revenue'),
            ])
            ->get()
            ->keyBy('item_id');

        $offerCarts = $offerIds === [] ? collect() : Cart::withoutGlobalScopes()
            ->join('bundles', 'bundles.id', '=', 'carts.bundle_id')
            ->where('carts.tenant_id', $tenantId)
            ->whereIn('bundles.collection_id', $offerIds)
            ->groupBy('bundles.collection_id')
            ->select([
                'bundles.collection_id as item_id',
                DB::raw('COUNT(*) as carts_count'),
                DB::raw('COALESCE(SUM(carts.quantity), 0) as cart_qty'),
            ])
            ->get()
            ->keyBy('item_id');

        $map = [];
        foreach ($list as $collection) {
            $id = $collection->id;
            $isOffer = $collection->isOfferCollection();
            $ordersRow = $isOffer ? $offerOrders->get($id) : $regularOrders->get($id);
            $cartRow = $isOffer ? $offerCarts->get($id) : $regularCarts->get($id);
            $wishlistRow = $isOffer ? null : $regularWishlists->get($id);

            $ordersCount = (int) ($ordersRow->orders_count ?? 0);
            $posOrders = (int) ($ordersRow->pos_orders_count ?? 0);

            $map[$id] = [
                'type' => 'Collection',
                'title' => $collection->name,
                'status' => $collection->status ? 'Active' : 'Draft',
                'orders' => $ordersCount,
                'online_orders' => max(0, $ordersCount - $posOrders),
                'pos_orders' => $posOrders,
                'units_sold' => (int) ($ordersRow->units_sold ?? 0),
                'revenue' => round((float) ($ordersRow->revenue ?? 0), 2),
                'carts' => (int) ($cartRow->carts_count ?? 0),
                'cart_qty' => (int) ($cartRow->cart_qty ?? 0),
                'wishlists' => (int) ($wishlistRow->wishlists_count ?? 0),
                'catalog_count' => $isOffer ? (int) ($collection->bundles_count ?? 0) : (int) ($collection->products_count ?? 0),
                'catalog_label' => $isOffer ? 'Offers' : 'Products',
            ];
        }

        return $map;
    }

    /** Compute aggregated order and cart stats for a page of bundles. */
    public function forBundles(iterable $bundles, int $tenantId): array
    {
        $list = collect($bundles);
        $ids = $list->pluck('id')->filter()->values()->all();
        if ($ids === []) {
            return [];
        }

        $orderStats = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.tenant_id', $tenantId)
            ->where('orders.status', '!=', 'cancelled')
            ->whereIn('order_items.bundle_id', $ids)
            ->groupBy('order_items.bundle_id')
            ->select([
                'order_items.bundle_id as item_id',
                DB::raw('COUNT(DISTINCT order_items.order_id) as orders_count'),
                DB::raw("COUNT(DISTINCT CASE WHEN orders.order_number LIKE 'MH-POS-%' THEN order_items.order_id END) as pos_orders_count"),
                DB::raw('COALESCE(SUM(order_items.quantity), 0) as units_sold'),
                DB::raw('COALESCE(SUM(order_items.total), 0) as revenue'),
            ])
            ->get()
            ->keyBy('item_id');

        $cartStats = Cart::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('bundle_id', $ids)
            ->groupBy('bundle_id')
            ->select([
                'bundle_id as item_id',
                DB::raw('COUNT(*) as carts_count'),
                DB::raw('COALESCE(SUM(quantity), 0) as cart_qty'),
            ])
            ->get()
            ->keyBy('item_id');

        $map = [];
        foreach ($list as $bundle) {
            $id = $bundle->id;
            $ordersRow = $orderStats->get($id);
            $cartRow = $cartStats->get($id);

            $ordersCount = (int) ($ordersRow->orders_count ?? 0);
            $posOrders = (int) ($ordersRow->pos_orders_count ?? 0);

            $map[$id] = [
                'type' => ucfirst((string) ($bundle->type ?: 'Bundle')),
                'title' => $bundle->title,
                'status' => ucfirst((string) $bundle->status),
                'orders' => $ordersCount,
                'online_orders' => max(0, $ordersCount - $posOrders),
                'pos_orders' => $posOrders,
                'units_sold' => (int) ($ordersRow->units_sold ?? 0),
                'revenue' => round((float) ($ordersRow->revenue ?? 0), 2),
                'carts' => (int) ($cartRow->carts_count ?? 0),
                'cart_qty' => (int) ($cartRow->cart_qty ?? 0),
                'products_count' => $bundle->products->count(),
            ];
        }

        return $map;
    }
}
