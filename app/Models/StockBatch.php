<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class StockBatch extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    protected $fillable = [
        'batch_no', 'item_id', 'storage_location_id', 'grade_id', 'uom_id', 'grn_id', 'grn_item_id',
        'expiry_date', 'unit_cost', 'qty_on_hand', 'status',
    ];

    protected $casts = [
        'expiry_date' => 'date',
        'unit_cost'   => 'decimal:4',
        'qty_on_hand' => 'decimal:3',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['batch_no', 'item_id', 'storage_location_id', 'grade_id', 'expiry_date', 'unit_cost', 'qty_on_hand', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('stock_batches')
            ->setDescriptionForEvent(fn(string $e) => "Stock batch '{$this->batch_no}' has been {$e}");
    }

    public function item()
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function storageLocation()
    {
        return $this->belongsTo(StorageLocation::class)->withTrashed();
    }

    public function grade()
    {
        return $this->belongsTo(Grade::class)->withTrashed();
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class, 'uom_id')->withTrashed();
    }

    public function grn()
    {
        return $this->belongsTo(Grn::class)->withTrashed();
    }

    public function grnItem()
    {
        return $this->belongsTo(GrnItem::class);
    }

    public function transactions()
    {
        return $this->hasMany(StockTransaction::class);
    }
}