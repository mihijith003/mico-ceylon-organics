<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class ProductionOrder extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    public const STATUS_LABELS = [
        'draft'     => ['Draft', 'secondary'],
        'completed' => ['Completed', 'success'],
        'cancelled' => ['Cancelled', 'danger'],
    ];

    public const PROCESS_LABELS = [
        'dehydrated' => ['Dehydrated', 'warning'],
        'bottled'    => ['Bottled', 'info'],
    ];

    protected $fillable = [
        'production_number', 'order_reference', 'customer_id', 'process_type', 'production_date',
        'finished_item_id', 'finished_uom_id', 'target_storage_location_id',
        'finished_qty_produced', 'finished_stock_batch_id',
        'total_gross_fruit_qty', 'total_rotten_qty', 'total_ripe_qty',
        'total_peel_qty', 'total_flesh_qty', 'total_seed_waste_qty',
        'raw_fruit_cost', 'packaging_cost', 'labor_cost', 'utility_energy_cost', 'other_overhead_cost',
        'total_production_cost', 'effective_flesh_unit_cost', 'finished_unit_cost',
        'status', 'notes', 'created_by',
    ];

    protected $casts = [
        'production_date'           => 'date',
        'finished_qty_produced'     => 'decimal:3',
        'total_gross_fruit_qty'     => 'decimal:3',
        'total_rotten_qty'          => 'decimal:3',
        'total_ripe_qty'            => 'decimal:3',
        'total_peel_qty'            => 'decimal:3',
        'total_flesh_qty'           => 'decimal:3',
        'total_seed_waste_qty'      => 'decimal:3',
        'raw_fruit_cost'            => 'decimal:2',
        'packaging_cost'            => 'decimal:2',
        'labor_cost'                => 'decimal:2',
        'utility_energy_cost'       => 'decimal:2',
        'other_overhead_cost'       => 'decimal:2',
        'total_production_cost'     => 'decimal:2',
        'effective_flesh_unit_cost' => 'decimal:4',
        'finished_unit_cost'        => 'decimal:4',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['production_number', 'process_type', 'production_date', 'finished_item_id', 'finished_qty_produced', 'total_production_cost', 'finished_unit_cost', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('production_orders')
            ->setDescriptionForEvent(fn(string $e) => "Production Order '{$this->production_number}' has been {$e}");
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function finishedItem()
    {
        return $this->belongsTo(Item::class, 'finished_item_id')->withTrashed();
    }

    public function finishedUom()
    {
        return $this->belongsTo(Uom::class, 'finished_uom_id')->withTrashed();
    }

    public function targetStorageLocation()
    {
        return $this->belongsTo(StorageLocation::class, 'target_storage_location_id')->withTrashed();
    }

    public function finishedStockBatch()
    {
        return $this->belongsTo(StockBatch::class, 'finished_stock_batch_id')->withTrashed();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fruitConsumptions()
    {
        return $this->hasMany(ProductionFruitConsumption::class);
    }

    public function packagingConsumptions()
    {
        return $this->hasMany(ProductionPackagingConsumption::class);
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    public function canBeCompleted(): bool
    {
        return $this->status === 'draft' && $this->fruitConsumptions()->count() > 0;
    }

    public function canBeCancelled(): bool
    {
        return $this->status === 'draft';
    }

    public function getStatusBadgeAttribute(): string
    {
        [$label, $color] = self::STATUS_LABELS[$this->status] ?? [$this->status, 'secondary'];
        return '<span class="badge badge-' . $color . ' px-2 py-1">' . e($label) . '</span>';
    }

    public function getProcessBadgeAttribute(): string
    {
        [$label, $color] = self::PROCESS_LABELS[$this->process_type] ?? [$this->process_type, 'secondary'];
        $textDark = $color === 'warning' ? ' text-dark' : '';
        return '<span class="badge badge-' . $color . $textDark . ' px-2 py-1">' . e($label) . '</span>';
    }
}
