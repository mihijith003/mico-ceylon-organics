<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private array $adminUrls = [
        '/dashboard',
        '/master/suppliers',
        '/master/customers',
        '/master/uoms',
        '/master/storage-locations',
        '/master/item-categories',
        '/master/items',
        '/master/users',
        '/purchase-orders',
        '/purchase-orders/create',
        '/purchase-orders/1',
        '/purchase-orders/1/edit',
        '/purchase-orders/supplier/1/items',
        '/grns',
        '/grns/create',
        '/grns/1',
        '/grns/1/edit',
        '/grns/po/1/items',
        '/stock',
        '/stock/batches',
        '/stock/transactions',
        '/daily-batches',
        '/production-orders',
        '/production-orders/create',
        '/master/inspection-checklist',
        '/vehicle-inspections',
        '/vehicle-inspections/create',
        '/master/employees',
        '/master/cut-shapes',
        '/master/dryers',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'Admin',    'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Supplier', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Customer', 'guard_name' => 'web']);
    }

    /** @test */
    public function supplier_user_receives_403_on_all_admin_urls(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('Supplier');

        foreach ($this->adminUrls as $url) {
            $response = $this->actingAs($user)->get($url);
            $response->assertStatus(403, "Expected 403 for Supplier on {$url}");
        }
    }

    /** @test */
    public function customer_user_receives_403_on_all_admin_urls(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('Customer');

        foreach ($this->adminUrls as $url) {
            $response = $this->actingAs($user)->get($url);
            $response->assertStatus(403, "Expected 403 for Customer on {$url}");
        }
    }

    /** @test */
    public function unauthenticated_request_redirects_to_login(): void
    {
        foreach ($this->adminUrls as $url) {
            $response = $this->get($url);
            $response->assertRedirect('/login');
        }
    }

    /** @test */
    public function admin_user_can_access_all_admin_urls(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('Admin');

        foreach ($this->adminUrls as $url) {
            $response = $this->actingAs($user)->get($url);
            $this->assertNotEquals(403, $response->status(), "Admin should not get 403 on {$url}");
            $this->assertNotEquals(302, $response->status(), "Admin should not be redirected on {$url}");
        }
    }

    /** @test */
    public function purchase_order_pages_enforce_access_control(): void
    {
        $urls = ['/purchase-orders', '/purchase-orders/create'];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        foreach (['Supplier', 'Customer'] as $role) {
            $user = User::factory()->create(['is_active' => true]);
            $user->assignRole($role);
            foreach ($urls as $url) {
                $this->actingAs($user)->get($url)->assertStatus(403);
            }
        }
    }

    /** @test */
    public function grn_pages_enforce_access_control(): void
    {
        $urls = ['/grns', '/grns/create'];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        foreach (['Supplier', 'Customer'] as $role) {
            $user = User::factory()->create(['is_active' => true]);
            $user->assignRole($role);
            foreach ($urls as $url) {
                $this->actingAs($user)->get($url)->assertStatus(403);
            }
        }
    }

    /** @test */
    public function stock_pages_enforce_access_control(): void
    {
        $urls = ['/stock', '/stock/batches', '/stock/transactions'];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        foreach (['Supplier', 'Customer'] as $role) {
            $user = User::factory()->create(['is_active' => true]);
            $user->assignRole($role);
            foreach ($urls as $url) {
                $this->actingAs($user)->get($url)->assertStatus(403);
            }
        }
    }

    /** @test */
    public function production_and_daily_batch_pages_enforce_access_control(): void
    {
        $urls = ['/daily-batches', '/production-orders', '/production-orders/create'];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        foreach (['Supplier', 'Customer'] as $role) {
            $user = User::factory()->create(['is_active' => true]);
            $user->assignRole($role);
            foreach ($urls as $url) {
                $this->actingAs($user)->get($url)->assertStatus(403);
            }
        }
    }

    /** @test */
    public function vehicle_inspection_pages_enforce_access_control(): void
    {
        $urls = ['/master/inspection-checklist', '/vehicle-inspections', '/vehicle-inspections/create'];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        foreach (['Supplier', 'Customer'] as $role) {
            $user = User::factory()->create(['is_active' => true]);
            $user->assignRole($role);
            foreach ($urls as $url) {
                $this->actingAs($user)->get($url)->assertStatus(403);
            }
        }
    }
}