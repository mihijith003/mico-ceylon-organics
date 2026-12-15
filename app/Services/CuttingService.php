<?php

namespace App\Services;

use App\Models\CutShape;
use App\Models\CuttingLog;
use App\Models\Employee;
use App\Models\ProductionBatch;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Cutting logs for a production batch. Times are set by the server; only an Admin can correct them. */
class CuttingService
{
    private const EPS = 0.0005;

    public function start(ProductionBatch $batch, array $data, User $by): CuttingLog
    {
        return DB::transaction(function () use ($batch, $data, $by) {
            $batch = ProductionBatch::lockForUpdate()->findOrFail($batch->id);

            if (! in_array($batch->status, ['raw_issued', 'cutting', 'drying'], true)) {
                throw new RuntimeException($batch->status === 'planned'
                    ? "Raw fruit has not been issued to {$batch->batch_no} yet."
                    : "{$batch->batch_no} is {$batch->status}; cutting cannot be recorded.");
            }

            $cutter = Employee::find($data['cutter_employee_id']);
            if (! $cutter || ! $cutter->status) {
                throw new RuntimeException('The cutter is not an active employee.');
            }
            $peelerId = $data['peeler_employee_id'] ?? null;
            if ($peelerId) {
                $peeler = Employee::find($peelerId);
                if (! $peeler || ! $peeler->status) {
                    throw new RuntimeException('The peeler is not an active employee.');
                }
            }
            $shape = CutShape::find($data['cut_shape_id']);
            if (! $shape || ! $shape->status) {
                throw new RuntimeException('The cut shape is not active.');
            }

            $qtyIn = round((float) $data['qty_in'], 3);
            $left  = $this->rawLeft($batch);
            if ($qtyIn > $left + self::EPS) {
                throw new RuntimeException(sprintf(
                    'Only %s kg of the %s kg issued is left to cut, but %s kg was entered.',
                    number_format($left, 3), number_format((float) $batch->raw_qty_issued, 3), number_format($qtyIn, 3)
                ));
            }

            $log = $batch->cuttingLogs()->create([
                'cut_shape_id'        => $shape->id,
                'cutter_employee_id'  => $cutter->id,
                'peeler_employee_id'  => $peelerId ?: null,
                'started_at'          => now(),
                'qty_in'              => $qtyIn,
                'notes'               => $data['notes'] ?? null,
                'recorded_by'         => $by->id,
            ]);

            if ($batch->status === 'raw_issued') {
                $batch->transitionTo('cutting');
            }

            return $log;
        });
    }

    public function finish(CuttingLog $log, array $data, User $by): CuttingLog
    {
        return DB::transaction(function () use ($log, $data, $by) {
            $log = CuttingLog::lockForUpdate()->findOrFail($log->id);
            ProductionBatch::lockForUpdate()->findOrFail($log->production_batch_id);

            if ($log->ended_at) {
                throw new RuntimeException('This cutting log is already finished.');
            }

            $out   = round((float) $data['qty_out'], 3);
            $waste = round((float) $data['waste_qty'], 3);
            if ($out + $waste > (float) $log->qty_in + self::EPS) {
                throw new RuntimeException(sprintf(
                    'Cut quantity plus waste (%s kg) is more than the %s kg that went in.',
                    number_format($out + $waste, 3), number_format((float) $log->qty_in, 3)
                ));
            }

            $log->update([
                'ended_at'  => now(),
                'qty_out'   => $out,
                'waste_qty' => $waste,
                'notes'     => $data['notes'] ?? $log->notes,
            ]);

            return $log;
        });
    }

    /** Admin only. Old and new times go to the activity log. */
    public function correctTimes(CuttingLog $log, Carbon $startedAt, ?Carbon $endedAt, string $reason, User $by): CuttingLog
    {
        return DB::transaction(function () use ($log, $startedAt, $endedAt, $reason, $by) {
            $log = CuttingLog::lockForUpdate()->findOrFail($log->id);

            if ($startedAt->isFuture() || ($endedAt && $endedAt->isFuture())) {
                throw new RuntimeException('Times cannot be in the future.');
            }
            if (! $log->ended_at && $endedAt) {
                throw new RuntimeException('Finish the cutting log before setting an end time.');
            }
            if ($log->ended_at && ! $endedAt) {
                throw new RuntimeException('A finished cutting log needs an end time.');
            }
            if ($endedAt && $endedAt->lessThanOrEqualTo($startedAt)) {
                throw new RuntimeException('The end time must be after the start time.');
            }

            $old = ['started_at' => $log->started_at?->format('Y-m-d H:i'), 'ended_at' => $log->ended_at?->format('Y-m-d H:i')];

            $log->update([
                'started_at' => $startedAt, 'ended_at' => $endedAt,
                'time_correction_reason' => $reason, 'corrected_by' => $by->id, 'corrected_at' => now(),
            ]);

            activity('cutting_logs')->performedOn($log)->causedBy($by)
                ->withProperties(['old' => $old, 'new' => ['started_at' => $startedAt->format('Y-m-d H:i'), 'ended_at' => $endedAt?->format('Y-m-d H:i')], 'reason' => $reason])
                ->log("Times of cutting log #{$log->id} corrected");

            return $log;
        });
    }

    /** Raw fruit issued to the batch that no cutting log has taken yet. */
    public function rawLeft(ProductionBatch $batch): float
    {
        return round(max(0, (float) $batch->raw_qty_issued - (float) $batch->cuttingLogs()->sum('qty_in')), 3);
    }
}
