<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Item extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    protected $fillable = [
        'item_code', 'name', 'description', 'item_type',
        'item_category_id', 'uom_id', 'fruit_variety',
        'reorder_level', 'shelf_life_days', 'standard_cost',
        'selling_price', 'status',
    ];

    protected $casts = [
        'status'        => 'boolean',
        'reorder_level' => 'decimal:3',
        'standard_cost' => 'decimal:4',
        'selling_price' => 'decimal:4',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['item_code', 'name', 'item_type', 'status', 'reorder_level'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('items')
            ->setDescriptionForEvent(fn(string $e) => "Item '{$this->name}' has been {$e}");
    }

    public function category()
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class, 'uom_id');
    }

    public function supplierItems()
    {
        return $this->hasMany(SupplierItem::class);
    }

    public function purchaseOrderItems()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function stockBatches()
    {
        return $this->hasMany(StockBatch::class);
    }

    public function stockTransactions()
    {
        return $this->hasMany(StockTransaction::class);
    }

    public function suppliers()
    {
        return $this->belongsToMany(Supplier::class, 'supplier_items')
            ->withPivot(['last_price', 'lead_time_days', 'notes'])
            ->withTimestamps();
    }
}