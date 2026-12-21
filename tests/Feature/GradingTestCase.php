<?php

namespace Tests\Feature;

use App\Models\BatchGrading;
use App\Models\CutShape;
use App\Models\Dryer;
use App\Models\Employee;
use App\Models\Grade;
use App\Models\ProductionBatch;
use App\Models\SalesProductionOrder;
use App\Models\StockBatch;
use App\Models\StorageLocation;
use App\Services\DryingService;
use App\Services\GradingService;
use App\Services\ProductionOrderService;
use Database\Seeders\GradeSeeder;

/** Shared set-up for the grading tests: batches whose fruit has been cut and dried, ready to grade. */
abstract class GradingTestCase extends SalesOrderTestCase
{
    protected Employee $emp;
    protected StorageLocation $fgLocation;
    private int $dryerNo = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GradeSeeder::class);
        $this->emp = Employee::create(['employee_code' => 'EMP-T1', 'name' => 'Kamal', 'designation' => 'machine_operator', 'status' => true]);
        $this->fgLocation = StorageLocation::create(['location_code' => 'FG-T1', 'name' => 'FG Store', 'type' => 'finished_goods']);
    }

    protected function gradeId(string $code): int
    {
        return (int) Grade::where('code', $code)->value('id');
    }

    /** Production order for the mango line: $qty kg, optionally for one grade only. */
    protected function newPrd(float $qty = 10, ?string $requiredGrade = null): SalesProductionOrder
    {
        $order = $this->draft();
        $order->items()->update(['qty_ordered' => $qty, 'required_grade_id' => $requiredGrade ? $this->gradeId($requiredGrade) : null]);
        $order->update(['status' => 'approved']);
        $prd = app(ProductionOrderService::class)->create($order->items()->first(), [], $this->admin);
        $prd->update(['status' => 'in_progress']);

        return $prd;
    }

    /** A batch of the order: $planned kg finished, raw issued at Rs. 100/kg, all cut, dried down to $dried kg; status drying. */
    protected function dryBatch(SalesProductionOrder $prd, float $planned = 10, float $dried = 9): ProductionBatch
    {
        $batch = app(ProductionOrderService::class)->addBatch($prd, ['planned_qty' => $planned, 'batch_date' => today()->format('Y-m-d'), 'override_reason' => 'test'], $this->admin);

        $location = StorageLocation::firstOrCreate(['location_code' => 'RAW-T'], ['name' => 'Cold', 'type' => 'cold_room']);
        $raw = $this->mango->sourceItem;
        $stock = StockBatch::create(['batch_no' => 'SB-T' . StockBatch::count(), 'item_id' => $raw->id, 'storage_location_id' => $location->id, 'uom_id' => $raw->uom_id, 'qty_on_hand' => 0, 'unit_cost' => 100, 'status' => 'exhausted']);
        $batch->rawIssues()->create(['stock_batch_id' => $stock->id, 'qty' => $planned * 15, 'qty_picked' => $planned * 15, 'qty_ripe' => $planned * 15, 'unit_cost' => 100, 'issued_by' => $this->admin->id]);
        $batch->update(['status' => 'cutting', 'raw_qty_issued' => $planned * 15, 'raw_qty_picked' => $planned * 15]);

        $shape = CutShape::firstOrCreate(['code' => 'SHP-T1'], ['name' => 'Slice', 'status' => true]);
        $batch->cuttingLogs()->create([
            'cut_shape_id' => $shape->id, 'cutter_employee_id' => $this->emp->id, 'started_at' => now()->subHours(2), 'ended_at' => now()->subHour(),
            'qty_in' => $planned * 15, 'qty_out' => $planned, 'waste_qty' => $planned * 14, 'recorded_by' => $this->admin->id,
        ]);

        $dryer = Dryer::create(['dryer_code' => 'DRY-G' . ++$this->dryerNo, 'name' => 'Dryer', 'capacity_kg' => null, 'min_temp_c' => null, 'max_temp_c' => null]);
        $run = app(DryingService::class)->load($batch, ['dryer_id' => $dryer->id, 'loaded_qty' => $planned, 'loaded_by_employee_id' => $this->emp->id], $this->admin);
        app(DryingService::class)->unload($run, ['dried_qty_out' => $dried, 'unloaded_by_employee_id' => $this->emp->id], $this->admin);

        return $batch->fresh();
    }

    /** Request body for the grading routes: ['GRD-A' => 5, 'GRD-B' => 3]. */
    protected function body(array $kgByCode, array $extra = []): array
    {
        $lines = [];
        foreach ($kgByCode as $code => $kg) {
            $lines[] = ['grade_id' => $this->gradeId($code), 'qty' => $kg];
        }

        return $extra + ['lines' => $lines, 'graded_by_employee_id' => $this->emp->id];
    }

    protected function finalized(ProductionBatch $batch, array $kgByCode, array $extra = []): BatchGrading
    {
        return app(GradingService::class)->finalize($batch, $this->body($kgByCode, $extra), $this->admin);
    }

    protected function complete(ProductionBatch $batch)
    {
        return $this->actingAs($this->admin)->postJson(route('production.batches.complete', $batch->id), ['storage_location_id' => $this->fgLocation->id]);
    }
}
