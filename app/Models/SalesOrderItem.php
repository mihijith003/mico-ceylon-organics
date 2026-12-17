<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SalesOrderItem extends Model
{
    use HasFactory, LogsModelActivity;

    protected $fillable = ['sales_order_id', 'item_id', 'uom_id', 'required_grade_id', 'qty_ordered', 'unit_price', 'qty_produced', 'remarks'];

    protected $casts = [
        'qty_ordered'  => 'decimal:3',
        'unit_price'   => 'decimal:4',
        'qty_produced' => 'decimal:3',
    ];

    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function item()
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function requiredGrade()
    {
        return $this->belongsTo(Grade::class, 'required_grade_id')->withTrashed();
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class, 'uom_id')->withTrashed();
    }

    public function productionOrders()
    {
        return $this->hasMany(SalesProductionOrder::class);
    }

    protected function activityLabel(): string
    {
        return "Sales order line #{$this->id}";
    }
}
