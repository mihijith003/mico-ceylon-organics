<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductionFruitConsumption extends Model
{
    use HasFactory;

    protected $fillable = [
        'production_order_id', 'daily_fruit_batch_id', 'stock_batch_id',
        'gross_picked_qty', 'rotten_qty', 'ripe_qty', 'peel_qty', 'flesh_qty', 'seed_waste_qty',
        'batch_unit_cost', 'consumed_raw_cost', 'effective_flesh_cost_per_kg', 'remarks',
    ];

    protected $casts = [
        'gross_picked_qty'            => 'decimal:3',
        'rotten_qty'                  => 'decimal:3',
        'ripe_qty'                    => 'decimal:3',
        'peel_qty'                    => 'decimal:3',
        'flesh_qty'                   => 'decimal:3',
        'seed_waste_qty'              => 'decimal:3',
        'batch_unit_cost'             => 'decimal:4',
        'consumed_raw_cost'           => 'decimal:2',
        'effective_flesh_cost_per_kg' => 'decimal:4',
    ];

    public function productionOrder()
    {
        return $this->belongsTo(ProductionOrder::class)->withTrashed();
    }

    public function dailyFruitBatch()
    {
        return $this->belongsTo(DailyFruitBatch::class)->withTrashed();
    }

    public function stockBatch()
    {
        return $this->belongsTo(StockBatch::class)->withTrashed();
    }
}
