<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $query = $this->buildCustomerQuery($request);
        $customers = $query->paginate(10);

        return view('admin.customers', compact('customers'));
    }

    public function export(Request $request)
    {
        $customers = $this->buildCustomerQuery($request)->get();
        $fileName = 'customers_export_' . date('Y_m_d_H_i_s') . '.csv';

        $headers = [
            "Content-type"        => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename={$fileName}",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $columns = [
            'Customer ID', 'Name', 'Email', 'Phone', 'Email Verified',
            'Orders Count', 'Total Spent', 'Registered At',
            'Address Line 1', 'Address Line 2', 'City', 'State', 'Postal Code', 'Country'
        ];

        $callback = function () use ($customers, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($customers as $customer) {
                $addr = $customer->defaultAddress;
                fputcsv($file, [
                    $customer->id,
                    $customer->name,
                    $customer->email,
                    $customer->phone ?: ($addr?->phone ?? ''),
                    $customer->email_verified_at ? 'Yes' : 'No',
                    $customer->orders_count ?? 0,
                    number_format((float) ($customer->total_spent ?? 0), 2, '.', ''),
                    $customer->created_at ? $customer->created_at->format('Y-m-d H:i:s') : '',
                    $addr?->address_line1 ?? '',
                    $addr?->address_line2 ?? '',
                    $addr?->city ?? '',
                    $addr?->state ?? '',
                    $addr?->zip ?? '',
                    $addr?->country ?? '',
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    private function buildCustomerQuery(Request $request)
    {
        $tenantId = session('active_tenant_id') ?? request()->route('tenant') ?? auth()->user()?->tenant_id;

        $query = User::where('type', 'user')
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->with('defaultAddress')
            ->withCount('orders')
            ->withSum('orders as total_spent', 'total_amount');

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        // Filter by Status (Verified/Unverified)
        if ($request->filled('status')) {
            if ($request->status === 'verified') {
                $query->whereNotNull('email_verified_at');
            } elseif ($request->status === 'unverified') {
                $query->whereNull('email_verified_at');
            }
        }

        // Sort
        if ($request->filled('sort')) {
            switch ($request->sort) {
                case 'oldest':
                    $query->oldest();
                    break;
                case 'name_asc':
                    $query->orderBy('name', 'asc');
                    break;
                case 'name_desc':
                    $query->orderBy('name', 'desc');
                    break;
                default:
                    $query->latest();
                    break;
            }
        } else {
            $query->latest();
        }

        return $query;
    }

    public function show($id)
    {
        $customer = User::with(['defaultAddress', 'orders' => function($query) {
            $query->latest();
        }])
        ->withCount('orders')
        ->withSum('orders as total_spent', 'total_amount')
        ->findOrFail($id);
        
        return view('admin.customers.show', compact('customer'));
    }
}
