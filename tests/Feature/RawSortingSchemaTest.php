<?php

namespace Tests\Feature;

use App\Models\ProductionBatch;
use App\Models\ProductionBatchRawIssue;
use App\Models\StockBatch;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RawSortingSchemaTest extends GradingTestCase
{
    private function issueRow(array $overrides = []): ProductionBatchRawIssue
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);
        $stock = StockBatch::where('item_id', $this->mango->sourceItem->id)->firstOrFail();

        return $batch->rawIssues()->create($overrides + [
            'stock_batch_id' => $stock->id, 'qty' => 10, 'unit_cost' => 100, 'issued_by' => $this->admin->id,
            'qty_picked' => 10, 'qty_ripe' => 10,
        ]);
    }

    public function test_the_sorting_columns_exist_with_zero_defaults(): void
    {
        foreach (['qty_picked', 'qty_ripe', 'qty_unripe_returned', 'qty_rotten', 'qty_damaged', 'sorted_by_employee_id', 'sorted_at',
                     'issue_round', 'waste_reason', 'notes', 'reversed_at', 'reversed_by', 'reversal_reason'] as $col) {
            $this->assertTrue(Schema::hasColumn('production_batch_raw_issues', $col), $col);
        }
        foreach (['raw_qty_picked', 'raw_qty_rejected', 'raw_qty_returned', 'raw_override_reason', 'raw_short_reason'] as $col) {
            $this->assertTrue(Schema::hasColumn('production_batches', $col), $col);
        }

        $row = $this->issueRow()->fresh();
        $this->assertEquals(0, $row->qty_unripe_returned);
        $this->assertEquals(0, $row->qty_rotten);
        $this->assertEquals(0, $row->qty_damaged);
        $this->assertSame(1, $row->issue_round);
        $this->assertNull($row->sorted_by_employee_id);
        $this->assertFalse($row->isSortingRecorded(), 'a row with no sorter reads as "no sorting recorded"');
    }

    public function test_picked_must_equal_ripe_plus_unripe_plus_rotten_plus_damaged(): void
    {
        $row = $this->issueRow(['qty_picked' => 10, 'qty_ripe' => 6, 'qty_unripe_returned' => 2, 'qty_rotten' => 1, 'qty_damaged' => 1, 'qty' => 6]);
        $this->assertEquals(2, $row->fresh()->wasteQty());

        $this->expectException(QueryException::class);
        $this->issueRow(['qty_picked' => 10, 'qty_ripe' => 6, 'qty_unripe_returned' => 2, 'qty_rotten' => 1, 'qty_damaged' => 0]);
    }

    public function test_the_ledger_accepts_waste_out_and_keeps_the_grade_types(): void
    {
        $enum = DB::selectOne("SHOW COLUMNS FROM stock_transactions WHERE Field = 'transaction_type'")->Type;
        foreach (['GRN_IN', 'PRODUCTION_IN', 'PRODUCTION_OUT', 'SALE_OUT', 'ADJUSTMENT_IN', 'ADJUSTMENT_OUT', 'TRANSFER_IN', 'TRANSFER_OUT', 'GRADE_OUT', 'GRADE_IN', 'WASTE_OUT'] as $type) {
            $this->assertStringContainsString("'{$type}'", $enum, $type);
        }
    }

    public function test_the_batch_status_has_raw_issuing_and_a_transition_map_that_only_goes_back_on_reversal(): void
    {
        $this->assertStringContainsString("'raw_issuing'", DB::selectOne("SHOW COLUMNS FROM production_batches WHERE Field = 'status'")->Type);

        $batch = new ProductionBatch();
        $can = function (string $from, string $to) use ($batch) { $batch->status = $from; return $batch->canTransitionTo($to); };

        $this->assertTrue($can('planned', 'raw_issuing'));
        $this->assertTrue($can('planned', 'raw_issued'));
        $this->assertTrue($can('raw_issuing', 'raw_issued'));
        $this->assertTrue($can('raw_issuing', 'planned'));
        $this->assertTrue($can('raw_issued', 'raw_issuing'));
        $this->assertTrue($can('raw_issuing', 'cancelled'));
        $this->assertTrue($can('raw_issued', 'cutting'));
        $this->assertFalse($can('raw_issuing', 'cutting'), 'cutting only starts once the issue is complete');
        $this->assertFalse($can('cutting', 'raw_issued'));
        $this->assertFalse($can('drying', 'raw_issuing'));
        $this->assertFalse($can('completed', 'raw_issuing'));
        $this->assertFalse($can('planned', 'cutting'));

        $batch->status = 'raw_issuing';
        $this->assertStringContainsString('Raw Issuing', $batch->status_badge);
        $this->assertSame('Scheduled', $batch->customerStatus());
    }

    public function test_a_batch_that_is_raw_issuing_counts_as_open_and_blocks_cancelling_its_order(): void
    {
        $prd = $this->newPrd();
        $batch = $this->dryBatch($prd, 10, 9);
        $batch->update(['status' => 'raw_issuing']);

        $this->assertContains('raw_issuing', \App\Services\ProductionOrderService::OPEN_BATCH);
        $this->assertGreaterThan(0, app(\App\Services\ProductionOrderService::class)->committed($prd->fresh()));

        $this->actingAs($this->admin)->get(route('production.batches.show', $batch->id))->assertOk()->assertSee('Cancel Batch');
        $this->actingAs($this->admin)->get(route('production.batches.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('production.orders.show', $prd->id))->assertOk();

        $this->actingAs($this->admin)->postJson(route('production.orders.cancel', $prd->id), ['reason' => 'x'])->assertStatus(422);
    }

    public function test_the_waste_reasons_are_configured(): void
    {
        $this->assertSame(['Rotten on arrival', 'Spoiled in storage', 'Damaged in transport', 'Pest damage', 'Other'], config('production.waste_reasons'));
    }

    public function test_a_round_records_ripe_equal_to_picked_when_nothing_is_sorted_out(): void
    {
        $prd = $this->newPrd(10);
        $location = \App\Models\StorageLocation::create(['location_code' => 'RAW-S', 'name' => 'Cold', 'type' => 'cold_room']);
        $raw = $this->mango->sourceItem;
        $lot = StockBatch::create(['batch_no' => 'SB-S1', 'item_id' => $raw->id, 'storage_location_id' => $location->id, 'uom_id' => $raw->uom_id, 'qty_on_hand' => 500, 'unit_cost' => 100, 'status' => 'active']);
        $batch = app(\App\Services\ProductionOrderService::class)->addBatch($prd, ['planned_qty' => 10, 'batch_date' => today()->format('Y-m-d')], $this->admin);

        $this->actingAs($this->admin)->postJson(route('production.batches.issue-raw', $batch->id), [
            'sorted_by_employee_id' => $this->emp->id, 'lines' => [['stock_batch_id' => $lot->id, 'picked' => 150, 'ripe' => 150]],
        ])->assertOk();

        $batch->refresh();
        $this->assertSame('raw_issued', $batch->status);
        $this->assertEquals(150, $batch->raw_qty_issued);
        $this->assertEquals(150, $batch->raw_qty_picked);
        $row = $batch->rawIssues()->firstOrFail();
        $this->assertEquals(150, $row->qty_picked);
        $this->assertEquals(150, $row->qty_ripe);
        $this->assertEquals(150, $row->qty);
        $this->assertTrue($row->isSortingRecorded());
    }
}
