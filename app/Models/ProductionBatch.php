<?php

namespace App\Models;

use App\Models\Concerns\HasStatusTransitions;
use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductionBatch extends Model
{
    use HasFactory, LogsModelActivity, HasStatusTransitions;

    public const STATUS_LABELS = [
        'planned'     => ['Planned', 'secondary'],
        'raw_issuing' => ['Raw Issuing', 'info'],
        'raw_issued'  => ['Raw Issued', 'info'],
        'cutting'    => ['Cutting', 'primary'],
        'drying'     => ['Drying', 'warning'],
        'completed'  => ['Completed', 'success'],
        'cancelled'  => ['Cancelled', 'dark'],
    ];

    public const TRANSITIONS = [
        'planned'     => ['raw_issuing', 'raw_issued', 'cancelled'],
        'raw_issuing' => ['raw_issued', 'planned', 'cancelled'],   // back to planned only when the last round is reversed
        'raw_issued'  => ['cutting', 'raw_issuing', 'cancelled'],   // back to raw_issuing only when a round is reversed
        'cutting'    => ['drying'],
        'drying'     => ['completed'],
    ];

    protected $fillable = [
        'batch_no', 'sales_production_order_id', 'batch_date', 'planned_qty', 'yield_ratio',
        'raw_qty_planned', 'raw_qty_issued', 'raw_qty_picked', 'raw_qty_rejected', 'raw_qty_returned',
        'raw_override_reason', 'raw_short_reason', 'actual_finished_qty', 'actual_yield_ratio', 'status',
        'finished_stock_batch_id', 'override_reason', 'cancel_reason', 'completed_at',
        'completed_by', 'notes', 'created_by',
    ];

    protected $casts = [
        'batch_date'          => 'date',
        'planned_qty'         => 'decimal:3',
        'yield_ratio'         => 'decimal:3',
        'raw_qty_planned'     => 'decimal:3',
        'raw_qty_issued'      => 'decimal:3',
        'raw_qty_picked'      => 'decimal:3',
        'raw_qty_rejected'    => 'decimal:3',
        'raw_qty_returned'    => 'decimal:3',
        'actual_finished_qty' => 'decimal:3',
        'actual_yield_ratio'  => 'decimal:3',
        'completed_at'        => 'datetime',
    ];

    protected $attributes = ['status' => 'planned'];

    public function productionOrder()
    {
        return $this->belongsTo(SalesProductionOrder::class, 'sales_production_order_id');
    }

    public function rawIssues()
    {
        return $this->hasMany(ProductionBatchRawIssue::class);
    }

    public function cuttingLogs()
    {
        return $this->hasMany(CuttingLog::class);
    }

    public function dryingRuns()
    {
        return $this->hasMany(DryingRun::class);
    }

    public function grading()
    {
        return $this->hasOne(BatchGrading::class);
    }

    public function finishedStockBatch()
    {
        return $this->belongsTo(StockBatch::class, 'finished_stock_batch_id')->withTrashed();
    }

    /** What a customer is told: no internal stages. */
    public function customerStatus(): string
    {
        return match ($this->status) {
            'planned', 'raw_issuing', 'raw_issued' => 'Scheduled',
            'cutting', 'drying'     => 'In progress',
            'completed'             => 'Completed',
            default                 => 'Cancelled',
        };
    }

    protected function activityLabel(): string
    {
        return "Production batch '{$this->batch_no}'";
    }
}
