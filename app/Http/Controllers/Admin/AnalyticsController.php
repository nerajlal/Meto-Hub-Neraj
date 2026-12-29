<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    private function normalizeChannel(?string $channel): string
    {
        return in_array($channel, ['all', 'online', 'offline'], true) ? $channel : 'all';
    }

    private function channelLabel(string $channel): string
    {
        return match ($channel) {
            'online' => 'Online Orders',
            'offline' => 'Offline (POS)',
            default => 'All Channels',
        };
    }

    private function applyChannelScope($query, string $channel)
    {
        return match ($channel) {
            'offline' => $query->where('order_number', 'like', 'MH-POS-%'),
            'online' => $query->where('order_number', 'not like', 'MH-POS-%'),
            default => $query,
        };
    }

    private function isOfflineOrder(Order $order): bool
    {
        return str_starts_with((string) $order->order_number, 'MH-POS-');
    }

    private function summarizeChannel(SupportCollection $current, SupportCollection $previous, float $combinedSales): array
    {
        $sales = (float) $current->sum('total_amount');
        $orders = $current->count();
        $aov = $orders > 0 ? $sales / $orders : 0.0;

        $prevSales = (float) $previous->sum('total_amount');
        $prevOrders = $previous->count();
        $prevAov = $prevOrders > 0 ? $prevSales / $prevOrders : 0.0;

        return [
            'sales' => $sales,
            'orders' => $orders,
            'aov' => $aov,
            'share' => $combinedSales > 0 ? round(($sales / $combinedSales) * 100, 1) : 0.0,
            'sales_growth' => $this->calculateGrowth($sales, $prevSales),
            'orders_growth' => $this->calculateGrowth($orders, $prevOrders),
            'aov_growth' => $this->calculateGrowth($aov, $prevAov),
        ];
    }

    public function index(Request $request)
    {
        $tenantId = (int) ($request->attributes->get('resolved_tenant_id')
            ?? auth()->user()->tenant_id
            ?? session('active_tenant_id')
            ?? 1);

        $period = $request->get('period', '30_days');
        $channel = $this->normalizeChannel($request->get('channel', 'all'));
        $channelLabel = $this->channelLabel($channel);

        $startDate = match ($period) {
            '7_days' => now()->subDays(7),
            '30_days' => now()->subDays(30),
            '90_days' => now()->subDays(90),
            'year' => now()->subYear(),
            default => now()->subDays(30),
        };

        $previousStartDate = match ($period) {
            '7_days' => now()->subDays(14),
            '30_days' => now()->subDays(60),
            '90_days' => now()->subDays(180),
            'year' => now()->subYears(2),
            default => now()->subDays(60),
        };

        $previousEndDate = $startDate->copy();

        // Fetch all active orders in both windows so we can show both filtered metrics and the Online vs Offline split.
        $allCurrentOrders = Order::where('tenant_id', $tenantId)
            ->where('created_at', '>=', $startDate)
            ->whereNotIn('status', ['cancelled'])
            ->get();

        $allPreviousOrders = Order::where('tenant_id', $tenantId)
            ->where('created_at', '>=', $previousStartDate)
            ->where('created_at', '<', $previousEndDate)
            ->whereNotIn('status', ['cancelled'])
            ->get();

        $combinedSales = (float) $allCurrentOrders->sum('total_amount');

        $onlineStats = $this->summarizeChannel(
            $allCurrentOrders->reject(fn (Order $o) => $this->isOfflineOrder($o)),
            $allPreviousOrders->reject(fn (Order $o) => $this->isOfflineOrder($o)),
            $combinedSales
        );

        $offlineStats = $this->summarizeChannel(
            $allCurrentOrders->filter(fn (Order $o) => $this->isOfflineOrder($o)),
            $allPreviousOrders->filter(fn (Order $o) => $this->isOfflineOrder($o)),
            $combinedSales
        );

        $currentOrders = match ($channel) {
            'online' => $allCurrentOrders->reject(fn (Order $o) => $this->isOfflineOrder($o)),
            'offline' => $allCurrentOrders->filter(fn (Order $o) => $this->isOfflineOrder($o)),
            default => $allCurrentOrders,
        };

        $previousOrders = match ($channel) {
            'online' => $allPreviousOrders->reject(fn (Order $o) => $this->isOfflineOrder($o)),
            'offline' => $allPreviousOrders->filter(fn (Order $o) => $this->isOfflineOrder($o)),
            default => $allPreviousOrders,
        };

        $totalSales = (float) $currentOrders->sum('total_amount');
        $totalOrders = $currentOrders->count();
        $avgOrderValue = $totalOrders > 0 ? $totalSales / $totalOrders : 0.0;

        $prevTotalSales = (float) $previousOrders->sum('total_amount');
        $prevTotalOrders = $previousOrders->count();
        $prevAvgOrderValue = $prevTotalOrders > 0 ? $prevTotalSales / $prevTotalOrders : 0.0;

        $salesGrowth = $this->calculateGrowth($totalSales, $prevTotalSales);
        $ordersGrowth = $this->calculateGrowth($totalOrders, $prevTotalOrders);
        $aovGrowth = $this->calculateGrowth($avgOrderValue, $prevAvgOrderValue);

        // Top Products scoped to period + selected channel
        $topProducts = OrderItem::select('product_id', 'name', DB::raw('SUM(quantity) as total_qty'), DB::raw('SUM(total) as total_revenue'))
            ->whereHas('order', function ($q) use ($tenantId, $startDate, $channel) {
                $q->where('tenant_id', $tenantId)
                    ->where('created_at', '>=', $startDate)
                    ->whereNotIn('status', ['cancelled']);
                $this->applyChannelScope($q, $channel);
            })
            ->whereNotNull('product_id')
            ->groupBy('product_id', 'name')
            ->orderByDesc('total_qty')
            ->with(['product.images'])
            ->limit(5)
            ->get();

        // Store Overview & Inventory Health Stats
        $totalProducts = Product::where('tenant_id', $tenantId)->where('status', 'active')->count();
        $totalCollections = Collection::where('tenant_id', $tenantId)->where('status', 1)->count();
        $totalCustomers = User::where('tenant_id', $tenantId)->where('type', '!=', 'admin')->count();

        $variantBase = ProductVariant::whereHas('product', fn ($q) => $q->where('tenant_id', $tenantId));
        $totalInventory = (clone $variantBase)->sum('stock');
        $inStockCount = (clone $variantBase)->where('stock', '>', 10)->count();
        $lowStockCount = (clone $variantBase)->where('stock', '>', 0)->where('stock', '<=', 10)->count();
        $outOfStockCount = (clone $variantBase)->where('stock', 0)->count();

        // Order Status Breakdown scoped to selected channel
        $statusQuery = Order::where('tenant_id', $tenantId);
        $this->applyChannelScope($statusQuery, $channel);
        $orderStatusBreakdown = $statusQuery->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        $periodLabel = match ($period) {
            '7_days' => 'Last 7 days',
            '30_days' => 'Last 30 days',
            '90_days' => 'Last 90 days',
            'year' => 'Last Year',
            default => 'Last 30 days',
        };

        return view('admin.analytics', compact(
            'totalSales',
            'totalOrders',
            'avgOrderValue',
            'salesGrowth',
            'ordersGrowth',
            'aovGrowth',
            'onlineStats',
            'offlineStats',
            'channel',
            'channelLabel',
            'topProducts',
            'period',
            'periodLabel',
            'totalProducts',
            'totalCollections',
            'totalCustomers',
            'totalInventory',
            'inStockCount',
            'lowStockCount',
            'outOfStockCount',
            'orderStatusBreakdown'
        ));
    }

    public function show(Request $request, string $type)
    {
        abort_unless(in_array($type, ['sales', 'orders', 'aov', 'sessions'], true), 404);

        $tenantId = (int) ($request->attributes->get('resolved_tenant_id')
            ?? auth()->user()->tenant_id
            ?? session('active_tenant_id')
            ?? 1);

        $channel = $this->normalizeChannel($request->get('channel', 'all'));
        $channelLabel = $this->channelLabel($channel);

        $titles = [
            'sales' => 'Total Sales',
            'orders' => 'Total Orders',
            'aov' => 'Average Order Value',
            'sessions' => 'Online Store Sessions',
        ];

        $allOrders = Order::where('tenant_id', $tenantId)
            ->where('created_at', '>=', now()->subDays(30))
            ->where('status', '!=', 'cancelled')
            ->get();

        $orders = match ($channel) {
            'online' => $allOrders->reject(fn (Order $o) => $this->isOfflineOrder($o)),
            'offline' => $allOrders->filter(fn (Order $o) => $this->isOfflineOrder($o)),
            default => $allOrders,
        };

        $money = in_array($type, ['sales', 'aov'], true);
        $metric = match ($type) {
            'sales' => (float) $orders->sum('total_amount'),
            'orders' => $orders->count(),
            'aov' => $orders->count() ? (float) ($orders->sum('total_amount') / $orders->count()) : 0.0,
            default => null,
        };

        $daily = $type === 'sessions' ? collect() : $orders->groupBy(fn ($order) => $order->created_at->toDateString())
            ->map(function ($rows, $date) use ($type) {
                $onlineRows = $rows->reject(fn (Order $o) => $this->isOfflineOrder($o));
                $offlineRows = $rows->filter(fn (Order $o) => $this->isOfflineOrder($o));

                $compute = fn (SupportCollection $subset) => match ($type) {
                    'sales' => (float) $subset->sum('total_amount'),
                    'orders' => $subset->count(),
                    default => $subset->count() ? (float) ($subset->sum('total_amount') / $subset->count()) : 0.0,
                };

                return [
                    'date' => $date,
                    'value' => $compute($rows),
                    'online_value' => $compute($onlineRows),
                    'offline_value' => $compute($offlineRows),
                ];
            })->sortKeysDesc();

        return view('admin.analytics.report', [
            'type' => $type,
            'title' => $titles[$type],
            'metric' => $metric,
            'money' => $money,
            'daily' => $daily,
            'channel' => $channel,
            'channelLabel' => $channelLabel,
        ]);
    }

    private function calculateGrowth($current, $previous)
    {
        if ($previous == 0) {
            return $current > 0 ? 100 : 0;
        }

        return (($current - $previous) / $previous) * 100;
    }

    public function export(Request $request)
    {
        $tenantId = (int) ($request->attributes->get('resolved_tenant_id')
            ?? auth()->user()->tenant_id
            ?? session('active_tenant_id')
            ?? 1);

        $period = $request->get('period', '30_days');
        $channel = $this->normalizeChannel($request->get('channel', 'all'));
        $channelLabel = $this->channelLabel($channel);

        $startDate = match ($period) {
            '7_days' => now()->subDays(7),
            '30_days' => now()->subDays(30),
            '90_days' => now()->subDays(90),
            'year' => now()->subYear(),
            default => now()->subDays(30),
        };

        $allCurrentOrders = Order::where('tenant_id', $tenantId)
            ->where('created_at', '>=', $startDate)
            ->whereNotIn('status', ['cancelled'])
            ->get();

        $onlineOrders = $allCurrentOrders->reject(fn (Order $o) => $this->isOfflineOrder($o));
        $offlineOrders = $allCurrentOrders->filter(fn (Order $o) => $this->isOfflineOrder($o));

        $currentOrders = match ($channel) {
            'online' => $onlineOrders,
            'offline' => $offlineOrders,
            default => $allCurrentOrders,
        };

        $totalSales = (float) $currentOrders->sum('total_amount');
        $totalOrders = $currentOrders->count();
        $avgOrderValue = $totalOrders > 0 ? $totalSales / $totalOrders : 0.0;

        $topProducts = OrderItem::select('product_id', 'name', DB::raw('SUM(quantity) as total_qty'), DB::raw('SUM(total) as total_revenue'))
            ->whereHas('order', function ($q) use ($tenantId, $startDate, $channel) {
                $q->where('tenant_id', $tenantId)
                    ->where('created_at', '>=', $startDate)
                    ->whereNotIn('status', ['cancelled']);
                $this->applyChannelScope($q, $channel);
            })
            ->whereNotNull('product_id')
            ->groupBy('product_id', 'name')
            ->orderByDesc('total_qty')
            ->limit(50)
            ->get();

        $totalProducts = Product::where('tenant_id', $tenantId)->where('status', 'active')->count();
        $totalCustomers = User::where('tenant_id', $tenantId)->where('type', '!=', 'admin')->count();
        $totalInventory = ProductVariant::whereHas('product', fn ($q) => $q->where('tenant_id', $tenantId))->sum('stock');

        $statusQuery = Order::where('tenant_id', $tenantId);
        $this->applyChannelScope($statusQuery, $channel);
        $orderStatusBreakdown = $statusQuery->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        $fileName = 'analytics_report_' . $channel . '_' . $period . '_' . date('Y_m_d') . '.csv';

        $headers = [
            'Content-type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=$fileName",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($period, $channelLabel, $totalSales, $totalOrders, $avgOrderValue, $onlineOrders, $offlineOrders, $topProducts, $totalProducts, $totalCustomers, $totalInventory, $orderStatusBreakdown) {
            $file = fopen('php://output', 'w');

            fputcsv($file, ['ANALYTICS REPORT', 'Period: ' . $period, 'Channel: ' . $channelLabel]);
            fputcsv($file, []);
            fputcsv($file, ['SUMMARY METRICS']);
            fputcsv($file, ['Total Sales', 'Total Orders', 'Average Order Value']);
            fputcsv($file, [$totalSales, $totalOrders, round($avgOrderValue, 2)]);
            fputcsv($file, []);

            $onlineSales = (float) $onlineOrders->sum('total_amount');
            $onlineCount = $onlineOrders->count();
            $offlineSales = (float) $offlineOrders->sum('total_amount');
            $offlineCount = $offlineOrders->count();

            fputcsv($file, ['ONLINE VS OFFLINE BREAKDOWN']);
            fputcsv($file, ['Channel', 'Sales', 'Orders', 'Average Order Value']);
            fputcsv($file, ['Online Orders', $onlineSales, $onlineCount, $onlineCount > 0 ? round($onlineSales / $onlineCount, 2) : 0]);
            fputcsv($file, ['Offline (POS)', $offlineSales, $offlineCount, $offlineCount > 0 ? round($offlineSales / $offlineCount, 2) : 0]);
            fputcsv($file, []);

            fputcsv($file, ['STORE OVERVIEW']);
            fputcsv($file, ['Active Products', 'Total Customers', 'Total Inventory Stock']);
            fputcsv($file, [$totalProducts, $totalCustomers, $totalInventory]);
            fputcsv($file, []);

            fputcsv($file, ['ORDER STATUS BREAKDOWN']);
            fputcsv($file, ['Status', 'Count']);
            foreach ($orderStatusBreakdown as $status => $count) {
                fputcsv($file, [ucfirst($status), $count]);
            }
            fputcsv($file, []);

            fputcsv($file, ['TOP PERFORMING PRODUCTS']);
            fputcsv($file, ['Product Name', 'Quantity Sold', 'Total Revenue Generated']);
            foreach ($topProducts as $product) {
                fputcsv($file, [$product->name, $product->total_qty, $product->total_revenue]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
