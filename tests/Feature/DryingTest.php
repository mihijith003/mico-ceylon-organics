<?php

namespace Tests\Feature;

use App\Models\Dryer;
use App\Models\DryerTemperatureLog;
use App\Models\DryingRun;
use App\Models\Employee;
use App\Models\ProductionBatch;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use App\Models\BatchGrading;
use App\Models\CutShape;
use App\Models\Grade;
use App\Services\DryingService;
use App\Services\GradingService;
use Database\Seeders\GradeSeeder;
use App\Services\ProductionOrderService;
use App\Services\TemperatureService;

class DryingTest extends SalesOrderTestCase
{
    private Employee $emp;
    private Dryer $dryer1;
    private Dryer $dryer2;
    private StorageLocation $fgLocation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->emp = Employee::create(['employee_code' => 'EMP-T1', 'name' => 'Kamal', 'designation' => 'machine_operator', 'status' => true]);
        $this->dryer1 = Dryer::create(['dryer_code' => 'DRY-T1', 'name' => 'Dryer 1', 'capacity_kg' => 100, 'min_temp_c' => 55, 'max_temp_c' => 65]);
        $this->dryer2 = Dryer::create(['dryer_code' => 'DRY-T2', 'name' => 'Dryer 2', 'capacity_kg' => null, 'min_temp_c' => null, 'max_temp_c' => null]);
        $this->fgLocation = StorageLocation::create(['location_code' => 'FG-T1', 'name' => 'FG Store', 'type' => 'finished_goods']);
    }

    /** A batch for a 10 kg order: 150 kg raw issued (Rs. 100/kg), $cut kg of it already cut, status cutting. */
    private function batch(float $cut = 10, float $target = 10): ProductionBatch
    {
        $order = $this->draft();
        $order->items()->update(['qty_ordered' => $target]);
        $order->update(['status' => 'approved']);
        $svc = app(ProductionOrderService::class);
        $prd = $svc->create($order->items()->first(), [], $this->admin);
        $batch = $svc->addBatch($prd, ['planned_qty' => $target, 'batch_date' => today()->format('Y-m-d')], $this->admin);

        $location = StorageLocation::firstOrCreate(['location_code' => 'RAW-T'], ['name' => 'Cold', 'type' => 'cold_room']);
        $raw = $this->mango->sourceItem;
        $stock = StockBatch::create(['batch_no' => 'SB-T' . StockBatch::count(), 'item_id' => $raw->id, 'storage_location_id' => $location->id, 'uom_id' => $raw->uom_id, 'qty_on_hand' => 0, 'unit_cost' => 100, 'status' => 'exhausted']);
        $batch->rawIssues()->create(['stock_batch_id' => $stock->id, 'qty' => $target * 15, 'qty_picked' => $target * 15, 'qty_ripe' => $target * 15, 'unit_cost' => 100, 'issued_by' => $this->admin->id]);
        $batch->update(['status' => 'cutting', 'raw_qty_issued' => $target * 15, 'raw_qty_picked' => $target * 15]);
        $prd->update(['status' => 'in_progress']);

        $shape = CutShape::firstOrCreate(['code' => 'SHP-T1'], ['name' => 'Slice', 'status' => true]);
        if ($cut > 0) {
            $batch->cuttingLogs()->create([
                'cut_shape_id' => $shape->id, 'cutter_employee_id' => $this->emp->id, 'started_at' => now()->subHours(2), 'ended_at' => now()->subHour(),
                'qty_in' => $target * 15, 'qty_out' => $cut, 'waste_qty' => $target * 15 - $cut, 'recorded_by' => $this->admin->id,
            ]);
        }

        return $batch;
    }

    /** Grade and finalize a batch's dried fruit, e.g. grade($batch, ['GRD-A' => 5, 'GRD-B' => 3]). */
    private function grade(ProductionBatch $batch, array $kgByCode): BatchGrading
    {
        $this->seed(GradeSeeder::class);
        $lines = [];
        foreach ($kgByCode as $code => $kg) {
            $lines[] = ['grade_id' => Grade::where('code', $code)->value('id'), 'qty' => $kg];
        }

        return app(GradingService::class)->finalize($batch, ['lines' => $lines, 'graded_by_employee_id' => $this->emp->id, 'unaccounted_reason' => 'test'], $this->admin);
    }

    private function load(ProductionBatch $batch, Dryer $dryer, float $qty, array $extra = [])
    {
        return $this->postJson(route('production.drying.load', $batch->id), $extra + ['dryer_id' => $dryer->id, 'loaded_qty' => $qty, 'loaded_by_employee_id' => $this->emp->id]);
    }

    private function startRun(ProductionBatch $batch, Dryer $dryer, float $qty): DryingRun
    {
        return app(DryingService::class)->load($batch, ['dryer_id' => $dryer->id, 'loaded_qty' => $qty, 'loaded_by_employee_id' => $this->emp->id, 'confirm_over_capacity' => 1], $this->admin);
    }

    // -- Loading ------------------------------------------------------------

    public function test_loading_a_dryer_starts_a_run_marks_the_dryer_in_use_and_moves_the_batch_to_drying(): void
    {
        $batch = $this->batch(10);
        $this->actingAs($this->makeUser('Production Staff'));

        $this->load($batch, $this->dryer1, 6)->assertOk()->assertJsonPath('success', true);

        $run = DryingRun::firstOrFail();
        $this->assertSame('running', $run->status);
        $this->assertEquals(6, $run->loaded_qty);
        $this->assertEquals(55, $run->min_temp_c);
        $this->assertEquals(65, $run->max_temp_c);
        $this->assertEqualsWithDelta(now()->timestamp, $run->loaded_at->timestamp, 5);
        $this->assertSame('in_use', $this->dryer1->fresh()->status);
        $this->assertSame('drying', $batch->fresh()->status);
    }

    public function test_the_limits_are_a_snapshot_taken_at_loading(): void
    {
        $run = $this->startRun($this->batch(10), $this->dryer1, 5);
        $this->dryer1->update(['min_temp_c' => 10, 'max_temp_c' => 20]);

        $this->assertEquals(55, $run->fresh()->min_temp_c);
        $this->assertEquals(65, $run->fresh()->max_temp_c);
    }

    public function test_only_finished_cut_fruit_not_already_loaded_can_go_in_a_dryer(): void
    {
        $batch = $this->batch(10);
        $this->actingAs($this->admin);

        $this->load($batch, $this->dryer1, 10.5)->assertStatus(422)->assertJsonFragment(['message' => 'Only 10.000 kg of cut fruit is waiting to be dried, but 10.500 kg was entered.']);
        $this->load($batch, $this->dryer1, 6)->assertOk();
        $this->load($batch, $this->dryer2, 4.5)->assertStatus(422);
        $this->load($batch, $this->dryer2, 4)->assertOk();
        $this->assertSame(2, DryingRun::count());
        $this->assertEquals(0, app(DryingService::class)->availableToLoad($batch));
    }

    public function test_fruit_from_an_unfinished_cutting_log_cannot_be_loaded(): void
    {
        $batch = $this->batch(0);
        $batch->cuttingLogs()->create(['cut_shape_id' => CutShape::first()->id ?? CutShape::create(['code' => 'S', 'name' => 'S', 'status' => true])->id, 'cutter_employee_id' => $this->emp->id, 'started_at' => now(), 'qty_in' => 50, 'recorded_by' => $this->admin->id]);
        $this->actingAs($this->admin);

        $this->load($batch, $this->dryer1, 5)->assertStatus(422);
    }

    public function test_a_dryer_cannot_be_double_booked(): void
    {
        $this->actingAs($this->admin);
        $this->load($this->batch(10), $this->dryer1, 5)->assertOk();

        $this->load($this->batch(10), $this->dryer1, 5)->assertStatus(422)->assertJsonFragment(['message' => 'DRY-T1 is already in use. Unload it first.']);
        $this->assertSame(1, DryingRun::count());
    }

    public function test_inactive_and_maintenance_dryers_and_inactive_staff_are_refused(): void
    {
        $batch = $this->batch(10);
        $this->actingAs($this->admin);

        $this->dryer1->update(['is_active' => false]);
        $this->load($batch, $this->dryer1, 5)->assertStatus(422);
        $this->dryer1->update(['is_active' => true, 'status' => 'maintenance']);
        $this->load($batch, $this->dryer1, 5)->assertStatus(422);
        $this->dryer1->update(['status' => 'available']);
        $this->emp->update(['status' => false]);
        $this->load($batch, $this->dryer1, 5)->assertStatus(422);
        $this->assertSame(0, DryingRun::count());
    }

    public function test_only_batches_that_have_cut_fruit_can_be_loaded(): void
    {
        $this->actingAs($this->admin);
        $batch = $this->batch(10);
        $batch->update(['status' => 'raw_issued']);
        $this->load($batch, $this->dryer1, 5)->assertStatus(422);
        $batch->update(['status' => 'cancelled']);
        $this->load($batch, $this->dryer1, 5)->assertStatus(422);
    }

    public function test_loading_above_capacity_asks_for_confirmation_and_then_goes_ahead(): void
    {
        $batch = $this->batch(150, 10);
        $batch->update(['raw_qty_issued' => 150]);
        $this->actingAs($this->admin);

        $this->load($batch, $this->dryer1, 120)->assertStatus(422)->assertJsonPath('needs_confirm', true);
        $this->assertSame(0, DryingRun::count());
        $this->load($batch, $this->dryer1, 120, ['confirm_over_capacity' => 1])->assertOk();
        $this->assertEquals(120, DryingRun::first()->loaded_qty);
    }

    // -- Unload / abort -----------------------------------------------------

    public function test_unloading_records_the_dried_quantity_and_frees_the_dryer(): void
    {
        $run = $this->startRun($this->batch(10), $this->dryer1, 10);
        $this->actingAs($this->makeUser('Production Staff'));

        $this->postJson(route('production.drying.unload', $run->id), ['dried_qty_out' => 11, 'unloaded_by_employee_id' => $this->emp->id])->assertStatus(422);
        $this->postJson(route('production.drying.unload', $run->id), ['dried_qty_out' => 9.5, 'unloaded_by_employee_id' => $this->emp->id])->assertOk();

        $run->refresh();
        $this->assertSame('completed', $run->status);
        $this->assertEquals(9.5, $run->dried_qty_out);
        $this->assertNotNull($run->unloaded_at);
        $this->assertSame('available', $this->dryer1->fresh()->status);
        $this->postJson(route('production.drying.unload', $run->id), ['dried_qty_out' => 1, 'unloaded_by_employee_id' => $this->emp->id])->assertStatus(422);
    }

    public function test_aborting_is_admin_only_needs_a_reason_and_makes_the_fruit_loadable_again(): void
    {
        $batch = $this->batch(10);
        $run = $this->startRun($batch, $this->dryer1, 10);

        $this->actingAs($this->makeUser('Production Staff'));
        $this->postJson(route('production.drying.abort', $run->id), ['reason' => 'Power cut'])->assertForbidden();

        $this->actingAs($this->admin);
        $this->postJson(route('production.drying.abort', $run->id), [])->assertStatus(422);
        $this->postJson(route('production.drying.abort', $run->id), ['reason' => 'Power cut'])->assertOk();

        $this->assertSame('aborted', $run->fresh()->status);
        $this->assertSame('available', $this->dryer1->fresh()->status);
        $this->assertEquals(10, app(DryingService::class)->availableToLoad($batch));
        $this->load($batch, $this->dryer1, 10)->assertOk();
    }

    // -- Temperature --------------------------------------------------------

    private function reading(Dryer $dryer, float $temp, array $extra = [])
    {
        return $this->postJson(route('production.temperature.store'), $extra + ['dryer_id' => $dryer->id, 'temperature_c' => $temp, 'recorded_by_employee_id' => $this->emp->id]);
    }

    public function test_a_reading_is_recorded_against_the_running_run_with_a_server_time(): void
    {
        $run = $this->startRun($this->batch(10), $this->dryer1, 5);
        $this->actingAs($this->makeUser('Production Staff'));

        $this->reading($this->dryer1, 60.5, ['recorded_at' => '2000-01-01 00:00:00', 'notes' => 'ok'])->assertOk()->assertJsonMissing(['out_of_range' => true]);

        $log = DryerTemperatureLog::firstOrFail();
        $this->assertSame($run->id, $log->drying_run_id);
        $this->assertEquals(60.5, $log->temperature_c);
        $this->assertFalse($log->is_out_of_range);
        $this->assertTrue($log->recorded_at->isToday());
        $this->assertSame($this->emp->id, $log->recorded_by_employee_id);
    }

    public function test_readings_need_a_running_dryer(): void
    {
        $this->actingAs($this->admin);
        $this->reading($this->dryer1, 60)->assertStatus(422);

        $run = $this->startRun($this->batch(10), $this->dryer1, 5);
        app(DryingService::class)->unload($run, ['dried_qty_out' => 4, 'unloaded_by_employee_id' => $this->emp->id], $this->admin);
        $this->reading($this->dryer1, 60)->assertStatus(422);
        $this->assertSame(0, DryerTemperatureLog::count());
    }

    public function test_out_of_range_is_flagged_against_the_runs_limits_and_a_missing_limit_is_not_checked(): void
    {
        $this->startRun($this->batch(10), $this->dryer1, 5);
        $this->startRun($this->batch(10), $this->dryer2, 5);
        $this->actingAs($this->admin);

        $this->reading($this->dryer1, 54.9)->assertOk()->assertJsonPath('out_of_range', true);
        $this->reading($this->dryer1, 65.1)->assertOk()->assertJsonPath('out_of_range', true);
        $this->reading($this->dryer1, 55)->assertOk();
        $this->reading($this->dryer1, 65)->assertOk();
        $this->reading($this->dryer2, 300)->assertOk()->assertJsonMissing(['out_of_range' => true]);

        $this->assertSame([true, true, false, false], DryerTemperatureLog::where('dryer_id', $this->dryer1->id)->orderBy('id')->pluck('is_out_of_range')->map(fn ($v) => (bool) $v)->all());
        $this->assertFalse((bool) DryerTemperatureLog::where('dryer_id', $this->dryer2->id)->first()->is_out_of_range);
        $this->assertTrue(TemperatureService::outOfRange(10, null, 5));
        $this->assertFalse(TemperatureService::outOfRange(10, null, null));
    }

    public function test_readings_cannot_be_edited_or_deleted(): void
    {
        $this->startRun($this->batch(10), $this->dryer1, 5);
        $this->actingAs($this->admin);
        $this->reading($this->dryer1, 60)->assertOk();
        $log = DryerTemperatureLog::first();

        $this->expectException(\LogicException::class);
        $log->update(['temperature_c' => 20]);
    }

    public function test_readings_cannot_be_deleted(): void
    {
        $this->startRun($this->batch(10), $this->dryer1, 5);
        $this->actingAs($this->admin);
        $this->reading($this->dryer1, 60)->assertOk();

        $this->expectException(\LogicException::class);
        DryerTemperatureLog::first()->delete();
    }

    public function test_a_check_is_overdue_after_more_than_sixty_minutes_counted_from_the_last_reading_or_from_loading(): void
    {
        $service = app(TemperatureService::class);
        $run = $this->startRun($this->batch(10), $this->dryer1, 5);

        $run->update(['loaded_at' => now()->subMinutes(60)]);
        $this->assertFalse($service->standing($run->fresh())['overdue']);
        $run->update(['loaded_at' => now()->subMinutes(61)]);
        $this->assertTrue($service->standing($run->fresh())['overdue']);

        DryerTemperatureLog::create(['drying_run_id' => $run->id, 'dryer_id' => $this->dryer1->id, 'recorded_at' => now()->subMinutes(20), 'temperature_c' => 60, 'recorded_by_employee_id' => $this->emp->id, 'recorded_by' => $this->admin->id, 'is_out_of_range' => false]);
        $standing = $service->standing($run->fresh());
        $this->assertFalse($standing['overdue']);
        $this->assertSame(20, $standing['minutes']);

        DryerTemperatureLog::create(['drying_run_id' => $run->id, 'dryer_id' => $this->dryer1->id, 'recorded_at' => now()->subMinutes(75), 'temperature_c' => 60, 'recorded_by_employee_id' => $this->emp->id, 'recorded_by' => $this->admin->id, 'is_out_of_range' => false]);
        DryerTemperatureLog::where('recorded_at', '>', now()->subMinutes(30))->get(); // newest reading is still the 20-minute one
        $this->assertFalse($service->standing($run->fresh())['overdue']);
    }

    // -- Completion ---------------------------------------------------------

    private function readyBatch(float $dried = 9, float $target = 10): ProductionBatch
    {
        $batch = $this->batch($target, $target);
        $run = $this->startRun($batch, $this->dryer1, $target);
        app(DryingService::class)->unload($run, ['dried_qty_out' => $dried, 'unloaded_by_employee_id' => $this->emp->id], $this->admin);

        return $batch->fresh();
    }

    public function test_completing_creates_the_finished_stock_with_cost_and_updates_progress(): void
    {
        $this->mango->update(['shelf_life_days' => 365]);
        $batch = $this->readyBatch(9, 10);
        $this->grade($batch, ['GRD-A' => 5, 'GRD-B' => 3, 'GRD-R' => 1]);
        $this->actingAs($this->admin);

        $this->postJson(route('production.batches.complete', $batch->id), ['storage_location_id' => $this->fgLocation->id])->assertOk();

        $batch->refresh();
        $this->assertSame('completed', $batch->status);
        $this->assertEquals(8, $batch->actual_finished_qty);   // 5 A + 3 B; the 1 kg reject is waste
        $this->assertEquals(18.75, $batch->actual_yield_ratio); // 150 kg raw / 8 kg
        $this->assertNotNull($batch->completed_at);

        $this->assertNull($batch->finished_stock_batch_id);
        $stocks = StockBatch::where('item_id', $this->mango->id)->orderBy('grade_id')->get();
        $this->assertCount(2, $stocks, 'one stock batch per saleable grade, none for the reject');
        foreach ($stocks as $stock) {
            $this->assertMatchesRegularExpression('/^BAT-\d+$/', $stock->batch_no);
            $this->assertEquals(1875, $stock->unit_cost);     // Rs. 15,000 raw / 8 sellable kg, same for every grade
            $this->assertSame(today()->addDays(365)->format('Y-m-d'), $stock->expiry_date->format('Y-m-d'));
            $this->assertSame($this->fgLocation->id, $stock->storage_location_id);
        }
        $this->assertEquals([5, 3], $stocks->pluck('qty_on_hand')->map(fn ($q) => (float) $q)->all());

        $this->assertSame(2, StockTransaction::where('reference_type', 'PRODUCTION_BATCH')->where('transaction_type', 'PRODUCTION_IN')->count());
        $tx = StockTransaction::where('transaction_type', 'PRODUCTION_IN')->where('stock_batch_id', $stocks[0]->id)->firstOrFail();
        $this->assertEquals(5, $tx->qty_in);
        $this->assertEquals(5, $tx->balance_qty_after);
        $this->assertSame($batch->batch_no, $tx->reference_number);

        $prd = $batch->productionOrder->fresh();
        $this->assertEquals(8, $prd->qty_completed);
        $this->assertEquals(8, $prd->salesOrderItem->fresh()->qty_produced);
        $this->assertSame('in_progress', $prd->status);
    }

    public function test_reaching_the_target_completes_the_production_order_and_the_sales_order(): void
    {
        $batch = $this->readyBatch(10, 10);
        $this->grade($batch, ['GRD-A' => 10]);
        $this->actingAs($this->admin);

        $this->postJson(route('production.batches.complete', $batch->id), ['storage_location_id' => $this->fgLocation->id])->assertOk();

        $prd = $batch->productionOrder->fresh();
        $this->assertSame('completed', $prd->status);
        $this->assertSame('completed', $prd->salesOrder->fresh()->status);
        $this->assertNull(StockBatch::where('item_id', $this->mango->id)->firstOrFail()->expiry_date);
    }

    public function test_completion_is_blocked_while_a_dryer_is_running_a_cut_is_open_or_nothing_was_dried(): void
    {
        $this->actingAs($this->admin);
        $url = fn ($b) => route('production.batches.complete', $b->id);
        $body = ['storage_location_id' => $this->fgLocation->id];

        $running = $this->batch(10);
        $this->startRun($running, $this->dryer2, 10);
        $this->postJson($url($running), $body)->assertStatus(422)->assertJsonFragment(['message' => 'A dryer is still running for this batch. Unload it first.']);

        $open = $this->readyBatch(5, 10);
        $open->cuttingLogs()->create(['cut_shape_id' => CutShape::first()->id, 'cutter_employee_id' => $this->emp->id, 'started_at' => now(), 'qty_in' => 1, 'recorded_by' => $this->admin->id]);
        $this->postJson($url($open), $body)->assertStatus(422);

        $none = $this->batch(10);
        $none->update(['status' => 'drying']);
        $this->postJson($url($none), $body)->assertStatus(422)->assertJsonFragment(['message' => 'No drying run has been completed for this batch.']);

        $this->assertSame(0, StockTransaction::where('transaction_type', 'PRODUCTION_IN')->count());
    }

    public function test_the_finished_location_must_be_an_active_finished_goods_location(): void
    {
        $batch = $this->readyBatch(9, 10);
        $this->grade($batch, ['GRD-A' => 5, 'GRD-B' => 3]);
        $cold = StorageLocation::create(['location_code' => 'CR-T1', 'name' => 'Cold', 'type' => 'cold_room']);
        $this->actingAs($this->admin);
        $url = route('production.batches.complete', $batch->id);

        $this->postJson($url, ['storage_location_id' => $cold->id])->assertStatus(422);
        $this->fgLocation->update(['status' => false]);
        $this->postJson($url, ['storage_location_id' => $this->fgLocation->id])->assertStatus(422);
        $this->fgLocation->update(['status' => true]);
        $this->assertSame('drying', $batch->fresh()->status);

        $this->postJson($url, ['storage_location_id' => $this->fgLocation->id])->assertOk();
        $this->postJson($url, ['storage_location_id' => $this->fgLocation->id])->assertStatus(422);
        $this->assertSame(2, StockBatch::where('item_id', $this->mango->id)->count());
    }

    public function test_the_cap_uses_actual_output_once_a_batch_is_completed(): void
    {
        $batch = $this->readyBatch(9, 10);
        $this->grade($batch, ['GRD-A' => 8]);
        $this->actingAs($this->admin);
        $this->postJson(route('production.batches.complete', $batch->id), ['storage_location_id' => $this->fgLocation->id])->assertOk();

        $svc = app(ProductionOrderService::class);
        $prd = $batch->productionOrder->fresh();
        $this->assertEquals(8, $svc->committed($prd));
        $this->assertNull($svc->addBatch($prd, ['planned_qty' => 2, 'batch_date' => today()->format('Y-m-d')], $this->admin)->override_reason);
    }

    // -- Pages and access ---------------------------------------------------

    public function test_pages_render_and_staff_never_see_costs(): void
    {
        $batch = $this->readyBatch(9, 10);
        $this->grade($batch, ['GRD-A' => 8]);
        $this->actingAs($this->admin);
        $this->postJson(route('production.batches.complete', $batch->id), ['storage_location_id' => $this->fgLocation->id])->assertOk();
        $running = $this->batch(10);
        $this->startRun($running, $this->dryer2, 5);

        $this->get(route('production.batches.show', $batch->id))->assertOk()->assertSee('Raw cost Rs. 15,000.00')->assertSee('Rs. 1,875.00');
        $this->get(route('production.batches.show', $running->id))->assertOk()->assertSee('Running');
        $this->get(route('production.drying.index'))->assertOk()->assertSee('DRY-T2');
        $this->postJson(route('production.drying.data'), ['draw' => 1, 'start' => 0, 'length' => 10])->assertOk()->assertJsonPath('recordsTotal', 2);
        $this->get(route('production.temperature.index'))->assertOk()->assertSee('Record Reading');

        $this->actingAs($this->makeUser('Production Staff'));
        $this->get(route('production.batches.show', $batch->id))->assertOk()->assertDontSee('Raw cost')->assertDontSee('1,875.00');
        $this->get(route('production.drying.index'))->assertOk();
        $this->get(route('production.temperature.index'))->assertOk();
    }

    public function test_staff_cannot_complete_a_batch_and_suppliers_and_customers_reach_nothing(): void
    {
        $batch = $this->readyBatch(9, 10);
        $run = DryingRun::first();
        $body = ['storage_location_id' => $this->fgLocation->id];

        $this->actingAs($this->makeUser('Production Staff'));
        $this->postJson(route('production.batches.complete', $batch->id), $body)->assertForbidden();

        foreach ([$this->makeUser('Supplier'), $this->makeUser('Customer', ['customer_id' => $this->customer->id])] as $user) {
            $this->actingAs($user);
            $this->get(route('production.drying.index'))->assertForbidden();
            $this->postJson(route('production.drying.data'))->assertForbidden();
            $this->get(route('production.temperature.index'))->assertForbidden();
            $this->postJson(route('production.temperature.store'), ['dryer_id' => $this->dryer1->id, 'temperature_c' => 60, 'recorded_by_employee_id' => $this->emp->id])->assertForbidden();
            $this->postJson(route('production.drying.load', $batch->id), ['dryer_id' => $this->dryer1->id, 'loaded_qty' => 1, 'loaded_by_employee_id' => $this->emp->id])->assertForbidden();
            $this->postJson(route('production.drying.unload', $run->id), ['dried_qty_out' => 1, 'unloaded_by_employee_id' => $this->emp->id])->assertForbidden();
            $this->postJson(route('production.batches.complete', $batch->id), $body)->assertForbidden();
        }
        $this->assertSame('drying', $batch->fresh()->status);
    }
}
