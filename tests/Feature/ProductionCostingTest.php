<?php

namespace Tests\Feature;

use App\Models\DailyFruitBatch;
use App\Models\Grn;
use App\Models\Item;
use App\Models\ProductionOrder;
use App\Models\PurchaseOrder;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\CodeGenerator;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductionCostingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Uom $kg;
    private Uom $pcs;
    private StorageLocation $coldRoom;
    private StorageLocation $finishedStore;
    private Supplier $supA;
    private Supplier $supB;
    private Item $rawMango;
    private Item $dehydratedMango;
    private Item $pouchItem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mico_inventory_test', DB::connection()->getDatabaseName());
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('Admin');

        $this->kg  = Uom::create(['code' => 'KG',  'name' => 'Kilogram', 'status' => true]);
        $this->pcs = Uom::create(['code' => 'PCS', 'name' => 'Pieces',   'status' => true]);

        $this->coldRoom      = StorageLocation::create(['location_code' => 'LOC-T1', 'name' => 'Cold Room',      'type' => 'cold_room',      'status' => true]);
        $this->finishedStore = StorageLocation::create(['location_code' => 'LOC-T2', 'name' => 'Finished Store', 'type' => 'finished_goods', 'status' => true]);

        $this->supA = Supplier::create(['supplier_code' => 'SUP-A', 'name' => 'Farm A', 'status' => true]);
        $this->supB = Supplier::create(['supplier_code' => 'SUP-B', 'name' => 'Farm B', 'status' => true]);

        $this->rawMango = Item::create([
            'item_code' => 'ITM-R1', 'name' => 'Raw Karuthakolomban Mango', 'item_type' => 'raw_fruit',
            'uom_id' => $this->kg->id, 'status' => true,
        ]);
        $this->dehydratedMango = Item::create([
            'item_code' => 'ITM-F1', 'name' => 'Dehydrated Mango 100g', 'item_type' => 'finished_product',
            'uom_id' => $this->pcs->id, 'status' => true,
        ]);
        $this->pouchItem = Item::create([
            'item_code' => 'ITM-P1', 'name' => 'Kraft Stand Pouch', 'item_type' => 'packaging',
            'uom_id' => $this->pcs->id, 'status' => true,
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

    public function test_production_run_calculates_sorting_yield_waste_absorbed_cost_and_posts_ledger(): void
    {
        $this->receiveFruitViaGrn($this->supA, '2026-12-10', 100, 100);
        $this->receiveFruitViaGrn($this->supB, '2026-12-10', 100, 140);
        // Weighted raw cost = (10000 + 14000) / 200 = 120.0000 / KG
        $fb = DailyFruitBatch::first();

        $pkgBatch = StockBatch::create([
            'batch_no'            => CodeGenerator::next('BAT', 4),
            'item_id'             => $this->pouchItem->id,
            'storage_location_id' => $this->coldRoom->id,
            'uom_id'              => $this->pcs->id,
            'unit_cost'           => 15.0000,
            'qty_on_hand'         => 500,
            'status'              => 'active',
        ]);

        // Pick 100 KG gross, 10 KG rotten => 90 KG ripe.
        // Peel = 20 KG, Flesh = 50 KG => Seed/waste = 20 KG.
        // Raw fruit cost = 100 * 120 = 12,000.00.
        // Effective flesh cost/KG = 12,000 / 50 = 240.0000 / KG.
        // Packaging = 200 pouches * 15 = 3,000.00.
        // Overheads = labor 1000 + utility 800 + other 200 = 2,000.00.
        // Total prod cost = 12,000 + 3,000 + 2,000 = 17,000.00.
        // Output = 200 pcs => finished_unit_cost = 17,000 / 200 = 85.0000.
        $this->actingAs($this->admin)->post(route('production-orders.store'), [
            'process_type'               => 'dehydrated',
            'production_date'            => '2026-12-10',
            'order_reference'            => 'ORD-DEH-01',
            'finished_item_id'           => $this->dehydratedMango->id,
            'finished_qty_produced'      => 200,
            'target_storage_location_id' => $this->finishedStore->id,
            'labor_cost'                 => 1000,
            'utility_energy_cost'        => 800,
            'other_overhead_cost'        => 200,
            'action'                     => 'complete',
            'fruit_lines' => [[
                'daily_fruit_batch_id' => $fb->id,
                'gross_picked_qty'     => 100,
                'rotten_qty'           => 10,
                'peel_qty'             => 20,
                'flesh_qty'            => 50,
            ]],
            'packaging_lines' => [[
                'stock_batch_id' => $pkgBatch->id,
                'qty_used'       => 200,
            ]],
        ])->assertSessionHasNoErrors();

        $order = ProductionOrder::first();
        $this->assertSame('PRD-0001', $order->production_number);
        $this->assertSame('completed', $order->status);
        $this->assertEquals('90.000', $order->total_ripe_qty);
        $this->assertEquals('20.000', $order->total_seed_waste_qty);
        $this->assertEquals('12000.00', $order->raw_fruit_cost);
        $this->assertEquals('3000.00', $order->packaging_cost);
        $this->assertEquals('17000.00', $order->total_production_cost);
        $this->assertEquals('240.0000', $order->effective_flesh_unit_cost);
        $this->assertEquals('85.0000', $order->finished_unit_cost);

        // Daily Fruit Batch updated
        $fb->refresh();
        $this->assertEquals('100.000', $fb->qty_remaining);
        $this->assertSame('in_processing', $fb->status);

        // Packaging deducted
        $this->assertEquals('300.000', $pkgBatch->fresh()->qty_on_hand);

        // Finished goods batch created with exact unit cost
        $finBatch = $order->finishedStockBatch;
        $this->assertNotNull($finBatch);
        $this->assertEquals('200.000', $finBatch->qty_on_hand);
        $this->assertEquals('85.0000', $finBatch->unit_cost);
        $this->assertSame($this->finishedStore->id, $finBatch->storage_location_id);

        // Ledger entries: PRODUCTION_OUT for raw fruit + packaging, PRODUCTION_IN for finished goods
        $this->assertSame(2, StockTransaction::where('reference_number', 'PRD-0001')->where('transaction_type', 'PRODUCTION_OUT')->count());
        $inTx = StockTransaction::where('reference_number', 'PRD-0001')->where('transaction_type', 'PRODUCTION_IN')->first();
        $this->assertNotNull($inTx);
        $this->assertEquals('200.000', $inTx->qty_in);
        $this->assertEquals('85.0000', $inTx->unit_cost);
    }

    public function test_daily_batches_and_production_pages_render(): void
    {
        $this->receiveFruitViaGrn($this->supA, '2026-12-10', 25, 100);
        $fb = DailyFruitBatch::first();

        $this->actingAs($this->admin)->get(route('daily-batches.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('daily-batches.show', $fb->id))->assertOk()->assertSee('FB-0001');
        $this->actingAs($this->admin)->postJson(route('daily-batches.data'), ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()->assertJsonPath('recordsTotal', 1);

        $this->actingAs($this->admin)->get(route('production-orders.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('production-orders.create'))->assertOk();
        $this->actingAs($this->admin)->postJson(route('production-orders.data'), ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()->assertJsonPath('recordsTotal', 0);
    }
}
