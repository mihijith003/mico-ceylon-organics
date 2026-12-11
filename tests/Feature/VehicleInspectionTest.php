<?php

namespace Tests\Feature;

use App\Models\Grn;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\VehicleInspection;
use App\Models\VehicleInspectionChecklistItem;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\VehicleInspectionChecklistSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VehicleInspectionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Supplier $supplier;
    private StorageLocation $location;
    private PurchaseOrder $po;
    private $poLine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mico_inventory_test', DB::connection()->getDatabaseName());
        $this->seed(RolePermissionSeeder::class);
        $this->seed(VehicleInspectionChecklistSeeder::class);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('Admin');

        $uom = Uom::create(['code' => 'KG', 'name' => 'Kilogram', 'status' => true]);
        $this->location = StorageLocation::create(['location_code' => 'LOC-T1', 'name' => 'Cold Room', 'type' => 'cold_room', 'status' => true]);
        $this->supplier = Supplier::create(['supplier_code' => 'SUP-T1', 'name' => 'Farm A', 'status' => true]);
        $item = Item::create(['item_code' => 'ITM-T1', 'name' => 'Mango', 'item_type' => 'raw_fruit', 'uom_id' => $uom->id, 'status' => true]);

        $this->po = PurchaseOrder::create([
            'po_number' => 'PO-0001', 'supplier_id' => $this->supplier->id, 'order_date' => '2026-12-10',
            'created_by' => $this->admin->id, 'subtotal' => 1000, 'tax_amount' => 0, 'discount_amount' => 0,
            'grand_total' => 1000, 'status' => 'issued',
        ]);
        $this->poLine = $this->po->items()->create([
            'item_id' => $item->id, 'uom_id' => $uom->id, 'qty_ordered' => 100, 'unit_price' => 100,
            'tax_rate' => 0, 'tax_amount' => 0, 'line_total' => 10000,
        ]);
    }

    private function buildResults(bool $allYes = true): array
    {
        $results = [];
        foreach (VehicleInspectionChecklistItem::active()->get() as $i => $item) {
            $compliant = $allYes || $i > 1;
            $results[$item->id] = [
                'is_compliant' => $compliant ? '1' : '0',
                'comments'     => $compliant ? null : 'Minor issue noted',
            ];
        }
        return $results;
    }

    public function test_seeder_creates_all_10_standard_checklist_items(): void
    {
        $this->assertSame(10, VehicleInspectionChecklistItem::count());
        $this->assertDatabaseHas('vehicle_inspection_checklist_items', ['name' => 'Dedicated Transport', 'sort_order' => 1]);
        $this->assertDatabaseHas('vehicle_inspection_checklist_items', ['name' => 'Lorry fully covered', 'sort_order' => 10]);
    }

    public function test_create_standalone_vehicle_inspection_with_mixed_results(): void
    {
        $this->actingAs($this->admin)->post(route('vehicle-inspections.store'), [
            'vehicle_number'    => 'py-6629',
            'driver_name'       => 'Kamal',
            'inspection_date'   => '2026-12-11',
            'supplier_id'       => $this->supplier->id,
            'purchase_order_id' => $this->po->id,
            'overall_result'    => 'conditional',
            'general_remarks'   => 'Floor slightly dusty',
            'results'           => $this->buildResults(false),
        ])->assertSessionHasNoErrors();

        $vi = VehicleInspection::first();
        $this->assertSame('VI-0001', $vi->inspection_number);
        $this->assertSame('PY-6629', $vi->vehicle_number);
        $this->assertSame('conditional', $vi->overall_result);
        $this->assertSame(10, $vi->results()->count());
        $this->assertSame(8, $vi->yesCount());
        $this->assertSame(2, $vi->noCount());
        $this->assertTrue($vi->isApprovedForGrn());

        $this->actingAs($this->admin)->get(route('vehicle-inspections.show', $vi->id))
            ->assertOk()->assertSee('VI-0001')->assertSee('PY-6629');
    }

    public function test_grn_with_inline_vehicle_inspection_links_both_and_renders_on_show(): void
    {
        $this->actingAs($this->admin)->post(route('grns.store'), [
            'purchase_order_id'   => $this->po->id,
            'received_date'       => '2026-12-11',
            'storage_location_id' => $this->location->id,
            'vi_mode'             => 'inline',
            'vi' => [
                'vehicle_number' => 'wp-4410',
                'driver_name'    => 'Nimal',
                'overall_result' => 'passed',
                'results'        => $this->buildResults(true),
            ],
            'items' => [[
                'purchase_order_item_id' => $this->poLine->id,
                'qty_received'           => 50,
                'qty_rejected'           => 0,
                'unit_cost'              => 100,
            ]],
        ])->assertSessionHasNoErrors();

        $grn = Grn::first();
        $vi  = VehicleInspection::first();

        $this->assertNotNull($grn->vehicle_inspection_id);
        $this->assertSame($vi->id, $grn->vehicle_inspection_id);
        $this->assertSame($grn->id, $vi->grn_id);
        $this->assertSame('WP-4410', $vi->vehicle_number);

        $this->actingAs($this->admin)->get(route('grns.show', $grn->id))
            ->assertOk()
            ->assertSee('VI-0001')
            ->assertSee('WP-4410')
            ->assertSee('Dedicated Transport');
    }

    public function test_rejected_vehicle_inspection_blocks_grn_completion(): void
    {
        $this->actingAs($this->admin)->post(route('grns.store'), [
            'purchase_order_id'   => $this->po->id,
            'received_date'       => '2026-12-11',
            'storage_location_id' => $this->location->id,
            'vi_mode'             => 'inline',
            'vi' => [
                'vehicle_number'  => 'cp-9999',
                'overall_result'  => 'rejected',
                'general_remarks' => 'Signs of insects and oil leak',
                'results'         => $this->buildResults(false),
            ],
            'items' => [[
                'purchase_order_item_id' => $this->poLine->id,
                'qty_received'           => 50,
                'qty_rejected'           => 0,
                'unit_cost'              => 100,
            ]],
        ])->assertSessionHasNoErrors();

        $grn = Grn::first();
        $this->actingAs($this->admin)->postJson(route('grns.complete', $grn->id))
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame('draft', $grn->fresh()->status);
    }

    public function test_checklist_and_inspection_pages_and_datatables_render(): void
    {
        $this->actingAs($this->admin)->get(route('master.inspection-checklist.index'))->assertOk();
        $this->actingAs($this->admin)->postJson(route('master.inspection-checklist.data'), ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()->assertJsonPath('recordsTotal', 10);

        $this->actingAs($this->admin)->get(route('vehicle-inspections.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('vehicle-inspections.create'))->assertOk();
        $this->actingAs($this->admin)->postJson(route('vehicle-inspections.data'), ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()->assertJsonPath('recordsTotal', 0);
    }
}
