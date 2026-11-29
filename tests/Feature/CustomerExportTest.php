<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_export_downloads_csv_scoped_to_tenant(): void
    {
        $tenant = Tenant::create(['name' => 'Store 8', 'slug' => 'store-8']);
        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'type' => 'admin']);

        $customer1 = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Alice Kumar',
            'email' => 'alice@example.com',
            'phone' => '9876543210',
            'type' => 'user',
            'email_verified_at' => now(),
            'password' => bcrypt('secret123'),
        ]);

        UserAddress::create([
            'user_id' => $customer1->id,
            'phone' => '9876543210',
            'address_line1' => 'Flat 101, Green Heights',
            'city' => 'Kochi',
            'state' => 'Kerala',
            'zip' => '682001',
            'country' => 'India',
            'is_default' => true,
        ]);

        // Customer in another tenant should not appear
        $otherTenant = Tenant::create(['name' => 'Other Store', 'slug' => 'other-store']);
        User::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Bob Other',
            'email' => 'bob@other.com',
            'type' => 'user',
            'password' => bcrypt('secret123'),
        ]);

        $response = $this->actingAs($admin)->get("/{$tenant->id}/admin/customers/export");

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $content = $response->streamedContent();

        $this->assertStringContainsString('Customer ID', $content);
        $this->assertStringContainsString('Alice Kumar', $content);
        $this->assertStringContainsString('alice@example.com', $content);
        $this->assertStringContainsString('Flat 101, Green Heights', $content);
        $this->assertStringContainsString('Kochi', $content);
        $this->assertStringNotContainsString('Bob Other', $content);
    }
}
