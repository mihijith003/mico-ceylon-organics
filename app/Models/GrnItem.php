<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class GrnItem extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'grn_id', 'purchase_order_item_id', 'item_id', 'uom_id', 'storage_location_id',
        'stock_batch_id', 'qty_received', 'qty_rejected', 'qty_accepted',
        'unit_cost', 'expiry_date', 'notes',
    ];

    protected $casts = [
        'qty_received' => 'decimal:3',
        'qty_rejected' => 'decimal:3',
        'qty_accepted' => 'decimal:3',
        'unit_cost'    => 'decimal:4',
        'expiry_date'  => 'date',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['grn_id', 'purchase_order_item_id', 'item_id', 'qty_received', 'qty_rejected', 'qty_accepted', 'unit_cost', 'expiry_date', 'stock_batch_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('grn_items')
            ->setDescriptionForEvent(fn(string $e) => "GRN line #{$this->id} has been {$e}");
    }

    public function grn()
    {
        return $this->belongsTo(Grn::class)->withTrashed();
    }

    public function purchaseOrderItem()
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function item()
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class, 'uom_id')->withTrashed();
    }

    public function storageLocation()
    {
        return $this->belongsTo(StorageLocation::class)->withTrashed();
    }

    public function stockBatch()
    {
        return $this->belongsTo(StockBatch::class)->withTrashed();
    }
}