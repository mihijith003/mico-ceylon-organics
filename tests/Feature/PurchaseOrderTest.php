<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Supplier $supplier;
    private Item $item;
    private Item $item2;
    private Uom $uom;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mico_inventory_test', DB::connection()->getDatabaseName());
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('Admin');

        $this->uom = Uom::create(['code' => 'KG', 'name' => 'Kilogram', 'status' => true]);
        $this->supplier = Supplier::create(['supplier_code' => 'SUP-T1', 'name' => 'Test Supplier', 'status' => true]);
        $this->item = Item::create([
            'item_code' => 'ITM-T1', 'name' => 'Mango', 'item_type' => 'raw_fruit',
            'uom_id' => $this->uom->id, 'standard_cost' => 90, 'status' => true,
        ]);
        $this->item2 = Item::create([
            'item_code' => 'ITM-T2', 'name' => 'Papaya', 'item_type' => 'raw_fruit',
            'uom_id' => $this->uom->id, 'standard_cost' => 50, 'status' => true,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id'     => $this->supplier->id,
            'order_date'      => '2026-12-10',
            'discount_amount' => 10,
            'items' => [
                ['item_id' => $this->item->id,  'uom_id' => $this->uom->id, 'qty_ordered' => 3.5, 'unit_price' => 100.1234, 'tax_rate' => 8],
                ['item_id' => $this->item2->id, 'uom_id' => $this->uom->id, 'qty_ordered' => 2,   'unit_price' => 50,       'tax_rate' => 0],
            ],
        ], $overrides);
    }

    private function makePo(string $status = 'draft'): PurchaseOrder
    {
        $this->actingAs($this->admin)->post(route('purchase-orders.store'), $this->payload())->assertSessionHasNoErrors();
        $po = PurchaseOrder::latest('id')->first();
        $po->update(['status' => $status]);
        return $po->fresh();
    }

    public function test_create_generates_po_number_and_server_side_totals(): void
    {
        $this->actingAs($this->admin)
            ->post(route('purchase-orders.store'), $this->payload(['subtotal' => 1, 'grand_total' => 1]))
            ->assertSessionHasNoErrors();

        $po = PurchaseOrder::first();
        $this->assertSame('PO-0001', $po->po_number);
        $this->assertSame(1, (int) DB::table('code_counters')->where('prefix', 'PO')->value('last_number'));
        $this->assertSame('draft', $po->status);
        $this->assertEquals($this->admin->id, $po->created_by);

        // line 1: 3.5*100.1234 = 350.4319 -> 350.43 ; tax 8% = 28.03 ; total 378.46
        // line 2: 100.00 ; tax 0
        $this->assertEquals('450.43', $po->subtotal);
        $this->assertEquals('28.03', $po->tax_amount);
        $this->assertEquals('468.46', $po->grand_total); // 450.43 + 28.03 - 10
        $first = $po->items()->orderBy('id')->first();
        $this->assertEquals('378.46', $first->line_total);
        $this->assertEquals('28.03', $first->tax_amount);

        $this->actingAs($this->admin)->post(route('purchase-orders.store'), $this->payload());
        $this->assertSame('PO-0002', PurchaseOrder::latest('id')->first()->po_number);
        $this->assertSame(2, (int) DB::table('code_counters')->where('prefix', 'PO')->value('last_number'));
    }

    public function test_save_and_issue_creates_issued_po(): void
    {
        $this->actingAs($this->admin)->post(route('purchase-orders.store'), $this->payload(['action' => 'issue']));
        $this->assertSame('issued', PurchaseOrder::first()->status);
    }

    public function test_validation_rejects_empty_and_duplicate_lines(): void
    {
        $this->actingAs($this->admin)->post(route('purchase-orders.store'), $this->payload(['items' => [], 'order_date' => '2026-12-10']))
            ->assertSessionHasErrors('items');

        $dup = ['item_id' => $this->item->id, 'uom_id' => $this->uom->id, 'qty_ordered' => 1, 'unit_price' => 1, 'tax_rate' => 0];
        $this->actingAs($this->admin)->post(route('purchase-orders.store'), $this->payload(['items' => [$dup, $dup]]))
            ->assertSessionHasErrors('items.1.item_id');

        $this->actingAs($this->admin)->post(route('purchase-orders.store'), $this->payload(['expected_delivery_date' => '2026-12-01']))
            ->assertSessionHasErrors('expected_delivery_date');

        $this->assertSame(0, PurchaseOrder::count());
    }

    public function test_draft_can_be_edited(): void
    {
        $po = $this->makePo();
        $this->actingAs($this->admin)->get(route('purchase-orders.edit', $po->id))->assertOk();

        $payload = $this->payload(['discount_amount' => 0, 'items' => [
            ['item_id' => $this->item->id, 'uom_id' => $this->uom->id, 'qty_ordered' => 10, 'unit_price' => 20, 'tax_rate' => 10],
        ]]);
        $this->actingAs($this->admin)->put(route('purchase-orders.update', $po->id), $payload)->assertSessionHasNoErrors();

        $po->refresh();
        $this->assertSame(1, $po->items()->count());
        $this->assertEquals('200.00', $po->subtotal);
        $this->assertEquals('20.00', $po->tax_amount);
        $this->assertEquals('220.00', $po->grand_total);
    }

    public function test_issue_transition_and_edit_lock(): void
    {
        $po = $this->makePo();
        $this->actingAs($this->admin)->postJson(route('purchase-orders.issue', $po->id))->assertOk();
        $this->assertSame('issued', $po->fresh()->status);

        $this->actingAs($this->admin)->get(route('purchase-orders.edit', $po->id))
            ->assertRedirect(route('purchase-orders.show', $po->id))->assertSessionHas('error');

        $this->actingAs($this->admin)->put(route('purchase-orders.update', $po->id), $this->payload(['discount_amount' => 99]))
            ->assertRedirect(route('purchase-orders.show', $po->id))->assertSessionHas('error');
        $this->assertEquals('10.00', $po->fresh()->discount_amount);

        // issuing again is rejected
        $this->actingAs($this->admin)->postJson(route('purchase-orders.issue', $po->id))->assertStatus(422);
    }

    public function test_cancel_rules(): void
    {
        $draft = $this->makePo();
        $this->actingAs($this->admin)->postJson(route('purchase-orders.cancel', $draft->id))->assertOk();
        $this->assertSame('cancelled', $draft->fresh()->status);

        $issued = $this->makePo('issued');
        $this->actingAs($this->admin)->postJson(route('purchase-orders.cancel', $issued->id))->assertOk();
        $this->assertSame('cancelled', $issued->fresh()->status);

        $issuedReceived = $this->makePo('issued');
        $issuedReceived->items()->first()->update(['qty_received' => 1]);
        $this->actingAs($this->admin)->postJson(route('purchase-orders.cancel', $issuedReceived->id))->assertStatus(422);
        $this->assertSame('issued', $issuedReceived->fresh()->status);

        foreach (['partially_received', 'received'] as $status) {
            $po = $this->makePo($status);
            $this->actingAs($this->admin)->postJson(route('purchase-orders.cancel', $po->id))->assertStatus(422);
            $this->assertSame($status, $po->fresh()->status);
        }
    }

    public function test_supplier_items_endpoint(): void
    {
        $this->supplier->supplierItems()->create(['item_id' => $this->item->id, 'last_price' => 95, 'lead_time_days' => 3]);

        $res = $this->actingAs($this->admin)->getJson(route('purchase-orders.supplier-items', $this->supplier->id) . '?include_others=1')->assertOk();
        $res->assertJsonCount(1, 'linked')->assertJsonCount(1, 'others');
        $res->assertJsonPath('linked.0.item_code', 'ITM-T1')->assertJsonPath('linked.0.uom_code', 'KG');
    }

    public function test_supplier_with_purchase_order_cannot_be_deactivated(): void
    {
        $this->makePo();

        $this->actingAs($this->admin)->postJson(route('master.suppliers.toggle', $this->supplier->id))
            ->assertStatus(422)->assertJsonPath('success', false)->assertJsonFragment(['message' => 'Cannot deactivate: this supplier has 1 active purchase order(s).']);
        $this->assertTrue((bool) $this->supplier->fresh()->status);
    }

    public function test_index_pages_and_datatable_render(): void
    {
        $po = $this->makePo();
        $this->actingAs($this->admin)->get(route('purchase-orders.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('purchase-orders.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('purchase-orders.show', $po->id))->assertOk()->assertSee($po->po_number);
        $this->actingAs($this->admin)->get(route('purchase-orders.edit', $po->id))->assertOk();
        $this->actingAs($this->admin)->postJson(route('purchase-orders.data'), ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()->assertJsonPath('recordsTotal', 1);
    }
}