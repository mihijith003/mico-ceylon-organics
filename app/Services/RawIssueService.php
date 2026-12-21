<?php

namespace App\Services;

use App\Models\DailyFruitBatch;
use App\Models\DailyFruitBatchSource;
use App\Models\Employee;
use App\Models\ProductionBatch;
use App\Models\SalesProductionOrder;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Raw fruit for a production batch is sorted as it is issued, in rounds:
 *  - ripe fruit is accepted (PRODUCTION_OUT),
 *  - unripe fruit stays in its original stock batch (no ledger row, nothing changes on the lot),
 *  - rotten / damaged fruit is written off (WASTE_OUT).
 * Rounds repeat until the ripe fruit accepted reaches the requirement. Everything runs in one transaction on locked rows.
 */
class RawIssueService
{
    private const EPS = 0.0005;
    private const OPEN = ['planned', 'raw_issuing'];

    /** Usable stock for a raw item: not exhausted, not expired, earliest expiry first, undated last. */
    private function eligible(int $rawItemId): Builder
    {
        return StockBatch::where('item_id', $rawItemId)
            ->where('status', 'active')
            ->where('qty_on_hand', '>', 0)
            ->where(fn ($q) => $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', today()))
            ->orderByRaw('expiry_date IS NULL')
            ->orderBy('expiry_date')
            ->orderBy('id');
    }

    /** Lots a round can take from, oldest expiry first (the FEFO suggestion). Nothing is written. */
    public function lots(ProductionBatch $batch): Collection
    {
        $rawItemId = $batch->productionOrder->raw_item_id;

        return $this->eligible($rawItemId)->with(['storageLocation', 'grn.purchaseOrder.supplier'])->get()
            ->values()
            ->map(fn (StockBatch $s, int $i) => [
                'id'        => $s->id,
                'batch_no'  => $s->batch_no,
                'location'  => $s->storageLocation->name ?? '—',
                'supplier'  => $s->grn?->purchaseOrder?->supplier?->name,
                'grn'       => $s->grn?->grn_number,
                'expiry'    => $s->expiry_date?->format('Y-m-d'),
                'balance'   => round((float) $s->qty_on_hand, 3),
                'rank'      => $i + 1,
            ]);
    }

    /** Where the batch stands against its requirement. Ripe fruit is what counts. */
    public function progress(ProductionBatch $batch): array
    {
        $required = round((float) $batch->raw_qty_planned, 3);
        $ripe     = round((float) $batch->raw_qty_issued, 3);
        $picked   = round((float) $batch->raw_qty_picked, 3);

        return [
            'required'  => $required,
            'ripe'      => $ripe,
            'remaining' => round(max(0, $required - $ripe), 3),
            'picked'    => $picked,
            'unripe'    => round((float) $batch->raw_qty_returned, 3),
            'rejected'  => round((float) $batch->raw_qty_rejected, 3),
            'ripe_pct'  => $picked > 0 ? round($ripe / $picked * 100, 1) : null,
            'unripe_pct' => $picked > 0 ? round((float) $batch->raw_qty_returned / $picked * 100, 1) : null,
            'reject_pct' => $picked > 0 ? round((float) $batch->raw_qty_rejected / $picked * 100, 1) : null,
        ];
    }

    /**
     * Lots taken while older stock still has fruit in it (not first-expiry-first-out).
     * $picks is [stock_batch_id => picked qty]; $order is the FEFO list from lots(). Returns human-readable notes.
     */
    public function fefoExceptions(Collection $order, array $picks): array
    {
        $notes = [];
        $seen  = [];   // older lots with fruit left after this round
        foreach ($order as $lot) {
            $picked = (float) ($picks[$lot['id']] ?? 0);
            if ($picked > self::EPS && $seen) {
                $notes[] = "{$lot['batch_no']} was used while older stock " . implode(', ', array_map(fn ($o) => "{$o['batch_no']} ({$o['left']} kg)", $seen)) . ' still has fruit';
            }
            $left = round((float) $lot['balance'] - $picked, 3);
            if ($left > self::EPS) {
                $seen[] = ['batch_no' => $lot['batch_no'], 'left' => number_format($left, 3)];
            }
        }

        return $notes;
    }

    /**
     * One round of sorting and issue. $data: lines[] (stock_batch_id, picked, ripe, unripe, rotten, damaged, waste_reason, notes),
     * sorted_by_employee_id, override_reason. Returns ['round' => n, 'fefo' => [...notes]].
     */
    public function issueRound(ProductionBatch $batch, array $data, User $by): array
    {
        return DB::transaction(function () use ($batch, $data, $by) {
            $batch = ProductionBatch::lockForUpdate()->findOrFail($batch->id);
            $prd   = SalesProductionOrder::lockForUpdate()->findOrFail($batch->sales_production_order_id);

            if (! in_array($batch->status, self::OPEN, true)) {
                throw new RuntimeException("{$batch->batch_no} is {$batch->status}; raw fruit can only be issued while it is planned or being issued.");
            }
            if (! in_array($prd->status, ['planned', 'in_progress'], true)) {
                throw new RuntimeException("{$prd->prd_number} is {$prd->status}; raw fruit cannot be issued.");
            }

            $sorter = Employee::find($data['sorted_by_employee_id'] ?? null);
            if (! $sorter || ! $sorter->status) {
                throw new RuntimeException('Choose an active employee as the sorter.');
            }

            $lines = $this->cleanLines($data['lines'] ?? []);
            if ($lines->isEmpty()) {
                throw new RuntimeException('Enter the quantities for at least one lot.');
            }

            // Lock the lots in id order so two rounds can never deadlock or take the same fruit twice.
            $stocks = StockBatch::whereIn('id', $lines->pluck('stock_batch_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $fefoOrder = $this->lots($batch)->map(function ($lot) use ($stocks) {
                // Balances as locked now (the list above was read before the lock was taken).
                return $stocks->has($lot['id']) ? array_merge($lot, ['balance' => round((float) $stocks[$lot['id']]->qty_on_hand, 3)]) : $lot;
            });
            $eligibleIds = $fefoOrder->pluck('id')->all();

            foreach ($lines as $line) {
                $stock = $stocks->get($line['stock_batch_id']);
                if (! $stock || (int) $stock->item_id !== (int) $prd->raw_item_id) {
                    throw new RuntimeException('One of the lots is not stock of ' . ($prd->rawItem->name ?? 'this fruit') . '.');
                }
                if (! in_array($stock->id, $eligibleIds, true)) {
                    throw new RuntimeException("{$stock->batch_no} cannot be used: it is empty, exhausted or expired.");
                }
                if ($line['picked'] > round((float) $stock->qty_on_hand, 3) + self::EPS) {
                    throw new RuntimeException(sprintf(
                        '%s only has %s kg on hand, but %s kg was picked. Nothing was issued.',
                        $stock->batch_no, number_format((float) $stock->qty_on_hand, 3), number_format($line['picked'], 3)
                    ));
                }
                if ($line['waste'] > self::EPS) {
                    $reason = $line['waste_reason'];
                    if (! $reason || ! in_array($reason, config('production.waste_reasons', []), true)) {
                        throw new RuntimeException("Choose a waste reason for {$stock->batch_no}.");
                    }
                    if ($reason === 'Other' && trim((string) $line['notes']) === '') {
                        throw new RuntimeException("Add a note for {$stock->batch_no}: the waste reason is \"Other\".");
                    }
                }
            }

            $ripeThisRound = round($lines->sum('ripe'), 3);
            $remaining     = round((float) $batch->raw_qty_planned - (float) $batch->raw_qty_issued, 3);
            $override      = trim((string) ($data['override_reason'] ?? ''));
            if ($ripeThisRound > $remaining + self::EPS) {
                $text = sprintf('Ripe fruit (%s kg) is more than the remaining requirement (%s kg).', number_format($ripeThisRound, 3), number_format(max(0, $remaining), 3));
                if (! $by->hasRole('Admin')) {
                    throw new RuntimeException($text . ' Only an admin can allow that, with a reason.');
                }
                if ($override === '') {
                    throw new RuntimeException($text . ' Give a reason to allow it.');
                }
            }

            $round = 1 + (int) $batch->rawIssues()->max('issue_round');   // reversed rounds keep their number
            $fefo  = $this->fefoExceptions($fefoOrder, $lines->pluck('picked', 'stock_batch_id')->all());

            foreach ($lines as $line) {
                $stock   = $stocks[$line['stock_batch_id']];
                $balance = round((float) $stock->qty_on_hand, 3);

                $batch->rawIssues()->create([
                    'stock_batch_id'        => $stock->id,
                    'qty'                   => $line['ripe'],
                    'unit_cost'             => $stock->unit_cost,
                    'issued_by'             => $by->id,
                    'qty_picked'            => $line['picked'],
                    'qty_ripe'              => $line['ripe'],
                    'qty_unripe_returned'   => $line['unripe'],
                    'qty_rotten'            => $line['rotten'],
                    'qty_damaged'           => $line['damaged'],
                    'sorted_by_employee_id' => $sorter->id,
                    'sorted_at'             => now(),
                    'issue_round'           => $round,
                    'waste_reason'          => $line['waste'] > self::EPS ? $line['waste_reason'] : null,
                    'notes'                 => $line['notes'],
                ]);

                // Unripe fruit never leaves the lot: only ripe and written-off fruit is deducted.
                if ($line['ripe'] > 0) {
                    $balance = round($balance - $line['ripe'], 3);
                    $this->ledger($batch, $stock, 'PRODUCTION_OUT', 0, $line['ripe'], $balance, "Round {$round}: ripe fruit issued to {$prd->prd_number}", $by);
                }
                if ($line['waste'] > 0) {
                    $balance = round($balance - $line['waste'], 3);
                    $this->ledger($batch, $stock, 'WASTE_OUT', 0, $line['waste'], $balance,
                        sprintf('Round %d: written off (rotten %s kg, damaged %s kg): %s', $round, number_format($line['rotten'], 3), number_format($line['damaged'], 3), $line['waste_reason']), $by);
                }

                $stock->qty_on_hand = max(0, $balance);
                if ($stock->qty_on_hand <= self::EPS) {
                    $stock->qty_on_hand = 0;
                    $stock->status = 'exhausted';
                }
                $stock->save();
                $this->syncDailyBatches($stock->id, -($line['ripe'] + $line['waste']));
            }

            $this->recalculateTotals($batch);
            $batch->refresh();

            if ($override !== '' && $ripeThisRound > $remaining + self::EPS) {
                $batch->update(['raw_override_reason' => $override]);
            }

            $met = (float) $batch->raw_qty_issued + self::EPS >= (float) $batch->raw_qty_planned;
            $target = $met ? 'raw_issued' : 'raw_issuing';
            if ($batch->status !== $target && $batch->canTransitionTo($target)) {
                $batch->transitionTo($target);
            }
            if ($prd->status === 'planned') {
                $prd->transitionTo('in_progress');
            }

            activity('production_batches')->performedOn($batch)->causedBy($by)->log(sprintf(
                "Round %d of raw fruit for '%s': picked %s kg, ripe %s, unripe returned %s, written off %s kg%s",
                $round, $batch->batch_no, number_format($lines->sum('picked'), 3), number_format($ripeThisRound, 3),
                number_format($lines->sum('unripe'), 3), number_format($lines->sum('waste'), 3),
                $fefo ? '. Not first-expiry-first-out: ' . implode('; ', $fefo) : ''
            ));

            return ['round' => $round, 'fefo' => $fefo];
        });
    }

    /** Validates the numbers of every lot and drops lots with nothing picked. */
    private function cleanLines(array $rows): Collection
    {
        $lines = collect();
        foreach ($rows as $row) {
            $q = fn ($k) => round((float) ($row[$k] ?? 0), 3);
            [$picked, $ripe, $unripe, $rotten, $damaged] = [$q('picked'), $q('ripe'), $q('unripe'), $q('rotten'), $q('damaged')];

            if ($picked <= 0 && $ripe <= 0 && $unripe <= 0 && $rotten <= 0 && $damaged <= 0) {
                continue;
            }
            foreach ([$picked, $ripe, $unripe, $rotten, $damaged] as $n) {
                if ($n < 0) {
                    throw new RuntimeException('Quantities cannot be negative.');
                }
            }

            $id = (int) ($row['stock_batch_id'] ?? 0);
            if ($lines->contains('stock_batch_id', $id)) {
                throw new RuntimeException('Each lot can only appear once in a round.');
            }
            $sum = round($ripe + $unripe + $rotten + $damaged, 3);
            if (abs($picked - $sum) > self::EPS) {
                $label = StockBatch::whereKey($id)->value('batch_no') ?? "lot #{$id}";
                throw new RuntimeException(sprintf(
                    '%s: picked (%s kg) must equal ripe + unripe + rotten + damaged (%s kg).', $label, number_format($picked, 3), number_format($sum, 3)
                ));
            }
            $notes = trim((string) ($row['notes'] ?? ''));
            $lines->push([
                'stock_batch_id' => $id, 'picked' => $picked, 'ripe' => $ripe, 'unripe' => $unripe, 'rotten' => $rotten, 'damaged' => $damaged,
                'waste' => round($rotten + $damaged, 3), 'waste_reason' => $row['waste_reason'] ?? null, 'notes' => $notes !== '' ? $notes : null,
            ]);
        }

        return $lines;
    }

    /** Batch totals are always re-added from the rounds that were not reversed, never incremented. */
    public function recalculateTotals(ProductionBatch $batch): void
    {
        $rows = $batch->rawIssues()->active()->get();

        $batch->update([
            'raw_qty_issued'   => round((float) $rows->sum('qty_ripe'), 3),
            'raw_qty_picked'   => round((float) $rows->sum('qty_picked'), 3),
            'raw_qty_rejected' => round((float) $rows->sum(fn ($r) => (float) $r->qty_rotten + (float) $r->qty_damaged), 3),
            'raw_qty_returned' => round((float) $rows->sum('qty_unripe_returned'), 3),
        ]);
    }

    /** Admin: stop issuing with less ripe fruit than planned. The planned quantity is left alone; yields use what was accepted. */
    public function closeShort(ProductionBatch $batch, string $reason, User $by): void
    {
        DB::transaction(function () use ($batch, $reason, $by) {
            $batch = ProductionBatch::lockForUpdate()->findOrFail($batch->id);

            if ($batch->status !== 'raw_issuing') {
                throw new RuntimeException("{$batch->batch_no} is {$batch->status}; only a batch that is still being issued can be closed short.");
            }
            if ((float) $batch->raw_qty_issued <= self::EPS) {
                throw new RuntimeException('No ripe fruit has been accepted yet, so there is nothing to process. Cancel the batch instead.');
            }

            $batch->transitionTo('raw_issued', ['raw_short_reason' => $reason]);

            activity('production_batches')->performedOn($batch)->causedBy($by)->log(sprintf(
                "Raw issue of '%s' closed short at %s of %s kg ripe: %s",
                $batch->batch_no, number_format((float) $batch->raw_qty_issued, 3), number_format((float) $batch->raw_qty_planned, 3), $reason
            ));
        });
    }

    /**
     * Cancel a batch that has not reached cutting. The ripe fruit goes back to the lots it came from; unripe fruit never left them,
     * and fruit already written off stays written off.
     */
    public function cancel(ProductionBatch $batch, string $reason, User $by): void
    {
        DB::transaction(function () use ($batch, $reason, $by) {
            $batch = ProductionBatch::lockForUpdate()->findOrFail($batch->id);

            if (! in_array($batch->status, ['planned', 'raw_issuing', 'raw_issued'], true)) {
                throw new RuntimeException("{$batch->batch_no} is {$batch->status}; only a batch that has not started cutting can be cancelled.");
            }

            foreach ($batch->rawIssues()->active()->orderBy('stock_batch_id')->get() as $issue) {
                $ripe = round((float) $issue->qty, 3);
                if ($ripe <= 0) {
                    continue;
                }
                $stock = StockBatch::lockForUpdate()->findOrFail($issue->stock_batch_id);
                $stock->qty_on_hand = round((float) $stock->qty_on_hand + $ripe, 3);
                $stock->status = 'active';
                $stock->save();

                $this->ledger($batch, $stock, 'ADJUSTMENT_IN', $ripe, 0, (float) $stock->qty_on_hand, "Returned: {$batch->batch_no} cancelled", $by);
                $this->syncDailyBatches($stock->id, $ripe);
            }

            $batch->transitionTo('cancelled', ['cancel_reason' => $reason]);
            activity('production_batches')->performedOn($batch)->causedBy($by)->log("Batch '{$batch->batch_no}' cancelled: {$reason}");
        });
    }

    private function ledger(ProductionBatch $batch, StockBatch $stock, string $type, float $in, float $out, float $balanceAfter, string $notes, User $by): void
    {
        StockTransaction::create([
            'item_id'             => $stock->item_id,
            'stock_batch_id'      => $stock->id,
            'storage_location_id' => $stock->storage_location_id,
            'transaction_type'    => $type,
            'reference_type'      => 'PRODUCTION_BATCH',
            'reference_id'        => $batch->id,
            'reference_number'    => $batch->batch_no,
            'qty_in'              => $in,
            'qty_out'             => $out,
            'balance_qty_after'   => $balanceAfter,
            'unit_cost'           => $stock->unit_cost,
            'notes'               => $notes,
            'created_by'          => $by->id,
        ]);
    }

    /** Keep the daily fruit batch that grouped this stock batch in step with what is left. */
    private function syncDailyBatches(int $stockBatchId, float $change): void
    {
        $ids = DailyFruitBatchSource::where('stock_batch_id', $stockBatchId)->pluck('daily_fruit_batch_id')->unique();

        foreach (DailyFruitBatch::whereIn('id', $ids)->lockForUpdate()->get() as $daily) {
            $left = max(0, round((float) $daily->qty_remaining + $change, 3));
            $daily->update([
                'qty_remaining' => $left,
                'status'        => $left <= self::EPS ? 'exhausted' : ($left + self::EPS < (float) $daily->total_received_qty ? 'in_processing' : 'open'),
            ]);
        }
    }
}
