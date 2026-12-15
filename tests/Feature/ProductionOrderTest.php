<?php

namespace Tests\Feature;

use App\Models\DailyFruitBatch;
use App\Models\DailyFruitBatchSource;
use App\Models\ProductionBatch;
use App\Models\SalesOrder;
use App\Models\SalesProductionOrder;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use App\Models\User;
use App\Services\ProductionOrderService;
use App\Services\RawIssueService;

class ProductionOrderTest extends SalesOrderTestCase
{
    private StorageLocation $location;
    private int $stockSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->location = StorageLocation::create(['location_code' => 'LOC-T1', 'name' => 'Cold Room', 'type' => 'cold_room']);
    }

    private function stock(float $qty, ?string $expiryOffset, float $cost = 100): StockBatch
    {
        $raw = $this->mango->sourceItem;

        return StockBatch::create([
            'batch_no' => 'SB-T' . (++$this->stockSeq), 'item_id' => $raw->id, 'storage_location_id' => $this->location->id,
            'uom_id' => $raw->uom_id, 'qty_on_hand' => $qty, 'unit_cost' => $cost, 'status' => 'active',
            'expiry_date' => $expiryOffset === null ? null : today()->modify($expiryOffset),
        ]);
    }

    private function approved(float $qty = 250): SalesOrder
    {
        $order = $this->draft();
        $order->items()->update(['qty_ordered' => $qty]);
        $order->update(['status' => 'approved']);

        return $order->fresh('items');
    }

    private function prd(float $qty = 250): SalesProductionOrder
    {
        return app(ProductionOrderService::class)->create($this->approved($qty)->items->first(), [], $this->admin);
    }

    private function batch(SalesProductionOrder $prd, float $qty, array $extra = []): ProductionBatch
    {
        return app(ProductionOrderService::class)->addBatch($prd, $extra + ['planned_qty' => $qty, 'batch_date' => today()->format('Y-m-d')], $this->admin);
    }

    // -- Production orders --------------------------------------------------

    public function test_admin_creates_a_production_order_from_an_approved_line_and_the_sales_order_moves_on(): void
    {
        $order = $this->approved();
        $line = $order->items->first();

        $res = $this->actingAs($this->admin)->postJson(route('production.orders.store'), ['sales_order_item_id' => $line->id]);

        $res->assertOk()->assertJsonPath('success', true);
        $prd = SalesProductionOrder::firstOrFail();
        $this->assertMatchesRegularExpression('/^PRD-\d+$/', $prd->prd_number);
        $this->assertEquals(250, $prd->qty_target);
        $this->assertEquals(15, $prd->yield_ratio);
        $this->assertEquals(3750, $prd->raw_qty_required);
        $this->assertSame($this->mango->source_item_id, $prd->raw_item_id);
        $this->assertSame('planned', $prd->status);
        $this->assertSame('in_production', $order->fresh()->status);
    }

    public function test_only_approved_orders_with_producible_products_can_be_planned_and_only_once_per_line(): void
    {
        $draftLine = $this->draft()->items->first();
        $this->actingAs($this->admin)->postJson(route('production.orders.store'), ['sales_order_item_id' => $draftLine->id])->assertStatus(422);

        $line = $this->approved()->items->first();
        $this->postJson(route('production.orders.store'), ['sales_order_item_id' => $line->id])->assertOk();
        $this->postJson(route('production.orders.store'), ['sales_order_item_id' => $line->id])->assertStatus(422)
            ->assertJsonPath('message', 'This order line already has a production order.');
        $this->assertSame(1, SalesProductionOrder::count());
    }

    public function test_the_yield_ratio_is_fixed_when_the_order_is_created(): void
    {
        $prd = $this->prd();
        $this->mango->update(['yield_ratio' => 20]);

        $this->assertEquals(15, $prd->fresh()->yield_ratio);
        $this->assertEquals(3750, $prd->fresh()->raw_qty_required);
        $this->assertEquals(15, $this->batch($prd, 10)->yield_ratio);
    }

    public function test_cancelling_the_only_production_order_puts_the_sales_order_back_to_approved(): void
    {
        $prd = $this->prd();
        $this->batch($prd, 100);

        $this->actingAs($this->admin)->postJson(route('production.orders.cancel', $prd->id), ['reason' => 'Customer changed mind'])->assertOk();

        $this->assertSame('cancelled', $prd->fresh()->status);
        $this->assertSame('cancelled', $prd->batches()->first()->status);
        $this->assertSame('approved', $prd->salesOrder->fresh()->status);
        // The line is free for a new production order.
        $this->postJson(route('production.orders.store'), ['sales_order_item_id' => $prd->sales_order_item_id])->assertOk();
    }

    public function test_a_production_order_with_issued_raw_fruit_cannot_be_cancelled(): void
    {
        $this->stock(500, '+30 days');
        $prd = $this->prd();
        $batch = $this->batch($prd, 10);
        app(RawIssueService::class)->issue($batch, $this->admin);

        $this->actingAs($this->admin)->postJson(route('production.orders.cancel', $prd->id), ['reason' => 'Oops'])->assertStatus(422);
        $this->assertSame('in_progress', $prd->fresh()->status);
    }

    // -- Batch cap ----------------------------------------------------------

    public function test_a_batch_over_the_remaining_target_needs_an_override_reason(): void
    {
        $prd = $this->prd(250);
        $url = route('production.orders.batches.store', $prd->id);
        $date = today()->format('Y-m-d');

        $this->actingAs($this->admin)->postJson($url, ['planned_qty' => 200, 'batch_date' => $date])->assertOk();

        $this->postJson($url, ['planned_qty' => 100, 'batch_date' => $date])
            ->assertStatus(422)->assertJsonPath('needs_override', true);
        $this->assertSame(1, $prd->batches()->count());

        $this->postJson($url, ['planned_qty' => 100, 'batch_date' => $date, 'override_reason' => 'Extra for samples'])->assertOk();
        $over = $prd->batches()->orderByDesc('id')->first();
        $this->assertSame('Extra for samples', $over->override_reason);
        $this->assertEquals(1500, $over->raw_qty_planned);
        $this->assertMatchesRegularExpression('/^PB-\d+$/', $over->batch_no);
    }

    public function test_a_batch_up_to_exactly_the_remaining_target_needs_no_override(): void
    {
        $prd = $this->prd(250);
        $this->batch($prd, 100);

        $this->assertNull($this->batch($prd, 150)->override_reason);
    }

    public function test_the_cap_counts_actual_output_of_completed_batches_and_planned_qty_of_open_ones(): void
    {
        $prd = $this->prd(250);
        $done = $this->batch($prd, 200);
        $done->update(['status' => 'completed', 'actual_finished_qty' => 150]);
        $this->batch($prd, 50); // open, counts as planned 50

        $this->assertEquals(200, app(ProductionOrderService::class)->committed($prd));
        $this->assertNull($this->batch($prd, 50)->override_reason);   // 150 + 50 + 50 = 250
        $this->expectException(\App\Services\BatchCapExceeded::class);
        $this->batch($prd, 1);
    }

    public function test_a_cancelled_batch_frees_its_quantity(): void
    {
        $prd = $this->prd(250);
        $first = $this->batch($prd, 250);
        app(RawIssueService::class)->cancel($first, 'Wrong date', $this->admin);

        $this->assertNull($this->batch($prd, 250)->override_reason);
    }

    // -- Raw issue (FEFO) ---------------------------------------------------

    public function test_raw_fruit_is_issued_first_expiry_first_out_skipping_expired_stock(): void
    {
        $late    = $this->stock(100, '+30 days');
        $soon    = $this->stock(100, '+10 days');
        $noDate  = $this->stock(100, null);
        $expired = $this->stock(100, '-1 day');
        $prd = $this->prd();
        $batch = $this->batch($prd, 10); // needs 150 kg

        $this->actingAs($this->admin)->postJson(route('production.batches.issue-raw', $batch->id))->assertOk();

        $this->assertEquals(0, $soon->fresh()->qty_on_hand);
        $this->assertSame('exhausted', $soon->fresh()->status);
        $this->assertEquals(50, $late->fresh()->qty_on_hand);
        $this->assertEquals(100, $noDate->fresh()->qty_on_hand);
        $this->assertEquals(100, $expired->fresh()->qty_on_hand);

        $batch->refresh();
        $this->assertSame('raw_issued', $batch->status);
        $this->assertEquals(150, $batch->raw_qty_issued);
        $this->assertSame('in_progress', $prd->fresh()->status);
        $this->assertEquals([100.0, 50.0], $batch->rawIssues()->orderBy('id')->pluck('qty')->map(fn ($q) => (float) $q)->all());

        $out = StockTransaction::where('reference_type', 'PRODUCTION_BATCH')->where('reference_id', $batch->id)->orderBy('id')->get();
        $this->assertCount(2, $out);
        $this->assertSame('PRODUCTION_OUT', $out[0]->transaction_type);
        $this->assertEquals(100, $out[0]->qty_out);
        $this->assertSame($batch->batch_no, $out[0]->reference_number);
        $this->assertEquals(0, $out[0]->balance_qty_after);
        $this->assertEquals(50, $out[1]->balance_qty_after);
    }

    public function test_stock_without_an_expiry_date_is_used_after_dated_stock(): void
    {
        $noDate = $this->stock(100, null);
        $dated  = $this->stock(100, '+60 days');
        $batch = $this->batch($this->prd(), 5); // 75 kg

        app(RawIssueService::class)->issue($batch, $this->admin);

        $this->assertEquals(25, $dated->fresh()->qty_on_hand);
        $this->assertEquals(100, $noDate->fresh()->qty_on_hand);
    }

    public function test_an_issue_with_not_enough_stock_is_refused_and_writes_nothing(): void
    {
        $a = $this->stock(100, '+10 days');
        $this->stock(50, '-2 days'); // expired, must not count
        $prd = $this->prd();
        $batch = $this->batch($prd, 10); // needs 150

        $this->actingAs($this->admin)->postJson(route('production.batches.issue-raw', $batch->id))
            ->assertStatus(422)->assertJsonFragment(['message' => 'Not enough raw fruit. Required 150.000 kg, available 100.000 kg, short by 50.000 kg. Nothing was issued.']);

        $this->assertEquals(100, $a->fresh()->qty_on_hand);
        $this->assertSame('planned', $batch->fresh()->status);
        $this->assertSame('planned', $prd->fresh()->status);
        $this->assertSame(0, $batch->rawIssues()->count());
        $this->assertSame(0, StockTransaction::where('reference_type', 'PRODUCTION_BATCH')->count());
    }

    public function test_raw_fruit_can_only_be_issued_once_per_batch(): void
    {
        $stock = $this->stock(1000, '+30 days');
        $batch = $this->batch($this->prd(), 10);

        $this->actingAs($this->admin)->postJson(route('production.batches.issue-raw', $batch->id))->assertOk();
        $this->postJson(route('production.batches.issue-raw', $batch->id))->assertStatus(422);

        $this->assertEquals(850, $stock->fresh()->qty_on_hand);
        $this->assertSame(1, $batch->rawIssues()->count());
    }

    public function test_the_preview_shows_what_would_be_taken_and_any_shortfall_without_changing_stock(): void
    {
        $a = $this->stock(40, '+5 days');
        $b = $this->stock(40, '+9 days');
        $batch = $this->batch($this->prd(), 10); // 150

        $preview = app(RawIssueService::class)->preview($batch);

        $this->assertEquals(150, $preview['required']);
        $this->assertEquals(80, $preview['available']);
        $this->assertEquals(70, $preview['shortfall']);
        $this->assertCount(2, $preview['plan']);
        $this->assertEquals(40, $a->fresh()->qty_on_hand);
        $this->assertEquals(40, $b->fresh()->qty_on_hand);
    }

    public function test_a_matching_daily_fruit_batch_is_kept_in_step(): void
    {
        $stock = $this->stock(100, '+30 days');
        $daily = DailyFruitBatch::create([
            'batch_code' => 'FB-T1', 'batch_label' => 'Day 1', 'intake_date' => today(), 'item_id' => $stock->item_id, 'uom_id' => $stock->uom_id,
            'total_received_qty' => 100, 'qty_remaining' => 100, 'total_raw_cost' => 10000, 'weighted_unit_cost' => 100, 'status' => 'open', 'created_by' => $this->admin->id,
        ]);
        DailyFruitBatchSource::create(['daily_fruit_batch_id' => $daily->id, 'stock_batch_id' => $stock->id, 'allocated_qty' => 100, 'unit_cost' => 100, 'line_cost' => 10000]);

        $batch = $this->batch($this->prd(), 4); // 60 kg
        app(RawIssueService::class)->issue($batch, $this->admin);
        $this->assertEquals(40, $daily->fresh()->qty_remaining);
        $this->assertSame('in_processing', $daily->fresh()->status);

        $second = $this->batch($batch->productionOrder, 3); // 45 kg, 40 left
        $this->expectExceptionMessage('Not enough raw fruit');
        app(RawIssueService::class)->issue($second, $this->admin);
    }

    public function test_cancelling_an_issued_batch_returns_the_stock_and_the_daily_batch_quantity(): void
    {
        $stock = $this->stock(100, '+30 days');
        $daily = DailyFruitBatch::create([
            'batch_code' => 'FB-T2', 'batch_label' => 'Day 1', 'intake_date' => today(), 'item_id' => $stock->item_id, 'uom_id' => $stock->uom_id,
            'total_received_qty' => 100, 'qty_remaining' => 100, 'total_raw_cost' => 10000, 'weighted_unit_cost' => 100, 'status' => 'open', 'created_by' => $this->admin->id,
        ]);
        DailyFruitBatchSource::create(['daily_fruit_batch_id' => $daily->id, 'stock_batch_id' => $stock->id, 'allocated_qty' => 100, 'unit_cost' => 100, 'line_cost' => 10000]);
        $batch = $this->batch($this->prd(), 6); // 90 kg
        app(RawIssueService::class)->issue($batch, $this->admin);
        $this->assertEquals(10, $stock->fresh()->qty_on_hand);

        $this->actingAs($this->admin)->postJson(route('production.batches.cancel', $batch->id), ['reason' => 'Fruit spoiled'])->assertOk();

        $this->assertEquals(100, $stock->fresh()->qty_on_hand);
        $this->assertSame('active', $stock->fresh()->status);
        $this->assertEquals(100, $daily->fresh()->qty_remaining);
        $this->assertSame('open', $daily->fresh()->status);
        $this->assertSame('cancelled', $batch->fresh()->status);
        $back = StockTransaction::where('reference_type', 'PRODUCTION_BATCH')->where('transaction_type', 'ADJUSTMENT_IN')->first();
        $this->assertEquals(90, $back->qty_in);
        $this->assertEquals(100, $back->balance_qty_after);
    }

    public function test_a_batch_that_has_started_cutting_cannot_be_cancelled(): void
    {
        $this->stock(500, '+30 days');
        $batch = $this->batch($this->prd(), 10);
        app(RawIssueService::class)->issue($batch, $this->admin);
        $batch->update(['status' => 'cutting']);

        $this->actingAs($this->admin)->postJson(route('production.batches.cancel', $batch->id), ['reason' => 'No'])->assertStatus(422);
    }

    // -- Progress -----------------------------------------------------------

    public function test_completing_batches_updates_progress_and_finishes_the_orders(): void
    {
        $service = app(ProductionOrderService::class);
        $prd = $this->prd(250);
        $line = $prd->salesOrderItem;

        $first = $this->batch($prd, 100);
        $first->update(['status' => 'completed', 'actual_finished_qty' => 90]);
        $service->recalculate($prd);
        $this->assertEquals(90, $prd->fresh()->qty_completed);
        $this->assertEquals(90, $line->fresh()->qty_produced);

        $second = $this->batch($prd, 160, ['override_reason' => 'Top up']);
        $second->update(['status' => 'completed', 'actual_finished_qty' => 160]);
        $prd->update(['status' => 'in_progress']);
        $service->recalculate($prd);

        $this->assertSame('completed', $prd->fresh()->status);
        $this->assertEquals(250, $line->fresh()->qty_produced);
        $this->assertSame('completed', $prd->salesOrder->fresh()->status);
    }

    public function test_an_order_can_be_closed_short_with_a_reason_once_no_batch_is_open(): void
    {
        $service = app(ProductionOrderService::class);
        $prd = $this->prd(250);
        $prd->update(['status' => 'in_progress']);
        $open = $this->batch($prd, 100);

        $this->actingAs($this->admin)->postJson(route('production.orders.close', $prd->id), ['reason' => 'Out of fruit'])->assertStatus(422);

        $open->update(['status' => 'completed', 'actual_finished_qty' => 80]);
        $service->recalculate($prd);
        $this->postJson(route('production.orders.close', $prd->id), ['reason' => 'Out of fruit'])->assertOk();

        $prd->refresh();
        $this->assertSame('completed', $prd->status);
        $this->assertSame('Out of fruit', $prd->close_reason);
        $this->assertSame($this->admin->id, $prd->closed_by);
        $this->assertSame('completed', $prd->salesOrder->fresh()->status);
        $this->assertEquals(80, $prd->salesOrderItem->fresh()->qty_produced);
    }

    // -- Pages and access ---------------------------------------------------

    public function test_pages_and_data_endpoints_render_for_admin(): void
    {
        $this->stock(500, '+30 days');
        $prd = $this->prd();
        $batch = $this->batch($prd, 10);

        $this->actingAs($this->admin);
        $this->get(route('production.orders.index'))->assertOk();
        $this->postJson(route('production.orders.data'), ['draw' => 1, 'start' => 0, 'length' => 10])->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->get(route('production.orders.show', $prd->id))->assertOk()->assertSee($prd->prd_number);
        $this->get(route('production.batches.index'))->assertOk();
        $this->postJson(route('production.batches.data'), ['draw' => 1, 'start' => 0, 'length' => 10])->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->get(route('production.batches.show', $batch->id))->assertOk()->assertSee('Issue Raw Fruit');
        $this->get(route('sales-orders.show', $prd->sales_order_id))->assertOk()->assertSee($prd->prd_number);

        app(RawIssueService::class)->issue($batch, $this->admin);
        $this->get(route('production.batches.show', $batch->id))->assertOk()->assertSee('Rs. 100.00');
    }

    public function test_create_production_order_button_shows_for_approved_orders(): void
    {
        $order = $this->approved();

        $this->actingAs($this->admin)->get(route('sales-orders.show', $order->id))->assertOk()->assertSee('Create PRD');
    }

    public function test_production_staff_can_view_batches_but_not_costs_or_stock_actions(): void
    {
        $this->stock(500, '+30 days');
        $prd = $this->prd();
        $issued = $this->batch($prd, 10);
        app(RawIssueService::class)->issue($issued, $this->admin);
        $planned = $this->batch($prd, 5);
        $staff = $this->makeUser('Production Staff');

        $this->actingAs($staff);
        $this->get(route('production.batches.index'))->assertOk();
        $this->postJson(route('production.batches.data'), ['draw' => 1, 'start' => 0, 'length' => 10])->assertOk();
        $this->get(route('production.batches.show', $issued->id))->assertOk()->assertDontSee('Rs. 100.00')->assertDontSee('Unit cost');
        $this->get(route('production.batches.show', $planned->id))->assertOk()->assertDontSee('Issue Raw Fruit');

        $this->postJson(route('production.batches.issue-raw', $planned->id))->assertForbidden();
        $this->postJson(route('production.batches.cancel', $planned->id), ['reason' => 'x y z'])->assertForbidden();
        $this->get(route('production.orders.index'))->assertForbidden();
        $this->get(route('production.orders.show', $prd->id))->assertForbidden();
        $this->postJson(route('production.orders.store'), ['sales_order_item_id' => $prd->sales_order_item_id])->assertForbidden();
        $this->postJson(route('production.orders.batches.store', $prd->id), ['planned_qty' => 1, 'batch_date' => today()->format('Y-m-d')])->assertForbidden();
        $this->assertSame('planned', $planned->fresh()->status);
    }

    public function test_suppliers_and_customers_cannot_reach_production_urls(): void
    {
        $prd = $this->prd();
        $batch = $this->batch($prd, 5);
        $supplier = $this->makeUser('Supplier');
        $customerUser = $this->makeUser('Customer', ['customer_id' => $this->customer->id]);

        foreach ([$supplier, $customerUser] as $user) {
            $this->actingAs($user);
            $this->get(route('production.orders.index'))->assertForbidden();
            $this->get(route('production.orders.show', $prd->id))->assertForbidden();
            $this->get(route('production.batches.index'))->assertForbidden();
            $this->get(route('production.batches.show', $batch->id))->assertForbidden();
            $this->postJson(route('production.batches.issue-raw', $batch->id))->assertForbidden();
            $this->postJson(route('production.orders.store'), ['sales_order_item_id' => $prd->sales_order_item_id])->assertForbidden();
        }
    }
}
