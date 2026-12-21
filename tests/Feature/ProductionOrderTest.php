<?php

namespace Tests\Feature;

use App\Models\DailyFruitBatch;
use App\Models\DailyFruitBatchSource;
use App\Models\Employee;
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
    private Employee $sorter;
    private int $stockSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->location = StorageLocation::create(['location_code' => 'LOC-T1', 'name' => 'Cold Room', 'type' => 'cold_room']);
        $this->sorter = Employee::create(['employee_code' => 'EMP-S1', 'name' => 'Sorter', 'designation' => 'other', 'status' => true]);
    }

    /** A round request that takes $qty kg (default: the whole requirement) as ripe fruit, oldest expiry first. */
    private function fefoPayload(ProductionBatch $batch, ?float $qty = null): array
    {
        $left = $qty ?? (float) $batch->raw_qty_planned;
        $lines = [];
        foreach (app(RawIssueService::class)->lots($batch->load('productionOrder')) as $lot) {
            if ($left <= 0) {
                break;
            }
            $take = min($left, $lot['balance']);
            $lines[] = ['stock_batch_id' => $lot['id'], 'picked' => $take, 'ripe' => $take];
            $left -= $take;
        }

        return ['lines' => $lines, 'sorted_by_employee_id' => $this->sorter->id];
    }

    private function issueAll(ProductionBatch $batch): void
    {
        app(RawIssueService::class)->issueRound($batch, $this->fefoPayload($batch), $this->admin);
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
        $this->issueAll($batch);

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

        $this->actingAs($this->admin)->postJson(route('production.batches.issue-raw', $batch->id), $this->fefoPayload($batch))->assertOk();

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

        $this->issueAll($batch);

        $this->assertEquals(25, $dated->fresh()->qty_on_hand);
        $this->assertEquals(100, $noDate->fresh()->qty_on_hand);
    }

    public function test_picking_more_than_a_lot_holds_or_from_an_expired_lot_is_refused_and_writes_nothing(): void
    {
        $a = $this->stock(100, '+10 days');
        $expired = $this->stock(50, '-2 days');
        $prd = $this->prd();
        $batch = $this->batch($prd, 10); // needs 150
        $this->actingAs($this->admin);

        $over = ['sorted_by_employee_id' => $this->sorter->id, 'lines' => [['stock_batch_id' => $a->id, 'picked' => 150, 'ripe' => 150]]];
        $this->postJson(route('production.batches.issue-raw', $batch->id), $over)->assertStatus(422)
            ->assertJsonFragment(['message' => "{$a->batch_no} only has 100.000 kg on hand, but 150.000 kg was picked. Nothing was issued."]);

        $old = ['sorted_by_employee_id' => $this->sorter->id, 'lines' => [['stock_batch_id' => $expired->id, 'picked' => 10, 'ripe' => 10]]];
        $this->postJson(route('production.batches.issue-raw', $batch->id), $old)->assertStatus(422);

        $this->assertEquals(100, $a->fresh()->qty_on_hand);
        $this->assertEquals(50, $expired->fresh()->qty_on_hand);
        $this->assertSame('planned', $batch->fresh()->status);
        $this->assertSame('planned', $prd->fresh()->status);
        $this->assertSame(0, $batch->rawIssues()->count());
        $this->assertSame(0, StockTransaction::where('reference_type', 'PRODUCTION_BATCH')->count());
    }

    public function test_no_more_rounds_are_accepted_once_the_requirement_is_met(): void
    {
        $stock = $this->stock(1000, '+30 days');
        $batch = $this->batch($this->prd(), 10);

        $this->actingAs($this->admin)->postJson(route('production.batches.issue-raw', $batch->id), $this->fefoPayload($batch))->assertOk();
        $this->postJson(route('production.batches.issue-raw', $batch->id), $this->fefoPayload($batch, 5))->assertStatus(422);

        $this->assertEquals(850, $stock->fresh()->qty_on_hand);
        $this->assertSame(1, $batch->rawIssues()->count());
        $this->assertSame('raw_issued', $batch->fresh()->status);
    }

    public function test_the_lots_list_is_oldest_expiry_first_skips_expired_and_changes_nothing(): void
    {
        $a = $this->stock(40, '+9 days');
        $b = $this->stock(40, '+5 days');
        $this->stock(40, '-1 day');
        $noDate = $this->stock(40, null);
        $batch = $this->batch($this->prd(), 10); // 150

        $lots = app(RawIssueService::class)->lots($batch->load('productionOrder'));

        $this->assertSame([$b->id, $a->id, $noDate->id], $lots->pluck('id')->all());
        $this->assertSame([1, 2, 3], $lots->pluck('rank')->all());
        $this->assertEquals(150, app(RawIssueService::class)->progress($batch)['required']);
        $this->assertEquals(150, app(RawIssueService::class)->progress($batch)['remaining']);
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
        $this->issueAll($batch);
        $this->assertEquals(40, $daily->fresh()->qty_remaining);
        $this->assertSame('in_processing', $daily->fresh()->status);

        $second = $this->batch($batch->productionOrder, 3); // 45 kg, 40 left
        $this->expectExceptionMessage('only has 40.000 kg on hand');
        app(RawIssueService::class)->issueRound($second, ['sorted_by_employee_id' => $this->sorter->id, 'lines' => [['stock_batch_id' => $stock->id, 'picked' => 45, 'ripe' => 45]]], $this->admin);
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
        $this->issueAll($batch);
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
        $this->issueAll($batch);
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
        $this->get(route('production.batches.show', $batch->id))->assertOk()->assertSee('Sort & Issue Round');
        $this->get(route('sales-orders.show', $prd->sales_order_id))->assertOk()->assertSee($prd->prd_number);

        $this->issueAll($batch);
        $this->get(route('production.batches.show', $batch->id))->assertOk()->assertSee('Rs. 100.00');
    }

    public function test_create_production_order_button_shows_for_approved_orders(): void
    {
        $order = $this->approved();

        $this->actingAs($this->admin)->get(route('sales-orders.show', $order->id))->assertOk()->assertSee('Create PRD');
    }

    public function test_production_staff_can_view_batches_and_issue_a_round_but_not_see_costs_or_cancel(): void
    {
        $this->stock(500, '+30 days');
        $prd = $this->prd();
        $issued = $this->batch($prd, 10);
        $this->issueAll($issued);
        $planned = $this->batch($prd, 5);
        $staff = $this->makeUser('Production Staff');

        $this->actingAs($staff);
        $this->get(route('production.batches.index'))->assertOk();
        $this->postJson(route('production.batches.data'), ['draw' => 1, 'start' => 0, 'length' => 10])->assertOk();
        $this->get(route('production.batches.show', $issued->id))->assertOk()->assertDontSee('Rs. 100.00')->assertDontSee('Unit cost');
        $this->get(route('production.batches.show', $planned->id))->assertOk()->assertSee('Sort & Issue Round');

        // Staff may sort and issue a round, but not cancel, close short or complete.
        $this->postJson(route('production.batches.issue-raw', $planned->id), $this->fefoPayload($planned, 10))->assertOk();
        $this->postJson(route('production.batches.raw.close-short', $planned->id), ['reason' => 'x y z'])->assertForbidden();
        $this->postJson(route('production.batches.cancel', $planned->id), ['reason' => 'x y z'])->assertForbidden();
        $this->get(route('production.orders.index'))->assertForbidden();
        $this->get(route('production.orders.show', $prd->id))->assertForbidden();
        $this->postJson(route('production.orders.store'), ['sales_order_item_id' => $prd->sales_order_item_id])->assertForbidden();
        $this->postJson(route('production.orders.batches.store', $prd->id), ['planned_qty' => 1, 'batch_date' => today()->format('Y-m-d')])->assertForbidden();
        $this->assertSame('raw_issuing', $planned->fresh()->status);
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

    // -- Sorting during issue (raw sorting Phase B) --------------------------

    private function round(ProductionBatch $batch, array $lines, array $extra = [], $user = null)
    {
        return $this->actingAs($user ?? $this->admin)->postJson(route('production.batches.issue-raw', $batch->id),
            $extra + ['sorted_by_employee_id' => $this->sorter->id, 'lines' => $lines]);
    }

    public function test_a_sorted_round_takes_ripe_and_waste_off_the_lot_and_leaves_unripe_where_it_was(): void
    {
        $lot = $this->stock(500, '+20 days', 120);
        $batch = $this->batch($this->prd(), 10); // needs 150

        $this->round($batch, [['stock_batch_id' => $lot->id, 'picked' => 100, 'ripe' => 70, 'unripe' => 20, 'rotten' => 6, 'damaged' => 4, 'waste_reason' => 'Spoiled in storage']])
            ->assertOk()->assertJsonPath('message', 'Round 1 recorded.');

        $lot->refresh();
        $this->assertEquals(420, $lot->qty_on_hand, '500 less 70 ripe less 10 written off; the 20 unripe never left');
        $this->assertSame('SB-T1', $lot->batch_no);
        $this->assertEquals(120, $lot->unit_cost);
        $this->assertSame(today()->modify('+20 days')->format('Y-m-d'), $lot->expiry_date->format('Y-m-d'));

        $out = StockTransaction::where('stock_batch_id', $lot->id)->where('transaction_type', 'PRODUCTION_OUT')->firstOrFail();
        $waste = StockTransaction::where('stock_batch_id', $lot->id)->where('transaction_type', 'WASTE_OUT')->firstOrFail();
        $this->assertEquals(70, $out->qty_out);
        $this->assertEquals(420, $waste->balance_qty_after);
        $this->assertEquals(10, $waste->qty_out);
        $this->assertSame(2, StockTransaction::where('stock_batch_id', $lot->id)->count(), 'no ledger row for the unripe 20 kg');

        $row = $batch->rawIssues()->firstOrFail();
        $this->assertEquals([100, 70, 20, 6, 4], [(float) $row->qty_picked, (float) $row->qty_ripe, (float) $row->qty_unripe_returned, (float) $row->qty_rotten, (float) $row->qty_damaged]);
        $this->assertSame($this->sorter->id, $row->sorted_by_employee_id);
        $this->assertSame('Spoiled in storage', $row->waste_reason);
        $this->assertSame(1, $row->issue_round);

        $batch->refresh();
        $this->assertEquals(70, $batch->raw_qty_issued);
        $this->assertEquals(100, $batch->raw_qty_picked);
        $this->assertEquals(10, $batch->raw_qty_rejected);
        $this->assertEquals(20, $batch->raw_qty_returned);
        $this->assertSame('raw_issuing', $batch->status);
        $this->assertSame('in_progress', $batch->productionOrder->fresh()->status);
    }

    public function test_the_sorted_quantities_must_add_up_to_the_picked_quantity(): void
    {
        $lot = $this->stock(500, '+20 days');
        $batch = $this->batch($this->prd(), 10);

        $this->round($batch, [['stock_batch_id' => $lot->id, 'picked' => 100, 'ripe' => 70, 'unripe' => 20]])->assertStatus(422);
        $this->assertEquals(500, $lot->fresh()->qty_on_hand);
        $this->assertSame(0, $batch->rawIssues()->count());
        $this->assertSame('planned', $batch->fresh()->status);
    }

    public function test_waste_needs_a_reason_and_other_needs_a_note_and_a_lot_cannot_repeat(): void
    {
        $lot = $this->stock(500, '+20 days');
        $batch = $this->batch($this->prd(), 10);
        $line = ['stock_batch_id' => $lot->id, 'picked' => 10, 'ripe' => 8, 'rotten' => 2];

        $this->round($batch, [$line])->assertStatus(422);
        $this->round($batch, [$line + ['waste_reason' => 'Other']])->assertStatus(422);
        $this->round($batch, [$line + ['waste_reason' => 'Not a listed reason']])->assertStatus(422);
        $this->round($batch, [$line + ['waste_reason' => 'Other', 'notes' => 'Fell off the truck']])->assertOk();

        $other = $this->batch($this->prd(), 10);
        $this->round($other, [['stock_batch_id' => $lot->id, 'picked' => 5, 'ripe' => 5], ['stock_batch_id' => $lot->id, 'picked' => 5, 'ripe' => 5]])->assertStatus(422);
    }

    public function test_a_lot_that_is_not_first_to_expire_is_allowed_with_a_warning_and_a_log_entry(): void
    {
        $soon = $this->stock(100, '+3 days');
        $later = $this->stock(100, '+30 days');
        $batch = $this->batch($this->prd(), 10);

        $res = $this->round($batch, [['stock_batch_id' => $later->id, 'picked' => 20, 'ripe' => 20]])->assertOk();

        $this->assertNotEmpty($res->json('warnings'));
        $this->assertEquals(80, $later->fresh()->qty_on_hand);
        $this->assertEquals(100, $soon->fresh()->qty_on_hand);
        $this->assertTrue(\Spatie\Activitylog\Models\Activity::where('description', 'like', '%first-expiry%')->orWhere('description', 'like', '%FEFO%')->orWhere('description', 'like', '%expir%')->exists());
    }

    public function test_several_rounds_reach_the_target_and_move_the_status_on(): void
    {
        $lot = $this->stock(1000, '+20 days');
        $batch = $this->batch($this->prd(), 10); // 150

        $this->round($batch, [['stock_batch_id' => $lot->id, 'picked' => 100, 'ripe' => 80, 'unripe' => 20]])->assertOk();
        $this->assertSame('raw_issuing', $batch->fresh()->status);

        $this->round($batch, [['stock_batch_id' => $lot->id, 'picked' => 80, 'ripe' => 70, 'rotten' => 10, 'waste_reason' => 'Pest damage']])
            ->assertOk()->assertJsonPath('message', 'Round 2 recorded.');

        $batch->refresh();
        $this->assertSame('raw_issued', $batch->status);
        $this->assertEquals(150, $batch->raw_qty_issued);
        $this->assertEquals(180, $batch->raw_qty_picked);
        $this->assertSame([1, 2], $batch->rawIssues()->orderBy('id')->pluck('issue_round')->all());
        $this->assertEquals(840, $lot->fresh()->qty_on_hand);
    }

    public function test_ripe_above_the_remaining_requirement_needs_an_admin_and_a_reason(): void
    {
        $lot = $this->stock(1000, '+20 days');
        $batch = $this->batch($this->prd(), 10); // 150
        $over = [['stock_batch_id' => $lot->id, 'picked' => 160, 'ripe' => 160]];
        $staff = $this->makeUser('Production Staff');

        $this->round($batch, $over, [], $staff)->assertStatus(422);
        $this->round($batch, $over, [], $this->admin)->assertStatus(422);
        $this->assertSame(0, $batch->rawIssues()->count());

        $this->round($batch, $over, ['override_reason' => 'Fruit was fully ripe'], $this->admin)->assertOk();
        $this->assertEquals(160, $batch->fresh()->raw_qty_issued);
        $this->assertSame('raw_issued', $batch->fresh()->status);
    }

    public function test_the_sorter_must_be_an_active_employee(): void
    {
        $lot = $this->stock(100, '+20 days');
        $batch = $this->batch($this->prd(), 10);
        $this->sorter->update(['status' => false]);

        $this->round($batch, [['stock_batch_id' => $lot->id, 'picked' => 10, 'ripe' => 10]])->assertStatus(422);
        $this->assertEquals(100, $lot->fresh()->qty_on_hand);
    }

    public function test_two_rounds_cannot_pick_more_than_the_lot_holds(): void
    {
        $lot = $this->stock(100, '+20 days');
        $batch = $this->batch($this->prd(), 10);

        $this->round($batch, [['stock_batch_id' => $lot->id, 'picked' => 60, 'ripe' => 40, 'unripe' => 20]])->assertOk();
        $this->assertEquals(60, $lot->fresh()->qty_on_hand);
        $this->round($batch, [['stock_batch_id' => $lot->id, 'picked' => 70, 'ripe' => 70]])->assertStatus(422);
        $this->assertEquals(60, $lot->fresh()->qty_on_hand);
        $this->assertSame(1, $batch->rawIssues()->count());
    }

    public function test_admin_closes_a_batch_short_only_with_ripe_fruit_and_a_reason(): void
    {
        $lot = $this->stock(500, '+20 days');
        $batch = $this->batch($this->prd(), 10);
        $url = route('production.batches.raw.close-short', $batch->id);

        $this->actingAs($this->admin)->postJson($url, ['reason' => 'Not enough ripe fruit today'])->assertStatus(422);

        $this->round($batch, [['stock_batch_id' => $lot->id, 'picked' => 100, 'ripe' => 90, 'unripe' => 10]])->assertOk();
        $this->actingAs($this->makeUser('Production Staff'))->postJson($url, ['reason' => 'Not enough ripe fruit today'])->assertForbidden();
        $this->actingAs($this->admin)->postJson($url, ['reason' => 'x'])->assertStatus(422);
        $this->postJson($url, ['reason' => 'Not enough ripe fruit today'])->assertOk();

        $batch->refresh();
        $this->assertSame('raw_issued', $batch->status);
        $this->assertSame('Not enough ripe fruit today', $batch->raw_short_reason);
        $this->assertEquals(150, $batch->raw_qty_planned, 'the planned quantity is left alone');
        $this->assertEquals(90, $batch->raw_qty_issued);
    }

    public function test_cancelling_returns_only_the_ripe_fruit_and_written_off_fruit_stays_lost(): void
    {
        $lot = $this->stock(500, '+20 days');
        $batch = $this->batch($this->prd(), 10);
        $this->round($batch, [['stock_batch_id' => $lot->id, 'picked' => 100, 'ripe' => 70, 'unripe' => 20, 'rotten' => 10, 'waste_reason' => 'Rotten on arrival']])->assertOk();
        $this->assertEquals(420, $lot->fresh()->qty_on_hand);

        $this->postJson(route('production.batches.cancel', $batch->id), ['reason' => 'Order changed'])->assertOk();

        $this->assertEquals(490, $lot->fresh()->qty_on_hand, '420 + 70 ripe back; the 10 written off stay lost');
        $back = StockTransaction::where('stock_batch_id', $lot->id)->where('transaction_type', 'ADJUSTMENT_IN')->firstOrFail();
        $this->assertEquals(70, $back->qty_in);
        $this->assertEquals(490, $back->balance_qty_after);
    }

    public function test_a_sorted_round_keeps_the_daily_fruit_batch_in_step_for_ripe_and_waste(): void
    {
        $stock = $this->stock(100, '+20 days');
        $daily = DailyFruitBatch::create([
            'batch_code' => 'FB-S1', 'batch_label' => 'Day S', 'intake_date' => today(), 'item_id' => $stock->item_id, 'uom_id' => $stock->uom_id,
            'total_received_qty' => 100, 'qty_remaining' => 100, 'total_raw_cost' => 10000, 'weighted_unit_cost' => 100, 'status' => 'open', 'created_by' => $this->admin->id,
        ]);
        DailyFruitBatchSource::create(['daily_fruit_batch_id' => $daily->id, 'stock_batch_id' => $stock->id, 'allocated_qty' => 100, 'unit_cost' => 100, 'line_cost' => 10000]);
        $batch = $this->batch($this->prd(), 10);

        $this->round($batch, [['stock_batch_id' => $stock->id, 'picked' => 50, 'ripe' => 40, 'unripe' => 5, 'damaged' => 5, 'waste_reason' => 'Damaged in transport']])->assertOk();

        $this->assertEquals(55, $daily->fresh()->qty_remaining, 'ripe 40 and written-off 5 leave; unripe 5 never did');
    }

    public function test_the_cutting_cap_follows_the_ripe_quantity(): void
    {
        $lot = $this->stock(500, '+20 days');
        $batch = $this->batch($this->prd(), 10);
        $this->round($batch, [['stock_batch_id' => $lot->id, 'picked' => 200, 'ripe' => 150, 'unripe' => 50]])->assertOk();

        $this->assertEquals(150, $batch->fresh()->raw_qty_issued, 'cutting is capped by ripe accepted, not picked');
        $this->assertEquals(200, $batch->fresh()->raw_qty_picked);
    }

    public function test_pages_show_the_sorting_results_and_staff_do_not_see_costs(): void
    {
        $lot = $this->stock(500, '+20 days', 777);
        $prd = $this->prd();
        $batch = $this->batch($prd, 10);
        $this->round($batch, [['stock_batch_id' => $lot->id, 'picked' => 100, 'ripe' => 70, 'unripe' => 20, 'rotten' => 10, 'waste_reason' => 'Rotten on arrival']])->assertOk();

        $this->get(route('production.batches.show', $batch->id))->assertOk()->assertSee('Round')->assertSee('Rotten on arrival')->assertSee('777');
        $this->get(route('production.orders.show', $prd->id))->assertOk()->assertSee('Ripe accepted');
        $this->getJson(route('production.batches.raw-lots', $batch->id))->assertOk()->assertJsonPath('lots.0.id', $lot->id)->assertJsonMissingPath('lots.0.unit_cost');

        $staff = $this->makeUser('Production Staff');
        $this->actingAs($staff)->get(route('production.batches.show', $batch->id))->assertOk()->assertDontSee('777')->assertSee('Rotten on arrival');
        $this->actingAs($staff)->getJson(route('production.batches.raw-lots', $batch->id))->assertOk();
    }

    public function test_suppliers_and_customers_cannot_issue_sort_or_close_short(): void
    {
        $lot = $this->stock(100, '+20 days');
        $batch = $this->batch($this->prd(), 10);
        $supplier = $this->makeUser('Supplier');
        $customerUser = $this->makeUser('Customer', ['customer_id' => $this->customer->id]);

        foreach ([$supplier, $customerUser] as $user) {
            $this->round($batch, [['stock_batch_id' => $lot->id, 'picked' => 10, 'ripe' => 10]], [], $user)->assertForbidden();
            $this->getJson(route('production.batches.raw-lots', $batch->id))->assertForbidden();
            $this->postJson(route('production.batches.raw.close-short', $batch->id), ['reason' => 'abc def'])->assertForbidden();
        }
        $this->assertEquals(100, $lot->fresh()->qty_on_hand);
    }
}
