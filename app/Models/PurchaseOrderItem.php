<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class PurchaseOrderItem extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'purchase_order_id', 'item_id', 'uom_id', 'qty_ordered', 'qty_received',
        'unit_price', 'tax_rate', 'tax_amount', 'line_total', 'remarks',
    ];

    protected $casts = [
        'qty_ordered'  => 'decimal:3',
        'qty_received' => 'decimal:3',
        'unit_price'   => 'decimal:4',
        'tax_rate'     => 'decimal:2',
        'tax_amount'   => 'decimal:2',
        'line_total'   => 'decimal:2',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['purchase_order_id', 'item_id', 'uom_id', 'qty_ordered', 'qty_received', 'unit_price', 'tax_rate', 'line_total'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('purchase_order_items')
            ->setDescriptionForEvent(fn(string $e) => "Purchase order line #{$this->id} has been {$e}");
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function item()
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class, 'uom_id')->withTrashed();
    }

    public function getRemainingQtyAttribute()
    {
        return max(0, (float) $this->qty_ordered - (float) $this->qty_received);
    }
}
