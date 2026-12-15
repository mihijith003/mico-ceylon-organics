<?php

namespace App\Models;

use App\Models\Concerns\HasStatusTransitions;
use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesOrder extends Model
{
    use HasFactory, LogsModelActivity, SoftDeletes, HasStatusTransitions;

    public const TRANSITIONS = [
        'draft'         => ['submitted', 'cancelled'],
        'submitted'     => ['approved', 'rejected', 'cancelled'],
        'approved'      => ['in_production', 'cancelled'],
        'in_production' => ['completed', 'approved'],
    ];

    public const STATUS_LABELS = [
        'draft'         => ['Draft', 'secondary'],
        'submitted'     => ['Awaiting Approval', 'info'],
        'approved'      => ['Approved', 'primary'],
        'rejected'      => ['Rejected', 'danger'],
        'in_production' => ['In Production', 'warning'],
        'completed'     => ['Completed', 'success'],
        'cancelled'     => ['Cancelled', 'dark'],
    ];

    protected $fillable = [
        'so_number', 'customer_id', 'order_date', 'required_date', 'source', 'status',
        'submitted_at', 'approved_by', 'approved_at', 'rejected_reason', 'notes', 'created_by',
    ];

    protected $casts = [
        'order_date'    => 'date',
        'required_date' => 'date',
        'submitted_at'  => 'datetime',
        'approved_at'   => 'datetime',
    ];

    protected $attributes = ['status' => 'draft'];

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function items()
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    public function productionOrders()
    {
        return $this->hasMany(SalesProductionOrder::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getStatusBadgeAttribute(): string
    {
        [$label, $color] = self::STATUS_LABELS[$this->status] ?? [$this->status, 'secondary'];
        $textDark = $color === 'warning' ? ' text-dark' : '';

        return '<span class="badge badge-' . $color . $textDark . ' px-2 py-1">' . e($label) . '</span>';
    }

    /** Ordered vs produced across all lines (items must be loaded). */
    public function progress(): array
    {
        $ordered  = (float) $this->items->sum('qty_ordered');
        $produced = (float) $this->items->sum('qty_produced');

        return [
            'ordered'  => $ordered,
            'produced' => $produced,
            'percent'  => $ordered > 0 ? (int) min(100, floor($produced / $ordered * 100)) : 0,
        ];
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    protected function activityLabel(): string
    {
        return "Sales order '{$this->so_number}'";
    }
}
