<?php

namespace Tests\Feature;

use App\Models\DailyFruitBatch;
use App\Models\Grn;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\CodeGenerator;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DailyFruitBatchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Uom $kg;
    private StorageLocation $coldRoom;
    private Supplier $supA;
    private Supplier $supB;
    private Item $rawMango;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mico_inventory_test', DB::connection()->getDatabaseName());
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('Admin');

        $this->kg  = Uom::create(['code' => 'KG',  'name' => 'Kilogram', 'status' => true]);

        $this->coldRoom      = StorageLocation::create(['location_code' => 'LOC-T1', 'name' => 'Cold Room',      'type' => 'cold_room',      'status' => true]);

        $this->supA = Supplier::create(['supplier_code' => 'SUP-A', 'name' => 'Farm A', 'status' => true]);
        $this->supB = Supplier::create(['supplier_code' => 'SUP-B', 'name' => 'Farm B', 'status' => true]);

        $this->rawMango = Item::create([
            'item_code' => 'ITM-R1', 'name' => 'Raw Karuthakolomban Mango', 'item_type' => 'raw_fruit',
            'uom_id' => $this->kg->id, 'status' => true,
        ]);
    }

    private function receiveFruitViaGrn(Supplier $supplier, string $date, float $qty, float $price): Grn
    {
        $po = PurchaseOrder::create([
            'po_number' => CodeGenerator::next('PO', 4), 'supplier_id' => $supplier->id,
            'order_date' => $date, 'created_by' => $this->admin->id,
            'subtotal' => $qty * $price, 'tax_amount' => 0, 'discount_amount' => 0,
            'grand_total' => $qty * $price, 'status' => 'issued',
        ]);
        $poLine = $po->items()->create([
            'item_id' => $this->rawMango->id, 'uom_id' => $this->kg->id,
            'qty_ordered' => $qty, 'unit_price' => $price, 'tax_rate' => 0, 'tax_amount' => 0, 'line_total' => $qty * $price,
        ]);

        $this->actingAs($this->admin)->post(route('grns.store'), [
            'purchase_order_id'   => $po->id,
            'received_date'       => $date,
            'storage_location_id' => $this->coldRoom->id,
            'action'              => 'complete',
            'items' => [[
                'purchase_order_item_id' => $poLine->id,
                'qty_received'           => $qty,
                'qty_rejected'           => 0,
                'unit_cost'              => $price,
            ]],
        ])->assertSessionHasNoErrors();

        return Grn::latest('id')->first();
    }

    public function test_grns_from_multiple_suppliers_group_into_daily_fruit_batches_with_weighted_cost(): void
    {
        // Day 1: 100 KG @ 100 + 200 KG @ 130 => 300 KG total, 36,000 cost => 120.0000/KG
        $this->receiveFruitViaGrn($this->supA, '2026-12-10', 100, 100);
        $this->receiveFruitViaGrn($this->supB, '2026-12-10', 200, 130);

        $this->assertSame(1, DailyFruitBatch::count());
        $fb1 = DailyFruitBatch::first();
        $this->assertSame('FB-0001', $fb1->batch_code);
        $this->assertSame('Day 1 - Batch 1', $fb1->batch_label);
        $this->assertSame(2, $fb1->sources()->count());
        $this->assertEquals('300.000', $fb1->total_received_qty);
        $this->assertEquals('300.000', $fb1->qty_remaining);
        $this->assertEquals('36000.00', $fb1->total_raw_cost);
        $this->assertEquals('120.0000', $fb1->weighted_unit_cost);

        // Day 2: new intake creates Day 2 - Batch 2 (FB-0002)
        $this->receiveFruitViaGrn($this->supA, '2026-12-11', 50, 140);
        $this->assertSame(2, DailyFruitBatch::count());
        $fb2 = DailyFruitBatch::latest('id')->first();
        $this->assertSame('FB-0002', $fb2->batch_code);
        $this->assertSame('Day 2 - Batch 2', $fb2->batch_label);
    }

    public function test_daily_batch_pages_render(): void
    {
        $this->receiveFruitViaGrn($this->supA, '2026-12-10', 25, 100);
        $fb = DailyFruitBatch::first();

        $this->actingAs($this->admin)->get(route('daily-batches.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('daily-batches.show', $fb->id))->assertOk()->assertSee('FB-0001');
        $this->actingAs($this->admin)->postJson(route('daily-batches.data'), ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()->assertJsonPath('recordsTotal', 1);
    }
}
