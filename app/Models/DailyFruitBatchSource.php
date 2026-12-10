<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DailyFruitBatchSource extends Model
{
    use HasFactory;

    protected $fillable = [
        'daily_fruit_batch_id', 'stock_batch_id', 'grn_id', 'supplier_id',
        'allocated_qty', 'unit_cost', 'line_cost',
    ];

    protected $casts = [
        'allocated_qty' => 'decimal:3',
        'unit_cost'     => 'decimal:4',
        'line_cost'     => 'decimal:2',
    ];

    public function dailyFruitBatch()
    {
        return $this->belongsTo(DailyFruitBatch::class)->withTrashed();
    }

    public function stockBatch()
    {
        return $this->belongsTo(StockBatch::class)->withTrashed();
    }

    public function grn()
    {
        return $this->belongsTo(Grn::class)->withTrashed();
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }
}
