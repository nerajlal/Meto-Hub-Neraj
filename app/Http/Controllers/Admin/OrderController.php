<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\DeliveryPartner;

class OrderController extends Controller
{
    private function applyFilters($query, Request $request)
    {
        if ($request->has('status') && $request->status != 'all') {
            $query->where('status', $request->status);
        }

        $dateFilter = $request->input('date_filter', 'this_month'); // Default to this month

        switch ($dateFilter) {
            case 'today':
                $query->whereDate('created_at', \Carbon\Carbon::today());
                break;
            case 'this_week':
                $query->whereBetween('created_at', [\Carbon\Carbon::now()->startOfWeek(), \Carbon\Carbon::now()->endOfWeek()]);
                break;
            case 'this_month':
                $query->whereBetween('created_at', [\Carbon\Carbon::now()->startOfMonth(), \Carbon\Carbon::now()->endOfMonth()]);
                break;
            case 'this_year':
                $query->whereBetween('created_at', [\Carbon\Carbon::now()->startOfYear(), \Carbon\Carbon::now()->endOfYear()]);
                break;
            case 'custom':
                if ($request->filled('start_date') && $request->filled('end_date')) {
                    $start = \Carbon\Carbon::parse($request->start_date)->startOfDay();
                    $end = \Carbon\Carbon::parse($request->end_date)->endOfDay();
                    $query->whereBetween('created_at', [$start, $end]);
                }
                break;
            case 'all':
            default:
                // No date filter for 'all'
                break;
        }

        return $query;
    }

    public function index(Request $request)
    {
        $query = Order::with('user')->withCount('items')->latest();

        $query = $this->applyFilters($query, $request);

        $orders = $query->paginate(20)->withQueryString();
        
        return view('admin.orders', compact('orders'));
    }

    public function show($id)
    {
        $order = Order::with(['items.product', 'items.bundle.products.variants', 'user', 'deliveryPartner'])->findOrFail($id);
        $deliveryPartners = DeliveryPartner::where('status', true)->orderBy('is_default', 'desc')->get();
        
        return view('admin.orders.show', compact('order', 'deliveryPartners'));
    }

    public function updateStatus(Request $request, $id)
    {
        $order = Order::findOrFail($id);
        $validated = $request->validate([
            'status' => 'required|in:pending,processing,shipped,delivered,cancelled',
            'tracking_id' => 'nullable|string|max:255',
            'delivery_partner_id' => ['nullable', \Illuminate\Validation\Rule::exists('delivery_partners', 'id')->where('tenant_id', $order->tenant_id)],
        ]);
        \Illuminate\Support\Facades\DB::transaction(function () use ($id, $validated) {
            $order = Order::lockForUpdate()->findOrFail($id);
            app(\App\Services\ManualOrderStock::class)->transition($order, $validated['status']);
            $order->status = $validated['status'];
            if ($validated['status'] === 'shipped') {
                $order->tracking_number = $validated['tracking_id'] ?? $order->tracking_number;
                $order->delivery_partner_id = $validated['delivery_partner_id'] ?? $order->delivery_partner_id;
            }
            $order->save();
            app(\App\Services\CustomerShipmentNotifications::class)->record($order);
        }, 3);

        return response()->json(['success' => true, 'message' => 'Order status updated successfully']);
    }

    public function assignDelivery(Request $request, $id)
    {
        $validated = $request->validate([
            'delivery_partner_id' => 'required|exists:users,id',
        ]);

        $order = Order::findOrFail($id);
        
        // Ensure the assigned user is actually a delivery boy
        $deliveryBoy = \App\Models\User::where('type', 'delivery_boy')->findOrFail($validated['delivery_partner_id']);
        
        $order->delivery_boy_id = $deliveryBoy->id;
        $order->save();

        return redirect()->back()->with('success', 'Order assigned to ' . $deliveryBoy->name . ' successfully.');
    }

