<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BatchGrading extends Model
{
    use HasFactory, LogsModelActivity;

    protected $fillable = [
        'production_batch_id', 'graded_at', 'graded_by_employee_id', 'total_dried_qty', 'unaccounted_reason',
        'tolerance_percent', 'notes', 'status', 'finalized_by', 'finalized_at',
        'reopened_by', 'reopened_at', 'reopen_reason', 'recorded_by',
    ];

    protected $casts = [
        'graded_at'         => 'datetime',
        'finalized_at'      => 'datetime',
        'reopened_at'       => 'datetime',
        'total_dried_qty'   => 'decimal:3',
        'tolerance_percent' => 'decimal:2',
    ];

    protected $attributes = ['status' => 'draft'];

    public function batch()
    {
        return $this->belongsTo(ProductionBatch::class, 'production_batch_id');
    }

    public function lines()
    {
        return $this->hasMany(BatchGradingLine::class);
    }

    public function gradedBy()
    {
        return $this->belongsTo(Employee::class, 'graded_by_employee_id')->withTrashed();
    }

    public function isFinalized(): bool
    {
        return $this->status === 'finalized';
    }

    protected function activityLabel(): string
    {
        return "Grading of batch #{$this->production_batch_id}";
    }
}
