<?php

namespace Tests\Feature;

use App\Models\CutShape;
use App\Models\CuttingLog;
use App\Models\Employee;
use App\Models\ProductionBatch;
use App\Models\SalesOrder;
use App\Services\ProductionOrderService;
use Spatie\Activitylog\Models\Activity;

class CuttingLogTest extends SalesOrderTestCase
{
    private Employee $cutter;
    private Employee $peeler;
    private CutShape $shape;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cutter = Employee::create(['employee_code' => 'EMP-T1', 'name' => 'Kamal', 'designation' => 'cutter', 'status' => true]);
        $this->peeler = Employee::create(['employee_code' => 'EMP-T2', 'name' => 'Nimal', 'designation' => 'peeler', 'status' => true]);
        $this->shape  = CutShape::create(['code' => 'SHP-T1', 'name' => 'Slice', 'status' => true]);
    }

    /** A batch with 150 kg of raw fruit issued (10 kg finished at 15:1). */
    private function issuedBatch(string $status = 'raw_issued'): ProductionBatch
    {
        $order = $this->draft();
        $order->update(['status' => 'approved']);
        $service = app(ProductionOrderService::class);
        $prd = $service->create($order->items->first(), [], $this->admin);
        $batch = $service->addBatch($prd, ['planned_qty' => 10, 'batch_date' => today()->format('Y-m-d')], $this->admin);
        $batch->update(['status' => $status, 'raw_qty_issued' => 150, 'raw_qty_picked' => 150]);

        return $batch;
    }

    private function start(ProductionBatch $batch, array $over = [])
    {
        return $this->postJson(route('production.cutting.start', $batch->id), $over + [
            'cut_shape_id' => $this->shape->id, 'cutter_employee_id' => $this->cutter->id,
            'peeler_employee_id' => $this->peeler->id, 'qty_in' => 100,
        ]);
    }

    public function test_staff_start_cutting_and_the_batch_moves_to_cutting(): void
    {
        $batch = $this->issuedBatch();
        $staff = $this->makeUser('Production Staff');

        $this->actingAs($staff);
        $this->start($batch)->assertOk()->assertJsonPath('success', true);

        $log = CuttingLog::firstOrFail();
        $this->assertSame('cutting', $batch->fresh()->status);
        $this->assertNull($log->ended_at);
        $this->assertEquals(100, $log->qty_in);
        $this->assertSame($staff->id, $log->recorded_by);
        $this->assertEqualsWithDelta(now()->timestamp, $log->started_at->timestamp, 5);
    }

    public function test_the_client_cannot_set_the_start_time(): void
    {
        $batch = $this->issuedBatch();
        $this->actingAs($this->admin);
        $this->start($batch, ['started_at' => '2000-01-01 00:00:00'])->assertOk();

        $this->assertTrue(CuttingLog::first()->started_at->isToday());
    }

    public function test_cutting_needs_issued_raw_fruit(): void
    {
        $batch = $this->issuedBatch('planned');
        $this->actingAs($this->admin);

        $this->start($batch)->assertStatus(422);
        $this->assertSame(0, CuttingLog::count());
    }

    public function test_total_going_into_cutting_cannot_pass_what_was_issued(): void
    {
        $batch = $this->issuedBatch();
        $this->actingAs($this->admin);

        $this->start($batch, ['qty_in' => 100])->assertOk();
        $this->start($batch, ['qty_in' => 60])->assertStatus(422)->assertJsonFragment(['message' => 'Only 50.000 kg of the 150.000 kg issued is left to cut, but 60.000 kg was entered.']);
        $this->start($batch, ['qty_in' => 50])->assertOk();
        $this->assertSame(2, CuttingLog::count());
    }

    public function test_inactive_people_and_shapes_and_same_person_twice_are_refused(): void
    {
        $batch = $this->issuedBatch();
        $this->actingAs($this->admin);

        $this->cutter->update(['status' => false]);
        $this->start($batch)->assertStatus(422);
        $this->cutter->update(['status' => true]);

        $this->shape->update(['status' => false]);
        $this->start($batch)->assertStatus(422);
        $this->shape->update(['status' => true]);

        $this->start($batch, ['peeler_employee_id' => $this->cutter->id])->assertStatus(422)->assertJsonValidationErrors('peeler_employee_id');
        $this->start($batch, ['qty_in' => 0])->assertStatus(422)->assertJsonValidationErrors('qty_in');
        $this->assertSame(0, CuttingLog::count());
    }

    public function test_peeler_is_optional(): void
    {
        $batch = $this->issuedBatch();
        $this->actingAs($this->admin);

        $this->start($batch, ['peeler_employee_id' => null])->assertOk();
        $this->assertNull(CuttingLog::first()->peeler_employee_id);
    }

    public function test_finishing_records_output_and_waste_and_sets_the_end_time(): void
    {
        $batch = $this->issuedBatch();
        $this->actingAs($this->admin);
        $this->start($batch)->assertOk();
        $log = CuttingLog::first();

        $this->postJson(route('production.cutting.finish', $log->id), ['qty_out' => 70, 'waste_qty' => 30])->assertOk();

        $log->refresh();
        $this->assertNotNull($log->ended_at);
        $this->assertEquals(70, $log->qty_out);
        $this->assertEquals(30, $log->waste_qty);
        $this->postJson(route('production.cutting.finish', $log->id), ['qty_out' => 1, 'waste_qty' => 1])->assertStatus(422);
    }

    public function test_output_plus_waste_cannot_exceed_the_quantity_that_went_in(): void
    {
        $batch = $this->issuedBatch();
        $this->actingAs($this->admin);
        $this->start($batch)->assertOk();
        $log = CuttingLog::first();

        $this->postJson(route('production.cutting.finish', $log->id), ['qty_out' => 80, 'waste_qty' => 30])->assertStatus(422);
        $this->postJson(route('production.cutting.finish', $log->id), ['qty_out' => -1, 'waste_qty' => 0])->assertStatus(422);
        $this->assertNull($log->fresh()->ended_at);
    }

    public function test_cutting_can_still_be_added_while_the_batch_is_drying_without_changing_its_status(): void
    {
        $batch = $this->issuedBatch('drying');
        $this->actingAs($this->admin);

        $this->start($batch, ['qty_in' => 20])->assertOk();
        $this->assertSame('drying', $batch->fresh()->status);
    }

    public function test_a_completed_or_cancelled_batch_takes_no_cutting(): void
    {
        $this->actingAs($this->admin);
        foreach (['completed', 'cancelled'] as $status) {
            $this->start($this->issuedBatch($status))->assertStatus(422);
        }
    }

    public function test_only_admin_can_correct_times_and_the_change_is_logged_with_a_reason(): void
    {
        $batch = $this->issuedBatch();
        $this->actingAs($this->admin);
        $this->start($batch)->assertOk();
        $log = CuttingLog::first();
        $this->postJson(route('production.cutting.finish', $log->id), ['qty_out' => 70, 'waste_qty' => 30])->assertOk();
        $oldStart = $log->fresh()->started_at->format('Y-m-d H:i');
        $newStart = now()->subHours(3)->format('Y-m-d\TH:i');
        $newEnd = now()->subHour()->format('Y-m-d\TH:i');

        $this->actingAs($this->makeUser('Production Staff'));
        $this->putJson(route('production.cutting.correct', $log->id), ['started_at' => $newStart, 'ended_at' => $newEnd, 'reason' => 'Forgot to press'])->assertForbidden();

        $this->actingAs($this->admin);
        $this->putJson(route('production.cutting.correct', $log->id), ['started_at' => $newStart, 'ended_at' => $newEnd])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->putJson(route('production.cutting.correct', $log->id), ['started_at' => $newStart, 'ended_at' => $newEnd, 'reason' => 'Forgot to press'])->assertOk();

        $log->refresh();
        $this->assertSame($newStart, $log->started_at->format('Y-m-d\TH:i'));
        $this->assertSame('Forgot to press', $log->time_correction_reason);
        $this->assertSame($this->admin->id, $log->corrected_by);

        $activity = Activity::where('log_name', 'cutting_logs')->where('description', 'like', '%corrected%')->latest('id')->first();
        $this->assertSame($oldStart, $activity->properties['old']['started_at']);
        $this->assertSame($newStart, str_replace(' ', 'T', $activity->properties['new']['started_at']));
        $this->assertSame('Forgot to press', $activity->properties['reason']);
    }

    public function test_corrected_times_must_be_in_order_and_not_in_the_future(): void
    {
        $batch = $this->issuedBatch();
        $this->actingAs($this->admin);
        $this->start($batch)->assertOk();
        $log = CuttingLog::first();
        $this->postJson(route('production.cutting.finish', $log->id), ['qty_out' => 70, 'waste_qty' => 30])->assertOk();
        $url = route('production.cutting.correct', $log->id);

        $this->putJson($url, ['started_at' => now()->subHour()->format('Y-m-d H:i'), 'ended_at' => now()->subHours(2)->format('Y-m-d H:i'), 'reason' => 'Typo'])->assertStatus(422);
        $this->putJson($url, ['started_at' => now()->subHour()->format('Y-m-d H:i'), 'ended_at' => now()->addHours(2)->format('Y-m-d H:i'), 'reason' => 'Typo'])->assertStatus(422);
        $this->putJson($url, ['started_at' => now()->subHour()->format('Y-m-d H:i'), 'ended_at' => null, 'reason' => 'Typo'])->assertStatus(422);
    }

    public function test_pages_render_and_staff_see_start_and_finish_but_not_the_time_correction(): void
    {
        $batch = $this->issuedBatch();
        $staff = $this->makeUser('Production Staff');

        $this->actingAs($staff);
        $this->get(route('production.batches.show', $batch->id))->assertOk()->assertSee('Start Cutting')->assertDontSee('data-start=');
        $this->start($batch)->assertOk();
        $this->get(route('production.batches.show', $batch->id))->assertOk()->assertSee('Finish')->assertDontSee('data-start=');
        $this->get(route('production.cutting.index'))->assertOk();
        $this->postJson(route('production.cutting.data'), ['draw' => 1, 'start' => 0, 'length' => 10])->assertOk()->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.cutter', 'Kamal');
        $this->postJson(route('production.cutting.data'), ['draw' => 1, 'start' => 0, 'length' => 10, 'state' => 'finished'])->assertJsonPath('recordsFiltered', 0);

        $this->actingAs($this->admin)->get(route('production.batches.show', $batch->id))->assertOk()->assertSee('data-start=');
    }

    public function test_suppliers_and_customers_cannot_reach_cutting(): void
    {
        $batch = $this->issuedBatch();
        $this->actingAs($this->admin);
        $this->start($batch)->assertOk();
        $log = CuttingLog::first();

        foreach ([$this->makeUser('Supplier'), $this->makeUser('Customer', ['customer_id' => $this->customer->id])] as $user) {
            $this->actingAs($user);
            $this->get(route('production.cutting.index'))->assertForbidden();
            $this->postJson(route('production.cutting.data'))->assertForbidden();
            $this->start($batch)->assertForbidden();
            $this->postJson(route('production.cutting.finish', $log->id), ['qty_out' => 1, 'waste_qty' => 0])->assertForbidden();
            $this->putJson(route('production.cutting.correct', $log->id), ['started_at' => now()->format('Y-m-d H:i'), 'reason' => 'abc'])->assertForbidden();
        }
        $this->assertNull($log->fresh()->ended_at);
    }

    public function test_an_employee_with_an_unfinished_cutting_log_cannot_be_deactivated(): void
    {
        $batch = $this->issuedBatch();
        $this->actingAs($this->admin);
        $this->start($batch)->assertOk();

        $this->assertTrue($this->cutter->isInOpenWork());
        $this->postJson(route('master.employees.toggle', $this->cutter->id))->assertStatus(422);
        $this->assertTrue($this->cutter->fresh()->status);
    }
}
