<?php

namespace App\Models;

use App\Models\Concerns\HasStatusTransitions;
use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SalesProductionOrder extends Model
{
    use HasFactory, LogsModelActivity, HasStatusTransitions;

    public const STATUS_LABELS = [
        'planned'     => ['Planned', 'secondary'],
        'in_progress' => ['In Progress', 'warning'],
        'completed'   => ['Completed', 'success'],
        'cancelled'   => ['Cancelled', 'dark'],
    ];

    public const TRANSITIONS = [
        'planned'     => ['in_progress', 'cancelled'],
        'in_progress' => ['completed', 'cancelled'],
    ];

    protected $fillable = [
        'prd_number', 'sales_order_id', 'sales_order_item_id', 'item_id', 'raw_item_id',
        'qty_target', 'yield_ratio', 'raw_qty_required', 'qty_completed', 'status', 'target_date',
        'notes', 'close_reason', 'closed_by', 'closed_at', 'cancel_reason', 'created_by',
    ];

    protected $casts = [
        'qty_target'       => 'decimal:3',
        'yield_ratio'      => 'decimal:3',
        'raw_qty_required' => 'decimal:3',
        'qty_completed'    => 'decimal:3',
        'target_date'      => 'date',
        'closed_at'        => 'datetime',
    ];

    protected $attributes = ['status' => 'planned'];

    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class)->withTrashed();
    }

    public function salesOrderItem()
    {
        return $this->belongsTo(SalesOrderItem::class);
    }

    public function item()
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function rawItem()
    {
        return $this->belongsTo(Item::class, 'raw_item_id')->withTrashed();
    }

    public function batches()
    {
        return $this->hasMany(ProductionBatch::class);
    }

    protected function activityLabel(): string
    {
        return "Production order '{$this->prd_number}'";
    }
}
