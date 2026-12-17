<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductionRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private array $masterUrls = [
        '/master/employees',
        '/master/cut-shapes',
        '/master/dryers',
        '/master/grades',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mico_inventory_test', DB::connection()->getDatabaseName());
        $this->seed(RolePermissionSeeder::class);
    }

    private function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    public function test_only_admin_can_open_the_production_masters(): void
    {
        foreach ($this->masterUrls as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        foreach (['Supplier', 'Customer', 'Production Staff'] as $role) {
            $user = $this->userWithRole($role);
            foreach ($this->masterUrls as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
        }

        $admin = $this->userWithRole('Admin');
        foreach ($this->masterUrls as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_production_staff_reach_only_the_production_area(): void
    {
        $staff = $this->userWithRole('Production Staff');

        $this->actingAs($staff)->get('/production/home')->assertOk()
            ->assertDontSee('Purchase Orders')
            ->assertDontSee('Master Files');

        foreach (['/dashboard', '/master/items', '/stock', '/purchase-orders', '/production/orders'] as $url) {
            $this->actingAs($staff)->get($url)->assertForbidden();
        }

        foreach (['Customer', 'Supplier'] as $role) {
            $this->actingAs($this->userWithRole($role))->get('/production/home')->assertForbidden();
        }
    }

    public function test_customer_does_not_see_the_admin_menu(): void
    {
        $this->actingAs($this->userWithRole('Customer'))->get('/customer/dashboard')->assertOk()
            ->assertDontSee('Purchase Orders')
            ->assertDontSee('Master Files');
    }

    public function test_each_role_lands_on_its_own_home_after_login(): void
    {
        $homes = [
            'Admin'            => 'master.dashboard',
            'Production Staff' => 'production.home',
            'Customer'         => 'customer.dashboard',
            'Supplier'         => 'supplier.dashboard',
        ];

        foreach ($homes as $role => $route) {
            $user = $this->userWithRole($role);

            $this->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect(route($route));
            // A signed-in user who opens the login page goes home, not to a 403.
            $this->get('/login')->assertRedirect(route($route));

            $this->post('/logout');
        }
    }

    public function test_deactivated_user_cannot_log_in(): void
    {
        $user = $this->userWithRole('Production Staff', ['is_active' => false]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
