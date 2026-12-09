<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use App\Models\Uom;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Uom $uom;
    private StorageLocation $coldRoom;
    private StorageLocation $dryStore;
    private Item $item;
    private Item $zeroItem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mico_inventory_test', DB::connection()->getDatabaseName());
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('Admin');

        $this->uom = Uom::create(['code' => 'KG', 'name' => 'Kilogram', 'status' => true]);
        $this->coldRoom = StorageLocation::create(['location_code' => 'LOC-T1', 'name' => 'Cold Room', 'type' => 'cold_room', 'status' => true]);
        $this->dryStore = StorageLocation::create(['location_code' => 'LOC-T2', 'name' => 'Dry Store', 'type' => 'dry_store', 'status' => true]);

        $this->item = Item::create([
            'item_code' => 'ITM-T1', 'name' => 'Mango', 'item_type' => 'raw_fruit',
            'uom_id' => $this->uom->id, 'reorder_level' => 25, 'status' => true,
        ]);
        $this->zeroItem = Item::create([
            'item_code' => 'ITM-T2', 'name' => 'Pineapple', 'item_type' => 'raw_fruit',
            'uom_id' => $this->uom->id, 'reorder_level' => 10, 'status' => true,
        ]);
    }

    private function makeBatch(float $qty = 50, float $cost = 100, ?StorageLocation $loc = null): StockBatch
    {
        $loc = $loc ?? $this->coldRoom;
        return StockBatch::create([
            'batch_no'            => \App\Services\CodeGenerator::next('BAT', 4),
            'item_id'             => $this->item->id,
            'storage_location_id' => $loc->id,
            'uom_id'              => $this->uom->id,
            'expiry_date'         => '2026-12-25',
            'unit_cost'           => $cost,
            'qty_on_hand'         => $qty,
            'status'              => 'active',
        ]);
    }

    public function test_stock_summary_aggregates_and_includes_zero_stock_items(): void
    {
        $this->makeBatch(20, 150);

        $res = $this->actingAs($this->admin)->postJson(route('stock.data'), ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('recordsFiltered', 2);

        $rows = collect($res->json('data'));
        $mango = $rows->firstWhere('name', 'Mango');
        $pine  = $rows->firstWhere('name', 'Pineapple');

        $this->assertSame('20.000', $mango['qty_on_hand']);
        $this->assertSame('Rs. 3,000.00', $mango['stock_valuation']);
        $this->assertStringContainsString('Low Stock', $mango['health']);

        $this->assertSame('0.000', $pine['qty_on_hand']);
        $this->assertStringContainsString('Out of Stock', $pine['health']);

        // Filter by stock_status = low_stock
        $this->actingAs($this->admin)->postJson(route('stock.data'), [
            'draw' => 2, 'start' => 0, 'length' => 10, 'stock_status' => 'low_stock',
        ])->assertOk()->assertJsonPath('recordsFiltered', 2);
    }

    public function test_adjustment_out_and_in_update_batch_and_append_ledger(): void
    {
        $batch = $this->makeBatch(50, 100);

        // Notes required
        $this->actingAs($this->admin)->postJson(route('stock.adjust'), [
            'stock_batch_id' => $batch->id, 'adjustment_type' => 'ADJUSTMENT_OUT', 'qty' => 10, 'notes' => '',
        ])->assertStatus(422);

        // Cannot deduct more than on hand
        $this->actingAs($this->admin)->postJson(route('stock.adjust'), [
            'stock_batch_id' => $batch->id, 'adjustment_type' => 'ADJUSTMENT_OUT', 'qty' => 60, 'notes' => 'Spoiled',
        ])->assertStatus(422);

        // Deduct full 50 -> marks exhausted
        $this->actingAs($this->admin)->postJson(route('stock.adjust'), [
            'stock_batch_id' => $batch->id, 'adjustment_type' => 'ADJUSTMENT_OUT', 'qty' => 50, 'notes' => 'Spoilage write-off',
        ])->assertOk();

        $batch->refresh();
        $this->assertEquals('0.000', $batch->qty_on_hand);
        $this->assertSame('exhausted', $batch->status);

        $txOut = StockTransaction::latest('id')->first();
        $this->assertSame('ADJUSTMENT_OUT', $txOut->transaction_type);
        $this->assertEquals('50.000', $txOut->qty_out);
        $this->assertEquals('0.000', $txOut->balance_qty_after);
        $this->assertSame('Spoilage write-off', $txOut->notes);

        // Add 15 back -> restores active
        $this->actingAs($this->admin)->postJson(route('stock.adjust'), [
            'stock_batch_id' => $batch->id, 'adjustment_type' => 'ADJUSTMENT_IN', 'qty' => 15, 'notes' => 'Recount correction',
        ])->assertOk();

        $batch->refresh();
        $this->assertEquals('15.000', $batch->qty_on_hand);
        $this->assertSame('active', $batch->status);

        $txIn = StockTransaction::latest('id')->first();
        $this->assertSame('ADJUSTMENT_IN', $txIn->transaction_type);
        $this->assertEquals('15.000', $txIn->qty_in);
        $this->assertEquals('15.000', $txIn->balance_qty_after);
    }

    public function test_transfer_moves_stock_and_merges_or_creates_destination_batch(): void
    {
        $source = $this->makeBatch(40, 120, $this->coldRoom);

        // Reject same location
        $this->actingAs($this->admin)->postJson(route('stock.transfer'), [
            'stock_batch_id' => $source->id, 'target_storage_location_id' => $this->coldRoom->id, 'qty' => 10,
        ])->assertStatus(422);

        // Reject over-qty
        $this->actingAs($this->admin)->postJson(route('stock.transfer'), [
            'stock_batch_id' => $source->id, 'target_storage_location_id' => $this->dryStore->id, 'qty' => 45,
        ])->assertStatus(422);

        // Transfer 15 to Dry Store -> creates new batch BAT-0001 via CodeGenerator
        $this->actingAs($this->admin)->postJson(route('stock.transfer'), [
            'stock_batch_id' => $source->id, 'target_storage_location_id' => $this->dryStore->id, 'qty' => 15, 'notes' => 'Move to dry store',
        ])->assertOk();

        $this->assertEquals('25.000', $source->fresh()->qty_on_hand);
        $this->assertSame('active', $source->fresh()->status);

        $dest = StockBatch::where('storage_location_id', $this->dryStore->id)->first();
        $this->assertNotNull($dest);
        $this->assertSame('BAT-0002', $dest->batch_no);
        $this->assertEquals('15.000', $dest->qty_on_hand);
        $this->assertEquals('120.0000', $dest->unit_cost);

        $this->assertSame(1, StockTransaction::where('transaction_type', 'TRANSFER_OUT')->count());
        $this->assertSame(1, StockTransaction::where('transaction_type', 'TRANSFER_IN')->count());

        // Transfer remaining 25 -> merges into existing $dest batch and exhausts $source
        $this->actingAs($this->admin)->postJson(route('stock.transfer'), [
            'stock_batch_id' => $source->id, 'target_storage_location_id' => $this->dryStore->id, 'qty' => 25,
        ])->assertOk();

        $this->assertEquals('0.000', $source->fresh()->qty_on_hand);
        $this->assertSame('exhausted', $source->fresh()->status);
        $this->assertSame(2, StockBatch::count());
        $this->assertEquals('40.000', $dest->fresh()->qty_on_hand);
    }

    public function test_stock_pages_and_datatables_render(): void
    {
        $batch = $this->makeBatch(10, 50);

        $this->actingAs($this->admin)->get(route('stock.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('stock.item.show', $this->item->id))->assertOk()->assertSee($batch->batch_no);
        $this->actingAs($this->admin)->get(route('stock.batches.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('stock.batches.show', $batch->id))->assertOk()->assertSee($batch->batch_no);
        $this->actingAs($this->admin)->get(route('stock.transactions.index'))->assertOk();

        $this->actingAs($this->admin)->postJson(route('stock.batches.data'), ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()->assertJsonPath('recordsTotal', 1);

        $this->actingAs($this->admin)->postJson(route('stock.transactions.data'), ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()->assertJsonPath('recordsTotal', 0);
    }
}
