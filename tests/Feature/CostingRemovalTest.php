<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use App\Models\Uom;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The old Costing Orders feature is gone, but the ledger rows it wrote must still display. */
class CostingRemovalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mico_inventory_test', DB::connection()->getDatabaseName());
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('Admin');
    }

    public function test_the_costing_pages_and_route_names_are_gone(): void
    {
        $this->actingAs($this->admin);
        $this->get('/production-orders')->assertNotFound();
        $this->get('/production-orders/create')->assertNotFound();
        $this->get('/production-orders/1')->assertNotFound();
        $this->assertFalse(Route::has('production-orders.index'));
    }

    public function test_admin_menus_point_at_the_new_production_module(): void
    {
        $this->actingAs($this->admin)->get(route('daily-batches.index'))->assertOk()
            ->assertSee('href="' . route('sales-orders.index') . '"', false)
            ->assertDontSee('Costing Orders')
            ->assertDontSee('New Production Run');
    }

    public function test_the_stock_ledger_still_lists_old_costing_rows_as_plain_text(): void
    {
        $uom = Uom::create(['code' => 'KG', 'name' => 'Kilogram', 'status' => true]);
        $item = Item::create(['item_code' => 'R1', 'name' => 'Mango', 'item_type' => 'raw_fruit', 'uom_id' => $uom->id]);
        $location = StorageLocation::create(['location_code' => 'L1', 'name' => 'Cold', 'type' => 'cold_room']);
        StockTransaction::create([
            'item_id' => $item->id, 'storage_location_id' => $location->id, 'transaction_type' => 'PRODUCTION_OUT',
            'reference_type' => 'PRODUCTION', 'reference_id' => 1, 'reference_number' => 'PRD-0001',
            'qty_in' => 0, 'qty_out' => 50, 'balance_qty_after' => 0, 'unit_cost' => 450, 'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->postJson(route('stock.transactions.data'), ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()->assertJsonPath('data.0.reference', 'PRD-0001');
    }
}
