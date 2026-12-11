<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductionPackagingConsumption extends Model
{
    use HasFactory;

    protected $fillable = [
        'production_order_id', 'item_id', 'stock_batch_id', 'uom_id',
        'qty_used', 'unit_cost', 'total_cost',
    ];

    protected $casts = [
        'qty_used'   => 'decimal:3',
        'unit_cost'  => 'decimal:4',
        'total_cost' => 'decimal:2',
    ];

    public function productionOrder()
    {
        return $this->belongsTo(ProductionOrder::class)->withTrashed();
    }

    public function item()
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function stockBatch()
    {
        return $this->belongsTo(StockBatch::class)->withTrashed();
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class, 'uom_id')->withTrashed();
    }
}
