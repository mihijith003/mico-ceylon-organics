<?php

namespace App\Models;

use App\Models\Concerns\HasStatusTransitions;
use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DryingRun extends Model
{
    use HasFactory, LogsModelActivity, HasStatusTransitions;

    public const TRANSITIONS = [
        'running' => ['completed', 'aborted'],
    ];

    protected $fillable = [
        'production_batch_id', 'dryer_id', 'loaded_qty', 'loaded_by_employee_id', 'loaded_at',
        'min_temp_c', 'max_temp_c', 'unloaded_at', 'unloaded_by_employee_id', 'dried_qty_out',
        'status', 'notes', 'recorded_by',
    ];

    protected $casts = [
        'loaded_at'     => 'datetime',
        'unloaded_at'   => 'datetime',
        'loaded_qty'    => 'decimal:3',
        'dried_qty_out' => 'decimal:3',
        'min_temp_c'    => 'decimal:1',
        'max_temp_c'    => 'decimal:1',
    ];

    protected $attributes = ['status' => 'running'];

    public function productionBatch()
    {
        return $this->belongsTo(ProductionBatch::class);
    }

    public function dryer()
    {
        return $this->belongsTo(Dryer::class)->withTrashed();
    }

    public function loadedBy()
    {
        return $this->belongsTo(Employee::class, 'loaded_by_employee_id')->withTrashed();
    }

    public function unloadedBy()
    {
        return $this->belongsTo(Employee::class, 'unloaded_by_employee_id')->withTrashed();
    }

    public function temperatureLogs()
    {
        return $this->hasMany(DryerTemperatureLog::class);
    }

    protected function activityLabel(): string
    {
        return "Drying run #{$this->id}";
    }
}
