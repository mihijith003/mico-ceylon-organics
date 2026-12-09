<?php

namespace Tests\Feature;

use App\Models\Grn;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class GrnTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Supplier $supplier;
    private Item $item;
    private Item $item2;
    private Uom $uom;
    private StorageLocation $location;
    private PurchaseOrder $po;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mico_inventory_test', DB::connection()->getDatabaseName());
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('Admin');

        $this->uom = Uom::create(['code' => 'KG', 'name' => 'Kilogram', 'status' => true]);
        $this->location = StorageLocation::create(['location_code' => 'LOC-T1', 'name' => 'Cold Room 1', 'type' => 'cold_room', 'status' => true]);
        $this->supplier = Supplier::create(['supplier_code' => 'SUP-T1', 'name' => 'Test Supplier', 'status' => true]);
        $this->item  = Item::create(['item_code' => 'ITM-T1', 'name' => 'Mango',  'item_type' => 'raw_fruit', 'uom_id' => $this->uom->id, 'shelf_life_days' => 5, 'status' => true]);
        $this->item2 = Item::create(['item_code' => 'ITM-T2', 'name' => 'Papaya', 'item_type' => 'raw_fruit', 'uom_id' => $this->uom->id, 'status' => true]);
        $this->supplier->supplierItems()->create(['item_id' => $this->item->id, 'last_price' => 80]);

        $this->po = PurchaseOrder::create([
            'po_number' => 'PO-0001', 'supplier_id' => $this->supplier->id, 'order_date' => '2026-12-10',
            'created_by' => $this->admin->id, 'subtotal' => 0, 'tax_amount' => 0, 'discount_amount' => 0,
            'grand_total' => 0, 'status' => 'issued',
        ]);
        $this->po->items()->create(['item_id' => $this->item->id,  'uom_id' => $this->uom->id, 'qty_ordered' => 100, 'unit_price' => 90, 'tax_rate' => 0, 'tax_amount' => 0, 'line_total' => 9000]);
        $this->po->items()->create(['item_id' => $this->item2->id, 'uom_id' => $this->uom->id, 'qty_ordered' => 50,  'unit_price' => 40, 'tax_rate' => 0, 'tax_amount' => 0, 'line_total' => 2000]);
    }

    private function line(int $index, float $received, float $rejected = 0, array $extra = []): array
    {
        return array_merge([
            'purchase_order_item_id' => $this->po->items()->orderBy('id')->get()[$index]->id,
            'qty_received' => $received, 'qty_rejected' => $rejected, 'unit_cost' => 95.5,
        ], $extra);
    }

    private function payload(array $items, array $overrides = []): array
    {
        return array_merge([
            'purchase_order_id'   => $this->po->id,
            'received_date'       => '2026-12-12',
            'storage_location_id' => $this->location->id,
            'items'               => $items,
        ], $overrides);
    }

    private function makeDraft(array $items = null): Grn
    {
        $this->actingAs($this->admin)->post(route('grns.store'), $this->payload($items ?? [$this->line(0, 60, 10)]))
            ->assertSessionHasNoErrors();
        return Grn::latest('id')->first();
    }

    public function test_create_draft_grn_against_issued_po(): void
    {
        $res = $this->actingAs($this->admin)->post(route('grns.store'), $this->payload([
            $this->line(0, 60, 10), $this->line(1, 0), // untouched line is ignored
        ]));
        $res->assertSessionHasNoErrors();

        $grn = Grn::first();
        $this->assertSame('GRN-0001', $grn->grn_number);
        $this->assertSame('draft', $grn->status);
        $this->assertSame(1, $grn->items()->count());
        $this->assertEquals('50.000', $grn->items()->first()->qty_accepted);
        $this->assertSame(0, StockBatch::count());
        $this->assertSame('issued', $this->po->fresh()->status);
    }

    public function test_cannot_create_grn_for_non_receivable_po(): void
    {
        foreach (['draft', 'received', 'cancelled'] as $status) {
            $this->po->update(['status' => $status]);
            $this->actingAs($this->admin)->post(route('grns.store'), $this->payload([$this->line(0, 5)]))
                ->assertSessionHasErrors('purchase_order_id');
        }
        $this->assertSame(0, Grn::count());
    }

    public function test_validation_blocks_bad_quantities(): void
    {
        $this->actingAs($this->admin)->post(route('grns.store'), $this->payload([$this->line(0, 10, 11)]))
            ->assertSessionHasErrors('items.0.qty_rejected');

        $this->actingAs($this->admin)->post(route('grns.store'), $this->payload([$this->line(0, 101, 0)]))
            ->assertSessionHasErrors('items.0.qty_received');

        // rejected qty is not counted against remaining: 105 received, 10 rejected = 95 accepted <= 100
        $this->actingAs($this->admin)->post(route('grns.store'), $this->payload([$this->line(0, 105, 10)]))
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post(route('grns.store'), $this->payload([$this->line(0, 0)]))
            ->assertSessionHasErrors('items');

        $this->assertSame(1, Grn::count());
    }

    public function test_completion_creates_batch_ledger_and_updates_po(): void
    {
        $grn = $this->makeDraft([$this->line(0, 60, 10, ['expiry_date' => '2026-12-20'])]);

        $this->actingAs($this->admin)->postJson(route('grns.complete', $grn->id))->assertOk();

        $grn->refresh();
        $this->assertSame('completed', $grn->status);

        $batch = StockBatch::first();
        $this->assertSame('BAT-0001', $batch->batch_no);
        $this->assertEquals('50.000', $batch->qty_on_hand);   // accepted only
        $this->assertSame('active', $batch->status);
        $this->assertSame($this->location->id, $batch->storage_location_id);
        $this->assertSame($grn->id, $batch->grn_id);
        $this->assertEquals('2026-12-20', $batch->expiry_date->format('Y-m-d'));
        $this->assertSame($batch->id, $grn->items()->first()->stock_batch_id);

        $tx = StockTransaction::first();
        $this->assertSame(1, StockTransaction::count());
        $this->assertSame('GRN_IN', $tx->transaction_type);
        $this->assertSame('GRN', $tx->reference_type);
        $this->assertSame('GRN-0001', $tx->reference_number);
        $this->assertEquals('50.000', $tx->qty_in);
        $this->assertEquals('0.000', $tx->qty_out);
        $this->assertEquals('50.000', $tx->balance_qty_after);
        $this->assertEquals('95.5000', $tx->unit_cost);

        $this->assertEquals('50.000', $this->po->items()->orderBy('id')->first()->qty_received);
        $this->assertSame('partially_received', $this->po->fresh()->status);
        $this->assertEquals('95.5000', $this->supplier->supplierItems()->where('item_id', $this->item->id)->first()->last_price);
        // no supplier link for item2 -> none created
        $this->assertSame(1, $this->supplier->supplierItems()->count());

        // second GRN receives the rest -> PO fully received
        $grn2 = $this->makeDraft([$this->line(0, 50), $this->line(1, 50)]);
        $this->actingAs($this->admin)->postJson(route('grns.complete', $grn2->id))->assertOk();

        $this->assertSame('received', $this->po->fresh()->status);
        $this->assertSame(3, StockBatch::count());
        $this->assertSame(['BAT-0001', 'BAT-0002', 'BAT-0003'], StockBatch::orderBy('id')->pluck('batch_no')->all());
        $this->assertSame('GRN-0002', $grn2->grn_number);

        // received PO cannot take another GRN
        $this->actingAs($this->admin)->post(route('grns.store'), $this->payload([$this->line(0, 1)]))
            ->assertSessionHasErrors('purchase_order_id');
    }

    public function test_save_and_complete_in_one_step_and_fully_rejected_line_makes_no_batch(): void
    {
        $this->actingAs($this->admin)->post(route('grns.store'), $this->payload([
            $this->line(0, 20, 20), $this->line(1, 10, 0),
        ], ['action' => 'complete']))->assertSessionHasNoErrors();

        $this->assertSame('completed', Grn::first()->status);
        $this->assertSame(1, StockBatch::count());
        $this->assertSame($this->item2->id, StockBatch::first()->item_id);
        $this->assertSame('partially_received', $this->po->fresh()->status);
    }

    public function test_completion_rechecks_remaining_quantity(): void
    {
        $a = $this->makeDraft([$this->line(0, 80)]);
        $b = $this->makeDraft([$this->line(0, 80)]);

        $this->actingAs($this->admin)->postJson(route('grns.complete', $a->id))->assertOk();
        $this->actingAs($this->admin)->postJson(route('grns.complete', $b->id))->assertStatus(422);

        $this->assertSame('draft', $b->fresh()->status);
        $this->assertSame(1, StockBatch::count());
        $this->assertEquals('80.000', $this->po->items()->orderBy('id')->first()->qty_received);
    }

    public function test_draft_can_be_edited_and_deleted_but_completed_is_locked(): void
    {
        $grn = $this->makeDraft();
        $this->actingAs($this->admin)->get(route('grns.edit', $grn->id))->assertOk();

        $this->actingAs($this->admin)->put(route('grns.update', $grn->id), $this->payload([$this->line(0, 30, 5)], ['notes' => 'updated']))
            ->assertSessionHasNoErrors();
        $this->assertSame('updated', $grn->fresh()->notes);
        $this->assertEquals('25.000', $grn->items()->first()->qty_accepted);

        $this->actingAs($this->admin)->postJson(route('grns.complete', $grn->id))->assertOk();

        $this->actingAs($this->admin)->get(route('grns.edit', $grn->id))
            ->assertRedirect(route('grns.show', $grn->id))->assertSessionHas('error');
        $this->actingAs($this->admin)->put(route('grns.update', $grn->id), $this->payload([$this->line(0, 99)], ['notes' => 'hack']))
            ->assertRedirect(route('grns.show', $grn->id))->assertSessionHas('error');
        $this->assertSame('updated', $grn->fresh()->notes);
        $this->assertEquals('30.000', $grn->items()->first()->qty_received);

        $this->actingAs($this->admin)->deleteJson(route('grns.destroy', $grn->id))->assertStatus(422);
        $this->assertNotNull(Grn::find($grn->id));
        $this->actingAs($this->admin)->postJson(route('grns.complete', $grn->id))->assertStatus(422);

        $draft = $this->makeDraft([$this->line(1, 5)]);
        $this->actingAs($this->admin)->deleteJson(route('grns.destroy', $draft->id))->assertOk();
        $this->assertNull(Grn::find($draft->id));
    }

    public function test_stock_transactions_are_immutable(): void
    {
        $grn = $this->makeDraft();
        $this->actingAs($this->admin)->postJson(route('grns.complete', $grn->id));
        $tx = StockTransaction::first();

        try { $tx->update(['qty_in' => 1]); $this->fail('update allowed'); } catch (LogicException $e) { $this->assertTrue(true); }
        try { $tx->delete(); $this->fail('delete allowed'); } catch (LogicException $e) { $this->assertTrue(true); }
        $this->assertEquals('50.000', $tx->fresh()->qty_in);
    }

    public function test_storage_location_deactivation_guard(): void
    {
        $free = StorageLocation::create(['location_code' => 'LOC-T2', 'name' => 'Free', 'type' => 'dry_store', 'status' => true]);
        $this->actingAs($this->admin)->postJson(route('master.storage-locations.toggle', $free->id))->assertOk();
        $this->assertFalse((bool) $free->fresh()->status);

        $this->makeDraft(); // draft GRN references the location
        $this->actingAs($this->admin)->postJson(route('master.storage-locations.toggle', $this->location->id))
            ->assertStatus(422)->assertJsonPath('success', false);
        $this->assertTrue((bool) $this->location->fresh()->status);
    }

    public function test_storage_location_guard_for_stock_batch_and_item_uom_guards(): void
    {
        $grn = $this->makeDraft();
        $this->actingAs($this->admin)->postJson(route('grns.complete', $grn->id));
        // detach the GRN link so only the batch/transactions reference the location
        $this->assertSame(1, StockBatch::where('storage_location_id', $this->location->id)->count());

        $this->actingAs($this->admin)->postJson(route('master.storage-locations.toggle', $this->location->id))->assertStatus(422);
        $this->actingAs($this->admin)->postJson(route('master.items.toggle', $this->item->id))->assertStatus(422);
        $this->actingAs($this->admin)->postJson(route('master.uoms.toggle', $this->uom->id))->assertStatus(422);
    }

    public function test_po_items_endpoint_and_pages(): void
    {
        $this->actingAs($this->admin)->getJson(route('grns.po-items', $this->po->id))
            ->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.item_code', 'ITM-T1')->assertJsonPath('0.qty_remaining', 100)
            ->assertJsonPath('0.shelf_life_days', 5)->assertJsonPath('0.uom_code', 'KG');

        $this->po->update(['status' => 'draft']);
        $this->actingAs($this->admin)->getJson(route('grns.po-items', $this->po->id))->assertStatus(422);
        $this->po->update(['status' => 'issued']);

        $grn = $this->makeDraft();
        $this->actingAs($this->admin)->get(route('grns.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('grns.create', ['po_id' => $this->po->id]))->assertOk();
        $this->actingAs($this->admin)->get(route('grns.show', $grn->id))->assertOk()->assertSee('GRN-0001');
        $this->actingAs($this->admin)->get(route('purchase-orders.show', $this->po->id))
            ->assertOk()->assertSee('Receive Goods')->assertSee('GRN-0001');
        $this->actingAs($this->admin)->postJson(route('grns.data'), ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()->assertJsonPath('recordsTotal', 1);
    }
}