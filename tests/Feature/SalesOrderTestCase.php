<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\SalesOrder;
use App\Models\Uom;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class SalesOrderTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Customer $customer;
    protected Item $mango;      // producible
    protected Item $banana;     // producible
    protected Item $pieces;     // finished, but sold by the piece
    protected Item $noSource;   // finished, KG, no source fruit

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mico_inventory_test', DB::connection()->getDatabaseName());
        $this->seed(RolePermissionSeeder::class);

        $this->admin = $this->makeUser('Admin');
        $this->customer = Customer::create(['customer_code' => 'CUS-T1', 'name' => 'Acme Foods', 'status' => true]);

        $kg  = Uom::create(['code' => 'KG', 'name' => 'Kilogram', 'status' => true]);
        $pcs = Uom::create(['code' => 'PCS', 'name' => 'Pieces', 'status' => true]);
        $rawMango  = Item::create(['item_code' => 'R1', 'name' => 'Mango', 'item_type' => 'raw_fruit', 'uom_id' => $kg->id]);
        $rawBanana = Item::create(['item_code' => 'R2', 'name' => 'Banana', 'item_type' => 'raw_fruit', 'uom_id' => $kg->id]);

        $make = fn ($code, $name, $uom, $source) => Item::create([
            'item_code' => $code, 'name' => $name, 'item_type' => 'finished_product', 'uom_id' => $uom->id,
            'source_item_id' => $source?->id, 'yield_ratio' => 15, 'selling_price' => 900, 'status' => true,
        ]);
        $this->mango    = $make('F1', 'Dehydrated Mango', $kg, $rawMango);
        $this->banana   = $make('F2', 'Banana Chips', $kg, $rawBanana);
        $this->pieces   = $make('F3', 'Mango Bottles', $pcs, $rawMango);
        $this->noSource = $make('F4', 'Mystery Product', $kg, null);
    }

    protected function makeUser(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'customer_id'   => $this->customer->id,
            'order_date'    => today()->format('Y-m-d'),
            'required_date' => today()->addDays(10)->format('Y-m-d'),
            'lines'         => [['item_id' => $this->mango->id, 'qty_ordered' => 250, 'unit_price' => 1200]],
        ], $overrides);
    }

    protected function draft(array $attributes = []): SalesOrder
    {
        $order = SalesOrder::create($attributes + [
            'so_number' => 'SO-T' . (SalesOrder::withTrashed()->count() + 1), 'customer_id' => $this->customer->id,
            'order_date' => today(), 'source' => 'admin', 'status' => 'draft', 'created_by' => $this->admin->id,
        ]);
        $order->items()->create(['item_id' => $this->mango->id, 'uom_id' => $this->mango->uom_id, 'qty_ordered' => 250]);

        return $order;
    }
}
