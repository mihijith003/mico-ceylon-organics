<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CuttingLog extends Model
{
    use HasFactory, LogsModelActivity;

    protected $fillable = [
        'production_batch_id', 'cut_shape_id', 'cutter_employee_id', 'peeler_employee_id',
        'started_at', 'ended_at', 'qty_in', 'qty_out', 'waste_qty', 'notes', 'recorded_by',
        'time_correction_reason', 'corrected_by', 'corrected_at',
    ];

    protected $casts = [
        'started_at'   => 'datetime',
        'ended_at'     => 'datetime',
        'corrected_at' => 'datetime',
        'qty_in'       => 'decimal:3',
        'qty_out'      => 'decimal:3',
        'waste_qty'    => 'decimal:3',
    ];

    public function productionBatch()
    {
        return $this->belongsTo(ProductionBatch::class);
    }

    public function cutShape()
    {
        return $this->belongsTo(CutShape::class)->withTrashed();
    }

    public function cutter()
    {
        return $this->belongsTo(Employee::class, 'cutter_employee_id')->withTrashed();
    }

    public function peeler()
    {
        return $this->belongsTo(Employee::class, 'peeler_employee_id')->withTrashed();
    }

    protected function activityLabel(): string
    {
        return "Cutting log #{$this->id}";
    }
}
