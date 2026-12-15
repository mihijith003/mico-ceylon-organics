<?php

namespace App\Services;

use App\Models\Dryer;
use App\Models\DryerTemperatureLog;
use App\Models\DryingRun;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Temperature readings for dryers that are running. Readings are append-only. */
class TemperatureService
{
    /** Minutes without a reading after which a running dryer is overdue. */
    public const OVERDUE_MINUTES = 60;

    public function record(array $data, User $by): DryerTemperatureLog
    {
        return DB::transaction(function () use ($data, $by) {
            $dryer = Dryer::lockForUpdate()->findOrFail($data['dryer_id']);
            $run = DryingRun::where('dryer_id', $dryer->id)->where('status', 'running')->lockForUpdate()->first();

            if (! $run) {
                throw new RuntimeException("{$dryer->dryer_code} has no running drying run, so no reading can be recorded.");
            }
            $employee = Employee::find($data['recorded_by_employee_id']);
            if (! $employee || ! $employee->status) {
                throw new RuntimeException('The person recording is not an active employee.');
            }

            $temp = round((float) $data['temperature_c'], 1);

            return DryerTemperatureLog::create([
                'drying_run_id'           => $run->id,
                'dryer_id'                => $dryer->id,
                'recorded_at'             => now(),
                'temperature_c'           => $temp,
                'recorded_by_employee_id' => $employee->id,
                'recorded_by'             => $by->id,
                'is_out_of_range'         => self::outOfRange($temp, $run->min_temp_c, $run->max_temp_c),
                'notes'                   => $data['notes'] ?? null,
            ]);
        });
    }

    /** A limit that is not set is not checked. */
    public static function outOfRange(float $temp, $min, $max): bool
    {
        return ($min !== null && $temp < (float) $min) || ($max !== null && $temp > (float) $max);
    }

    /** Where a running dryer stands: last reading, minutes since the last check (or loading), and whether it is overdue. */
    public function standing(DryingRun $run): array
    {
        $last = $run->temperatureLogs()->latest('recorded_at')->latest('id')->first();
        $since = $last?->recorded_at ?? $run->loaded_at;
        $minutes = (int) max(0, $since->diffInMinutes(now()));

        return [
            'last'           => $last,
            'minutes'        => $minutes,
            'overdue'        => $minutes > self::OVERDUE_MINUTES,
            'out_of_range'   => (bool) $last?->is_out_of_range,
        ];
    }
}
