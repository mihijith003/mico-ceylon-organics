<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class DailyFruitBatch extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    public const STATUS_LABELS = [
        'open'          => ['Open', 'success'],
        'in_processing' => ['In Processing', 'warning'],
        'exhausted'     => ['Exhausted', 'secondary'],
    ];

    protected $fillable = [
        'batch_code', 'batch_label', 'intake_date', 'item_id', 'uom_id',
        'total_received_qty', 'qty_remaining', 'total_raw_cost', 'weighted_unit_cost',
        'status', 'notes', 'created_by',
    ];

    protected $casts = [
        'intake_date'        => 'date',
        'total_received_qty' => 'decimal:3',
        'qty_remaining'      => 'decimal:3',
        'total_raw_cost'     => 'decimal:2',
        'weighted_unit_cost' => 'decimal:4',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['batch_code', 'batch_label', 'intake_date', 'total_received_qty', 'qty_remaining', 'total_raw_cost', 'weighted_unit_cost', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('daily_fruit_batches')
            ->setDescriptionForEvent(fn(string $e) => "Daily Fruit Batch '{$this->batch_code}' has been {$e}");
    }

    public function item()
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class, 'uom_id')->withTrashed();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sources()
    {
        return $this->hasMany(DailyFruitBatchSource::class);
    }

    public function consumptions()
    {
        return $this->hasMany(ProductionFruitConsumption::class);
    }

    public function getStatusBadgeAttribute(): string
    {
        [$label, $color] = self::STATUS_LABELS[$this->status] ?? [$this->status, 'secondary'];
        $textDark = $color === 'warning' ? ' text-dark' : '';
        return '<span class="badge badge-' . $color . $textDark . ' px-2 py-1">' . e($label) . '</span>';
    }
}
