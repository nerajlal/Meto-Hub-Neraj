<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\ManualOrderStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PosBillingController extends Controller
{
    /** Show the offline counter POS billing screen and recent counter bills. */
    public function index(Request $request)
    {
        $tenantId = (int) $request->attributes->get('resolved_tenant_id');

        $products = Product::where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->with([
                'variants' => fn ($query) => $query->orderBy('id'),
                'images',
                'collection:id,name',
            ])
            ->orderBy('title')
            ->get();

        $collections = Collection::where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get(['id', 'name']);

        $customers = User::where('tenant_id', $tenantId)
            ->where('type', 'user')
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        $recentBills = Order::where('tenant_id', $tenantId)
            ->where('order_number', 'like', 'MH-POS-%')
            ->withCount('items')
            ->latest()
            ->take(10)
            ->get();

        $catalog = $products->map(function (Product $product) {
            return [
                'id' => $product->id,
                'title' => $product->title,
                'collection_id' => $product->collection_id,
                'collection_name' => $product->collection?->name ?? 'Uncategorized',
                'continue_selling_when_out_of_stock' => (bool) $product->continue_selling_when_out_of_stock,
                'image_url' => $product->main_image_url,
                'variants' => $product->variants->map(fn ($variant) => [
                    'id' => $variant->id,
                    'size' => $variant->size,
                    'sku' => $variant->sku,
                    'price' => (float) ($variant->getRawOriginal('price') ?? $variant->price ?? 0),
                    'stock' => (int) $variant->stock,
                ])->values(),
            ];
        })->values();

        $lastBill = session('last_pos_order_id')
            ? Order::where('tenant_id', $tenantId)->find(session('last_pos_order_id'))
            : null;

        return view('admin.pos_billing.index', compact(
            'catalog',
            'collections',
            'customers',
            'recentBills',
            'lastBill'
        ));
    }

    /** Create an offline POS bill, reserve/deduct stock atomically, and return receipt details. */
    public function store(Request $request)
    {
        $tenantId = (int) $request->attributes->get('resolved_tenant_id');

        $validated = $request->validate([
            'customer_name' => 'nullable|string|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'payment_method' => 'required|in:cash,upi,card,bank_transfer',
            'payment_status' => 'nullable|in:paid,pending',
            'discount_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => [
                'required',
                Rule::exists('products', 'id')->where('tenant_id', $tenantId)->where('status', 'active'),
            ],
            'items.*.variant_id' => 'nullable|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'nullable|numeric|min:0',
        ]);

        $order = DB::transaction(function () use ($validated, $tenantId, $request) {
            $orderNumber = 'MH-POS-'.strtoupper((string) Str::ulid());
            $paymentStatus = $validated['payment_status'] ?? 'paid';
            $discountAmount = (float) ($validated['discount_amount'] ?? 0);
            $customerName = trim((string) ($validated['customer_name'] ?? '')) ?: 'Walk-in Customer';
            $customerPhone = trim((string) ($validated['customer_phone'] ?? '')) ?: null;

            $order = Order::create([
                'user_id' => null,
                'order_number' => $orderNumber,
                'status' => 'delivered',
                'payment_method' => $validated['payment_method'],
                'payment_status' => $paymentStatus,
                'subtotal' => 0,
                'shipping_cost' => 0,
                'discount_amount' => $discountAmount,
                'total_amount' => 0,
                'customer_name' => $customerName,
                'customer_email' => null,
                'customer_phone' => $customerPhone,
                'shipping_address' => null,
                'billing_address' => null,
                'notes' => $validated['notes'] ?? null,
                'placed_at' => now(),
                'tenant_id' => $tenantId,
            ]);

            if ($paymentStatus === 'paid') {
                $order->payment_recorded_at = now();
                $order->payment_recorded_by = $request->user()->id;
            }

            $subtotal = 0;
            $sortedItems = collect($validated['items'])->sortBy(
                fn ($item) => sprintf('%020d-%020d', $item['product_id'], $item['variant_id'] ?? 0)
            );

            foreach ($sortedItems as $itemData) {
                $product = Product::where('tenant_id', $tenantId)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->findOrFail($itemData['product_id']);

                $variant = app(ManualOrderStock::class)->select(
                    $product,
                    isset($itemData['variant_id']) && $itemData['variant_id'] !== '' ? (int) $itemData['variant_id'] : null,
                    (int) $itemData['quantity'],
                    true
                );

                $unitPrice = array_key_exists('price', $itemData) && $itemData['price'] !== null && $itemData['price'] !== ''
                    ? (float) $itemData['price']
                    : (float) ($variant->getRawOriginal('price') ?? $variant->price ?? 0);

                $lineTotal = $unitPrice * (int) $itemData['quantity'];
                $subtotal += $lineTotal;

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'name' => $product->title,
                    'sku' => $variant->sku ?: $product->title,
                    'quantity' => (int) $itemData['quantity'],
                    'price' => $unitPrice,
                    'total' => $lineTotal,
                    'size' => $variant->size,
                    'type' => 'product',
                    'options' => [
                        'manual_stock' => ['variant_id' => $variant->id, 'reserved' => true],
                        'channel' => 'pos',
                    ],
                ]);
            }

            $order->subtotal = $subtotal;
            $order->total_amount = max(0, $subtotal - $discountAmount);
            $order->save();

            return $order;
        }, 3);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'print_url' => route('admin.orders.print', ['tenant' => $tenantId, 'id' => $order->id, 'document' => 'invoice']),
                'show_url' => route('admin.orders.show', ['tenant' => $tenantId, 'id' => $order->id]),
            ]);
        }

        return redirect()
            ->route('admin.pos-billing', ['tenant' => $tenantId])
            ->with('success', "Bill {$order->order_number} completed and stock updated.")
            ->with('last_pos_order_id', $order->id);
    }
}
