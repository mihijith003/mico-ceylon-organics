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
        'item_category_id', 'uom_id', 'fruit_variety', 'source_item_id', 'yield_ratio',
        'reorder_level', 'shelf_life_days', 'standard_cost',
        'selling_price', 'status',
    ];

    protected $casts = [
        'status'        => 'boolean',
        'reorder_level' => 'decimal:3',
        'standard_cost' => 'decimal:4',
        'selling_price' => 'decimal:4',
        'yield_ratio'   => 'decimal:3',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['item_code', 'name', 'item_type', 'status', 'reorder_level', 'source_item_id', 'yield_ratio'])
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

    /** Raw fruit a finished product is made from. */
    public function sourceItem()
    {
        return $this->belongsTo(Item::class, 'source_item_id')->withTrashed();
    }

    /** Finished products made from this raw fruit. */
    public function derivedProducts()
    {
        return $this->hasMany(Item::class, 'source_item_id');
    }

    /** Finished products that can be ordered and produced: active, source fruit set, yield set, unit KG. */
    public function scopeProducible($query)
    {
        return $query->where('item_type', 'finished_product')
            ->where('status', true)
            ->whereNotNull('source_item_id')
            ->where('yield_ratio', '>', 0)
            ->whereHas('uom', fn ($u) => $u->where('code', 'KG'));
    }

    /** Production works in kilograms only. */
    public function isProducible(): bool
    {
        return $this->item_type === 'finished_product'
            && $this->source_item_id !== null
            && (float) $this->yield_ratio > 0
            && strtoupper((string) $this->uom?->code) === 'KG';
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