    public function markPaid(Request $request, $id)
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $id) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_if($order->status === 'cancelled', 422, 'Cancelled orders cannot be marked as paid.');
            if ($order->payment_status !== 'paid') {
                $order->payment_status = 'paid';
                $order->payment_recorded_at = now();
                $order->payment_recorded_by = $request->user()->id;
                $order->save();
            }
        });
        return back()->with('success', 'Payment recorded. No money was charged or transferred.');
    }

    public function print(Request $request, $id)
    {
        $order = Order::with(['items', 'tenant'])->findOrFail($id);
        $document = $request->query('document', 'label');
        abort_unless(in_array($document, ['label', 'invoice'], true), 404);
        return response()->view('admin.orders.print', compact('order', 'document'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function create()
    {
        $customers = \App\Models\User::where('type', 'user')->orderBy('name', 'asc')->get();
        $products = \App\Models\Product::where('status', 'active')->with('variants')->orderBy('title', 'asc')->get();
        
        return view('admin.orders.create', compact('customers', 'products'));
    }

    public function store(Request $request)
    {
        $tenantId = (int) $request->attributes->get('resolved_tenant_id');
        $validated = $request->validate([
            'customer_type' => 'required|in:existing,new',
            'user_id' => ['required_if:customer_type,existing', 'nullable', \Illuminate\Validation\Rule::exists('users', 'id')->where('tenant_id', $tenantId)->where('type', 'user')],
            'customer_name' => 'required|string|max:255',
            'customer_email' => 'nullable|email|max:255',
            'customer_phone' => 'required|string|max:20',
            
            // Shipping Address (optional)
            'shipping_address_line1' => 'nullable|string|max:255',
            'shipping_address_line2' => 'nullable|string|max:255',
            'shipping_city' => 'nullable|string|max:100',
            'shipping_state' => 'nullable|string|max:100',
            'shipping_postal_code' => 'nullable|string|max:20',
            'shipping_country' => 'nullable|string|max:100',

            // Billing Address (optional)
            'billing_address_line1' => 'nullable|string|max:255',
            'billing_address_line2' => 'nullable|string|max:255',
            'billing_city' => 'nullable|string|max:100',
            'billing_state' => 'nullable|string|max:100',
            'billing_postal_code' => 'nullable|string|max:20',
            'billing_country' => 'nullable|string|max:100',

            'payment_status' => 'required|in:pending,paid',
            'payment_method' => 'required|string|max:50',
            'status' => 'required|in:pending,processing,shipped,delivered,cancelled',
            'shipping_cost' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
            'delivery_date' => 'nullable|date',
            'delivery_time_slot' => 'nullable|string|max:100',
            
            // Items
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['required', \Illuminate\Validation\Rule::exists('products', 'id')->where('tenant_id', $tenantId)->where('status', 'active')],
            'items.*.variant_id' => 'nullable|exists:product_variants,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
        ]);

        \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $tenantId) {
            $orderNumber = 'MH-MAN-'.strtoupper((string) \Illuminate\Support\Str::ulid());

            $userId = $validated['customer_type'] === 'existing' ? $validated['user_id'] : null;

            $hasShipping = filled($validated['shipping_address_line1'] ?? null)
                || filled($validated['shipping_address_line2'] ?? null)
                || filled($validated['shipping_city'] ?? null)
                || filled($validated['shipping_state'] ?? null)
                || filled($validated['shipping_postal_code'] ?? null);

            $shippingAddress = $hasShipping ? [
                'address' => trim(($validated['shipping_address_line1'] ?? '') . (filled($validated['shipping_address_line2'] ?? null) ? ', ' . $validated['shipping_address_line2'] : ''), ', '),
                'city' => $validated['shipping_city'] ?? '',
                'state' => $validated['shipping_state'] ?? '',
                'postal_code' => $validated['shipping_postal_code'] ?? '',
                'country' => $validated['shipping_country'] ?? 'India',
            ] : null;

            $hasBilling = filled($validated['billing_address_line1'] ?? null)
                || filled($validated['billing_address_line2'] ?? null)
                || filled($validated['billing_city'] ?? null)
                || filled($validated['billing_state'] ?? null)
                || filled($validated['billing_postal_code'] ?? null);

            $billingAddress = $hasBilling ? [
                'address' => trim(($validated['billing_address_line1'] ?? '') . (filled($validated['billing_address_line2'] ?? null) ? ', ' . $validated['billing_address_line2'] : ''), ', '),
                'city' => $validated['billing_city'] ?? '',
                'state' => $validated['billing_state'] ?? '',
                'postal_code' => $validated['billing_postal_code'] ?? '',
                'country' => $validated['billing_country'] ?? 'India',
            ] : $shippingAddress;

            $subtotal = 0;
            foreach ($validated['items'] as $item) {
                $subtotal += $item['price'] * $item['quantity'];
            }

            $shippingCost = (float) ($validated['shipping_cost'] ?? 0);
            $discountAmount = (float) ($validated['discount_amount'] ?? 0);
            $totalAmount = max(0, $subtotal + $shippingCost - $discountAmount);

            $order = Order::create([
                'user_id' => $userId,
                'order_number' => $orderNumber,
                'status' => $validated['status'],
                'payment_method' => $validated['payment_method'],
                'payment_status' => $validated['payment_status'],
                'subtotal' => $subtotal,
                'shipping_cost' => $shippingCost,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
                'customer_name' => $validated['customer_name'],
                'customer_email' => $validated['customer_email'] ?? null,
                'customer_phone' => $validated['customer_phone'],
                'shipping_address' => $shippingAddress,
                'billing_address' => $billingAddress,
                'notes' => $validated['notes'] ?? null,
                'delivery_date' => $validated['delivery_date'] ?? null,
                'delivery_time_slot' => $validated['delivery_time_slot'] ?? null,
                'placed_at' => now(),
                'tenant_id' => $tenantId,
            ]);

            foreach (collect($validated['items'])->sortBy(fn ($item) => sprintf('%020d-%020d', $item['product_id'], $item['variant_id'] ?? 0)) as $itemData) {
                $product = \App\Models\Product::where('tenant_id', $tenantId)->where('status', 'active')->lockForUpdate()->findOrFail($itemData['product_id']);
                $reserved = $validated['status'] !== 'cancelled';
                $variant = app(\App\Services\ManualOrderStock::class)->select($product, isset($itemData['variant_id']) ? (int) $itemData['variant_id'] : null, (int) $itemData['quantity'], $reserved);
                
                \App\Models\OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'name' => $product->title,
                    'sku' => $variant ? $variant->sku : $product->title,
                    'quantity' => $itemData['quantity'],
                    'price' => $itemData['price'],
                    'total' => $itemData['price'] * $itemData['quantity'],
                    'size' => $variant->size,
                    'type' => 'product',
                    'options' => ['manual_stock' => ['variant_id' => $variant->id, 'reserved' => $reserved]],
                ]);
            }
            app(\App\Services\MerchantOrderNotifications::class)->record($order);
        }, 3);

        return redirect()->route('admin.orders', ['tenant' => $tenantId])->with('success', 'Order created successfully.');
    }

    public function export(Request $request)
    {
        $tenantId = session('active_tenant_id') ?? request()->route('tenant') ?? 1;

        $query = Order::with(['items', 'user'])->where('tenant_id', $tenantId)->latest();

        $query = $this->applyFilters($query, $request);

        $orders = $query->get();

        $fileName = 'orders_export_' . date('Y_m_d_H_i_s') . '.csv';
        
        $headers = array(
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=$fileName",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        );

        $columns = [
            'Order No', 'Date', 'Name', 'Email', 'Phone', 
            'Address', 'Shipping Method', 'Payment', 'Products', 'Order Total', 'Status', 'Payment Status'
        ];

        $callback = function() use($orders, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($orders as $order) {
                $productsList = $order->items->map(function ($item) {
                    $variant = $item->size ? " ({$item->size})" : '';
                    return "{$item->quantity} x {$item->name}{$variant}";
                })->implode("\n");

                $address = "";
                if (is_array($order->shipping_address)) {
                    $addressParts = [];
                    if (!empty($order->shipping_address['address'])) $addressParts[] = $order->shipping_address['address'];
                    if (!empty($order->shipping_address['city'])) $addressParts[] = $order->shipping_address['city'];
                    $address = implode(', ', $addressParts);
                }

                $row = [
                    $order->order_number,
                    $order->placed_at ? $order->placed_at->format('d/m/Y') : $order->created_at->format('d/m/Y'),
                    $order->customer_name,
                    $order->customer_email,
                    $order->customer_phone,
                    $address,
                    'Delivery',
                    ucwords(str_replace('_', ' ', $order->payment_method)),
                    $productsList,
                    $order->total_amount,
                    ucfirst($order->status),
                    $order->payment_status === 'paid' ? 'Paid' : '-'
                ];
                fputcsv($file, $row);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
