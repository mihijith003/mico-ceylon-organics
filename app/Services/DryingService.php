<?php

namespace App\Services;

use App\Models\Dryer;
use App\Models\Employee;
use App\Models\ProductionBatch;
use App\Models\DryingRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Loading, unloading and aborting dryer runs. The dryer row is locked first so a dryer cannot be double-booked. */
class DryingService
{
    private const EPS = 0.0005;

    /** Cut fruit not yet in a dryer: finished cutting output minus everything loaded in runs that were not aborted. */
    public function availableToLoad(ProductionBatch $batch): float
    {
        $cut    = (float) $batch->cuttingLogs()->whereNotNull('ended_at')->sum('qty_out');
        $loaded = (float) $batch->dryingRuns()->whereIn('status', ['running', 'completed'])->sum('loaded_qty');

        return round(max(0, $cut - $loaded), 3);
    }

    public function load(ProductionBatch $batch, array $data, User $by): DryingRun
    {
        return DB::transaction(function () use ($batch, $data, $by) {
            $dryer = Dryer::lockForUpdate()->findOrFail($data['dryer_id']);
            $batch = ProductionBatch::lockForUpdate()->findOrFail($batch->id);

            if (! in_array($batch->status, ['cutting', 'drying'], true)) {
                throw new RuntimeException($batch->status === 'raw_issued'
                    ? "Nothing has been cut for {$batch->batch_no} yet."
                    : "{$batch->batch_no} is {$batch->status}; it cannot be loaded into a dryer.");
            }
            if (\App\Models\BatchGrading::where('production_batch_id', $batch->id)->where('status', 'finalized')->exists()) {
                throw new RuntimeException("{$batch->batch_no} has a finalized grading. Reopen the grading before loading more fruit.");
            }
            if (! $dryer->is_active) {
                throw new RuntimeException("{$dryer->dryer_code} is inactive.");
            }
            if ($dryer->status === 'maintenance') {
                throw new RuntimeException("{$dryer->dryer_code} is under maintenance.");
            }
            if (DryingRun::where('dryer_id', $dryer->id)->where('status', 'running')->exists()) {
                throw new RuntimeException("{$dryer->dryer_code} is already in use. Unload it first.");
            }

            $employee = Employee::find($data['loaded_by_employee_id']);
            if (! $employee || ! $employee->status) {
                throw new RuntimeException('The person loading is not an active employee.');
            }

            $qty  = round((float) $data['loaded_qty'], 3);
            $room = $this->availableToLoad($batch);
            if ($qty > $room + self::EPS) {
                throw new RuntimeException(sprintf(
                    'Only %s kg of cut fruit is waiting to be dried, but %s kg was entered.',
                    number_format($room, 3), number_format($qty, 3)
                ));
            }
            if ($dryer->capacity_kg !== null && $qty > (float) $dryer->capacity_kg + self::EPS && empty($data['confirm_over_capacity'])) {
                throw new CapacityWarning((float) $dryer->capacity_kg, $qty, $dryer->dryer_code);
            }

            $run = $batch->dryingRuns()->create([
                'dryer_id'              => $dryer->id,
                'loaded_qty'            => $qty,
                'loaded_by_employee_id' => $employee->id,
                'loaded_at'             => now(),
                'min_temp_c'            => $dryer->min_temp_c,
                'max_temp_c'            => $dryer->max_temp_c,
                'status'                => 'running',
                'notes'                 => $data['notes'] ?? null,
                'recorded_by'           => $by->id,
            ]);

            $dryer->update(['status' => 'in_use']);
            if ($batch->status === 'cutting') {
                $batch->transitionTo('drying');
            }

            return $run;
        });
    }

    public function unload(DryingRun $run, array $data, User $by): DryingRun
    {
        return DB::transaction(function () use ($run, $data, $by) {
            $run = DryingRun::lockForUpdate()->findOrFail($run->id);
            $dryer = Dryer::lockForUpdate()->findOrFail($run->dryer_id);

            if ($run->status !== 'running') {
                throw new RuntimeException('This drying run is no longer running.');
            }
            $employee = Employee::find($data['unloaded_by_employee_id']);
            if (! $employee || ! $employee->status) {
                throw new RuntimeException('The person unloading is not an active employee.');
            }

            $out = round((float) $data['dried_qty_out'], 3);
            if ($out > (float) $run->loaded_qty + self::EPS) {
                throw new RuntimeException(sprintf(
                    'Dried quantity (%s kg) cannot be more than the %s kg loaded.', number_format($out, 3), number_format((float) $run->loaded_qty, 3)
                ));
            }

            $run->transitionTo('completed', [
                'unloaded_at' => now(), 'unloaded_by_employee_id' => $employee->id, 'dried_qty_out' => $out,
                'notes' => $data['notes'] ?? $run->notes,
            ]);
            $this->release($dryer);

            return $run;
        });
    }

    /** The loaded kg become available to load again. */
    public function abort(DryingRun $run, string $reason, User $by): void
    {
        DB::transaction(function () use ($run, $reason, $by) {
            $run = DryingRun::lockForUpdate()->findOrFail($run->id);
            $dryer = Dryer::lockForUpdate()->findOrFail($run->dryer_id);

            if ($run->status !== 'running') {
                throw new RuntimeException('Only a running drying run can be aborted.');
            }

            $run->transitionTo('aborted', ['unloaded_at' => now(), 'notes' => trim(($run->notes ? $run->notes . "\n" : '') . "Aborted: {$reason}")]);
            $this->release($dryer);

            activity('drying_runs')->performedOn($run)->causedBy($by)->log("Drying run #{$run->id} aborted: {$reason}");
        });
    }

    private function release(Dryer $dryer): void
    {
        if ($dryer->status === 'in_use') {
            $dryer->update(['status' => 'available']);
        }
    }
}
