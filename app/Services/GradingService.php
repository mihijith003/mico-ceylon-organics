<?php

namespace App\Services;

use App\Models\BatchGrading;
use App\Models\Employee;
use App\Models\Grade;
use App\Models\ProductionBatch;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Post-drying grading: the dried fruit of a batch is sorted into grades, saved as a draft and then finalized. */
class GradingService
{
    private const EPS = 0.0005;

    public function tolerancePercent(): float
    {
        return (float) config('production.grading_tolerance_percent', 2);
    }

    /** Dried fruit available to grade: everything unloaded from the batch's completed drying runs. */
    public function driedQty(ProductionBatch $batch): float
    {
        return round((float) $batch->dryingRuns()->where('status', 'completed')->sum('dried_qty_out'), 3);
    }

    /** Why the batch cannot be graded or completed yet; null when the drying side is finished. */
    public function readiness(ProductionBatch $batch): ?string
    {
        if ($batch->status !== 'drying') {
            return "{$batch->batch_no} is {$batch->status}; only a batch that is drying can be graded or completed.";
        }
        if ($batch->dryingRuns()->where('status', 'running')->exists()) {
            return 'A dryer is still running for this batch. Unload it first.';
        }
        if ($batch->cuttingLogs()->whereNull('ended_at')->exists()) {
            return 'A cutting log is still open. Finish it first.';
        }
        if (! $batch->dryingRuns()->where('status', 'completed')->exists()) {
            return 'No drying run has been completed for this batch.';
        }

        return null;
    }

    public function blocker(ProductionBatch $batch): ?string
    {
        if ($reason = $this->readiness($batch)) {
            return $reason;
        }

        return $this->driedQty($batch) <= self::EPS ? 'Nothing came out of the dryers, so there is nothing to grade.' : null;
    }

    /** Save the grading as a draft (created on first save). */
    public function save(ProductionBatch $batch, array $data, User $by): BatchGrading
    {
        return $this->store($batch, $data, $by, false);
    }

    /** Save and finalize in one step: the figures on screen are exactly what gets locked. */
    public function finalize(ProductionBatch $batch, array $data, User $by): BatchGrading
    {
        return $this->store($batch, $data, $by, true);
    }

    private function store(ProductionBatch $batch, array $data, User $by, bool $finalize): BatchGrading
    {
        return DB::transaction(function () use ($batch, $data, $by, $finalize) {
            $batch   = ProductionBatch::lockForUpdate()->findOrFail($batch->id);
            $grading = BatchGrading::lockForUpdate()->where('production_batch_id', $batch->id)->first();

            if ($grading?->isFinalized()) {
                throw new RuntimeException('This grading is finalized. An admin must reopen it before it can be changed.');
            }
            if ($reason = $this->blocker($batch)) {
                throw new RuntimeException($reason);
            }

            $dried = $this->driedQty($batch);
            $lines = $this->cleanLines($data['lines'] ?? []);
            $sum   = round($lines->sum('qty'), 3);

            if ($sum > $dried + self::EPS) {
                throw new RuntimeException(sprintf(
                    'The graded quantity (%s kg) is more than the dried quantity (%s kg).', number_format($sum, 3), number_format($dried, 3)
                ));
            }

            $employeeId = $data['graded_by_employee_id'] ?? null;
            if ($employeeId) {
                $employee = Employee::find($employeeId);
                if (! $employee || ! $employee->status) {
                    throw new RuntimeException('The person who graded is not an active employee.');
                }
            }

            $reason = trim((string) ($data['unaccounted_reason'] ?? ''));
            $fields = [
                'graded_at'             => $data['graded_at'] ?? ($grading?->graded_at ?? now()),
                'graded_by_employee_id' => $employeeId,
                'total_dried_qty'       => $dried,
                'unaccounted_reason'    => $reason !== '' ? $reason : null,
                'notes'                 => $data['notes'] ?? null,
            ];

            $tolerance = null;
            if ($finalize) {
                $tolerance = $this->checkFinal($lines, $dried, $employeeId, $reason);
            }

            if ($grading) {
                $grading->update($fields);
            } else {
                $grading = BatchGrading::create($fields + ['production_batch_id' => $batch->id, 'status' => 'draft', 'recorded_by' => $by->id]);
            }

            $grading->lines()->delete();
            foreach ($lines as $line) {
                $grading->lines()->create($line);
            }

            if ($finalize) {
                $grading->update([
                    'status' => 'finalized', 'tolerance_percent' => $tolerance,
                    'finalized_by' => $by->id, 'finalized_at' => now(),
                ]);
            }

            activity('batch_gradings')->performedOn($grading)->causedBy($by)->log(
                $finalize
                    ? "Grading of '{$batch->batch_no}' finalized: " . number_format($sum, 3) . ' of ' . number_format($dried, 3) . ' kg graded'
                    : "Grading of '{$batch->batch_no}' saved as draft"
            );

            return $grading;
        });
    }

