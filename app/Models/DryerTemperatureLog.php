<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DryerTemperatureLog extends Model
{
    use HasFactory, LogsModelActivity;

    protected $fillable = [
        'drying_run_id', 'dryer_id', 'recorded_at', 'temperature_c', 'recorded_by_employee_id',
        'recorded_by', 'is_out_of_range', 'notes',
    ];

    protected $casts = [
        'recorded_at'     => 'datetime',
        'temperature_c'   => 'decimal:1',
        'is_out_of_range' => 'boolean',
    ];

    public function dryingRun()
    {
        return $this->belongsTo(DryingRun::class);
    }

    public function dryer()
    {
        return $this->belongsTo(Dryer::class)->withTrashed();
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'recorded_by_employee_id')->withTrashed();
    }

    protected function activityLabel(): string
    {
        return "Temperature reading #{$this->id}";
    }
}
