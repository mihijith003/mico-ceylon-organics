<?php

namespace Tests\Feature;

use App\Models\BatchGrading;
use App\Models\Grade;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Services\GradingService;

class GradingCompletionTest extends GradingTestCase
{
    public function test_completion_is_blocked_without_a_finalized_grading(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);

        $this->complete($batch)->assertStatus(422)->assertJsonFragment(['message' => 'Grade this batch first.']);

        $this->actingAs($this->admin)->postJson(route('production.gradings.save', $batch->id), $this->body(['GRD-A' => 9]))->assertOk();
        $this->complete($batch)->assertStatus(422)->assertJsonFragment(['message' => 'The grading is still a draft. Finalize it first.']);

        $this->assertSame('drying', $batch->fresh()->status);
        $this->assertSame(0, StockBatch::where('item_id', $this->mango->id)->count());
        $this->assertSame(0, StockTransaction::where('transaction_type', 'PRODUCTION_IN')->count());
    }

    public function test_a_grading_of_only_rejects_cannot_be_completed(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);
        $this->finalized($batch, ['GRD-R' => 9]);

        $this->complete($batch)->assertStatus(422)->assertJsonFragment(['message' => 'The grading has no sellable quantity (everything was rejected). Reopen the grading and correct it.']);
        $this->assertSame('drying', $batch->fresh()->status);
        $this->assertSame(0, StockBatch::where('item_id', $this->mango->id)->count());
    }

    public function test_each_saleable_grade_gets_its_own_stock_batch_and_ledger_row_and_rejects_add_no_stock(): void
    {
        $this->mango->update(['shelf_life_days' => 100]);
        $prd = $this->newPrd(10);
        $batch = $this->dryBatch($prd, 10, 9);
        $this->finalized($batch, ['GRD-A' => 5, 'GRD-B' => 2, 'GRD-C' => 1, 'GRD-R' => 1]);

        $this->complete($batch)->assertOk();

        $stocks = StockBatch::where('item_id', $this->mango->id)->with('grade')->get()->keyBy(fn ($s) => $s->grade->code);
        $this->assertEqualsCanonicalizing(['GRD-A', 'GRD-B', 'GRD-C'], $stocks->keys()->all(), 'no stock batch for the reject');
        $this->assertEquals(5, $stocks['GRD-A']->qty_on_hand);
        $this->assertEquals(2, $stocks['GRD-B']->qty_on_hand);
        $this->assertEquals(1, $stocks['GRD-C']->qty_on_hand);
        foreach ($stocks as $s) {
            $this->assertSame($this->fgLocation->id, $s->storage_location_id);
            $this->assertSame(today()->addDays(100)->format('Y-m-d'), $s->expiry_date->format('Y-m-d'));
        }

        $ledger = StockTransaction::where('transaction_type', 'PRODUCTION_IN')->where('reference_type', 'PRODUCTION_BATCH')->get();
        $this->assertCount(3, $ledger);
        $this->assertEquals(8, $ledger->sum('qty_in'), 'rejects are not in the ledger');
        $this->assertEquals($batch->id, $ledger->first()->reference_id);
        $this->assertSame(8.0, (float) StockBatch::where('item_id', $this->mango->id)->sum('qty_on_hand'));

        $batch->refresh();
        $this->assertSame('completed', $batch->status);
        $this->assertEquals(8, $batch->actual_finished_qty, 'actual = the saleable quantities');
        $this->assertEquals(18.75, $batch->actual_yield_ratio);
        $this->assertNull($batch->finished_stock_batch_id);

        // Each grading line points at its stock batch; the reject line at none.
        $lines = BatchGrading::first()->lines->keyBy(fn ($l) => $l->grade->code);
        $this->assertSame($stocks['GRD-A']->id, $lines['GRD-A']->stock_batch_id);
        $this->assertSame($stocks['GRD-C']->id, $lines['GRD-C']->stock_batch_id);
        $this->assertNull($lines['GRD-R']->stock_batch_id);

        $this->assertEquals(8, $prd->fresh()->qty_completed);
    }

    public function test_raw_cost_is_split_by_weight_so_every_grade_costs_the_same_per_kg_and_rejects_carry_none(): void
    {
        $batch = $this->dryBatch($this->newPrd(10), 10, 9);   // 150 kg raw at Rs. 100 = Rs. 15,000
        $this->finalized($batch, ['GRD-A' => 5, 'GRD-B' => 3, 'GRD-R' => 1]);
        $this->complete($batch)->assertOk();

        $stocks = StockBatch::where('item_id', $this->mango->id)->get();
        foreach ($stocks as $s) {
            $this->assertEquals(1875, $s->unit_cost);                          // 15,000 / 8 saleable kg
        }
        $this->assertEquals(15000, round($stocks->sum(fn ($s) => (float) $s->qty_on_hand * (float) $s->unit_cost), 2), 'the whole raw cost sits on the saleable stock');
        $this->assertEquals(1875, StockTransaction::where('transaction_type', 'PRODUCTION_IN')->first()->unit_cost);
    }

    public function test_the_cost_allocation_is_one_swappable_method(): void
    {
        $batch = $this->dryBatch($this->newPrd(10), 10, 9);
        $grading = $this->finalized($batch, ['GRD-A' => 4, 'GRD-C' => 4, 'GRD-R' => 1]);
        $saleable = $grading->lines()->with('grade')->get()->filter(fn ($l) => $l->grade->is_sellable);

        $costs = app(GradingService::class)->allocateRawCostByWeight($batch, $saleable);

        $this->assertSame([$this->gradeId('GRD-A') => 1875.0, $this->gradeId('GRD-C') => 1875.0], $costs);
    }

    public function test_completion_is_blocked_while_the_grading_is_reopened_and_works_again_once_finalized(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);
        $grading = $this->finalized($batch, ['GRD-A' => 9]);
        $this->actingAs($this->admin)->postJson(route('production.gradings.reopen', $grading->id), ['reason' => 'Recount'])->assertOk();

        $this->complete($batch)->assertStatus(422)->assertJsonFragment(['message' => 'The grading is still a draft. Finalize it first.']);
        $this->finalized($batch, ['GRD-A' => 8, 'GRD-B' => 1]);
        $this->complete($batch)->assertOk();
        $this->assertSame(2, StockBatch::where('item_id', $this->mango->id)->count());
    }

    public function test_a_batch_cannot_be_completed_twice_and_the_location_is_checked(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);
        $this->finalized($batch, ['GRD-A' => 9]);
        $cold = \App\Models\StorageLocation::create(['location_code' => 'CR-T1', 'name' => 'Cold', 'type' => 'cold_room']);

        $this->actingAs($this->admin)->postJson(route('production.batches.complete', $batch->id), ['storage_location_id' => $cold->id])->assertStatus(422);
        $this->actingAs($this->admin)->postJson(route('production.batches.complete', $batch->id), [])->assertStatus(422)->assertJsonValidationErrors('storage_location_id');
        $this->complete($batch)->assertOk();
        $this->complete($batch)->assertStatus(422);
        $this->assertSame(1, StockBatch::where('item_id', $this->mango->id)->count());
    }

    public function test_the_batch_page_after_completion_lists_each_grade_and_hides_cost_from_staff(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);
        $this->finalized($batch, ['GRD-A' => 5, 'GRD-B' => 3, 'GRD-R' => 1]);
        $this->complete($batch)->assertOk();

        $this->actingAs($this->admin)->get(route('production.batches.show', $batch->id))->assertOk()
            ->assertSee('5. Completion')->assertSee('1.000 kg rejected as waste')->assertSee('same cost per kg for every grade: Rs. 1,875.00')->assertSee('BAT-');
        $this->actingAs($this->makeUser('Production Staff'))->get(route('production.batches.show', $batch->id))->assertOk()
            ->assertSee('Reject / waste')->assertDontSee('1,875.00')->assertDontSee('Raw cost');
    }
}