    /** Rules that apply only when the grading is locked. Returns the tolerance used. */
    private function checkFinal(Collection $lines, float $dried, $employeeId, string $reason): float
    {
        if ($lines->isEmpty()) {
            throw new RuntimeException('Enter a quantity for at least one grade before finalizing.');
        }
        if (! $employeeId) {
            throw new RuntimeException('Choose who graded this batch.');
        }

        $tolerance = $this->tolerancePercent();
        $gap       = round($dried - $lines->sum('qty'), 3);
        $pct       = $dried > 0 ? round($gap / $dried * 100, 4) : 0.0;

        if ($pct > $tolerance + 0.00001 && $reason === '') {
            throw new RuntimeException(sprintf(
                '%s kg (%s%%) of the dried fruit is not accounted for, which is more than the %s%% allowed. Write the reason first.',
                number_format($gap, 3), rtrim(rtrim(number_format($pct, 2), '0'), '.'), rtrim(rtrim(number_format($tolerance, 2), '0'), '.')
            ));
        }

        return $tolerance;
    }

    /** One entry per grade with a quantity; rows left empty are dropped. */
    private function cleanLines(array $rows): Collection
    {
        $lines = collect();
        foreach ($rows as $row) {
            $qty = round((float) ($row['qty'] ?? 0), 3);
            if ($qty <= 0) {
                continue;
            }
            $gradeId = (int) ($row['grade_id'] ?? 0);
            if ($lines->contains('grade_id', $gradeId)) {
                throw new RuntimeException('Each grade can only be entered once.');
            }
            $grade = Grade::find($gradeId);
            if (! $grade || ! $grade->status) {
                throw new RuntimeException('One of the grades is missing or inactive.');
            }
            $remarks = trim((string) ($row['remarks'] ?? ''));
            $lines->push(['grade_id' => $grade->id, 'qty' => $qty, 'remarks' => $remarks !== '' ? $remarks : null]);
        }

        return $lines;
    }

    /** Admin only: send a finalized grading back to draft, while the batch is not completed. The reason is kept. */
    public function reopen(BatchGrading $grading, string $reason, User $by): BatchGrading
    {
        return DB::transaction(function () use ($grading, $reason, $by) {
            $batch   = ProductionBatch::lockForUpdate()->findOrFail($grading->production_batch_id);
            $grading = BatchGrading::lockForUpdate()->with('lines.grade')->findOrFail($grading->id);

            if (! $grading->isFinalized()) {
                throw new RuntimeException('This grading is not finalized.');
            }
            if ($batch->status !== 'drying') {
                throw new RuntimeException("{$batch->batch_no} is {$batch->status}. A grading can only be reopened before the batch is completed; use Re-grade in Stock afterwards.");
            }

            $before = $grading->lines->mapWithKeys(fn ($l) => [$l->grade->code => (float) $l->qty])->all();
            $grading->update([
                'status' => 'draft', 'finalized_by' => null, 'finalized_at' => null,
                'reopened_by' => $by->id, 'reopened_at' => now(), 'reopen_reason' => $reason,
            ]);

            activity('batch_gradings')->performedOn($grading)->causedBy($by)
                ->withProperties(['reason' => $reason, 'quantities_before' => $before])
                ->log("Grading of '{$batch->batch_no}' reopened: {$reason}");

            return $grading;
        });
    }

    /**
     * How the raw cost of a batch is shared between its saleable grades: returns [grade_id => unit cost per kg].
     * By weight: every saleable grade costs the same per kg. Rejects carry nothing (their share stays with the saleable fruit).
     * To cost by value instead, change only this method.
     */
    public function allocateRawCostByWeight(ProductionBatch $batch, Collection $saleableLines): array
    {
        $rawCost = round((float) $batch->rawIssues()->get()->sum(fn ($i) => (float) $i->qty * (float) $i->unit_cost), 2);
        $qty     = round((float) $saleableLines->sum(fn ($l) => (float) $l->qty), 3);
        $perKg   = $qty > 0 ? round($rawCost / $qty, 4) : 0.0;

        return $saleableLines->mapWithKeys(fn ($l) => [$l->grade_id => $perKg])->all();
    }

    /** Figures for the grading screen and summaries. */
    public function figures(ProductionBatch $batch, ?BatchGrading $grading): array
    {
        $dried  = $grading?->isFinalized() ? (float) $grading->total_dried_qty : $this->driedQty($batch);
        $lines  = $grading ? $grading->lines()->with('grade')->get() : collect();
        $graded = round((float) $lines->sum('qty'), 3);
        $reject = round((float) $lines->filter(fn ($l) => $l->grade->is_reject)->sum('qty'), 3);

        return [
            'dried'       => $dried,
            'graded'      => $graded,
            'saleable'    => round($graded - $reject, 3),
            'reject'      => $reject,
            'unaccounted' => round($dried - $graded, 3),
            'tolerance'   => $this->tolerancePercent(),
        ];
    }
}
