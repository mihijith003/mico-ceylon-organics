<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductionBatchRawIssue extends Model
{
    use HasFactory, LogsModelActivity;

    protected $fillable = [
        'production_batch_id', 'stock_batch_id', 'qty', 'unit_cost', 'issued_by',
        'qty_picked', 'qty_ripe', 'qty_unripe_returned', 'qty_rotten', 'qty_damaged',
        'sorted_by_employee_id', 'sorted_at', 'issue_round', 'waste_reason', 'notes',
        'reversed_at', 'reversed_by', 'reversal_reason',
    ];

    protected $casts = [
        'qty'                 => 'decimal:3',
        'unit_cost'           => 'decimal:4',
        'qty_picked'          => 'decimal:3',
        'qty_ripe'            => 'decimal:3',
        'qty_unripe_returned' => 'decimal:3',
        'qty_rotten'          => 'decimal:3',
        'qty_damaged'         => 'decimal:3',
        'sorted_at'           => 'datetime',
        'reversed_at'         => 'datetime',
        'issue_round'         => 'integer',
    ];

    /** Rows of rounds that were not reversed: the only ones that count towards totals and cost. */
    public function scopeActive($query)
    {
        return $query->whereNull('reversed_at');
    }

    /** Rotten + damaged: written off. */
    public function wasteQty(): float
    {
        return round((float) $this->qty_rotten + (float) $this->qty_damaged, 3);
    }

    /** Old rows (before sorting existed) have no sorter: everything issued is treated as ripe. */
    public function isSortingRecorded(): bool
    {
        return $this->sorted_by_employee_id !== null;
    }

    public function sorter()
    {
        return $this->belongsTo(Employee::class, 'sorted_by_employee_id')->withTrashed();
    }

    public function reverser()
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function productionBatch()
    {
        return $this->belongsTo(ProductionBatch::class);
    }

    public function stockBatch()
    {
        return $this->belongsTo(StockBatch::class)->withTrashed();
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    protected function activityLabel(): string
    {
        return "Raw issue #{$this->id}";
    }
}
