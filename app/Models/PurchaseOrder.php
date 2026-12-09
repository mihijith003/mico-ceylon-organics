<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class PurchaseOrder extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    public const STATUS_LABELS = [
        'draft'              => ['Draft', 'secondary'],
        'issued'             => ['Issued', 'info'],
        'partially_received' => ['Partially Received', 'warning'],
        'received'           => ['Received', 'success'],
        'cancelled'          => ['Cancelled', 'danger'],
    ];

    protected $fillable = [
        'po_number', 'supplier_id', 'order_date', 'expected_delivery_date',
        'created_by', 'subtotal', 'tax_amount', 'discount_amount', 'grand_total',
        'status', 'terms_conditions', 'notes',
    ];

    protected $casts = [
        'order_date'             => 'date',
        'expected_delivery_date' => 'date',
        'subtotal'               => 'decimal:2',
        'tax_amount'             => 'decimal:2',
        'discount_amount'        => 'decimal:2',
        'grand_total'            => 'decimal:2',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['po_number', 'supplier_id', 'order_date', 'expected_delivery_date', 'discount_amount', 'grand_total', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('purchase_orders')
            ->setDescriptionForEvent(fn(string $e) => "Purchase Order '{$this->po_number}' has been {$e}");
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function grns()
    {
        return $this->hasMany(Grn::class);
    }

    public function scopeStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    public function canBeIssued(): bool
    {
        return $this->status === 'draft';
    }

    public function totalQtyReceived(): float
    {
        return (float) $this->items()->sum('qty_received');
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, ['draft', 'issued'], true) && $this->totalQtyReceived() == 0.0;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status][0] ?? $this->status;
    }

    public function getStatusBadgeAttribute(): string
    {
        [$label, $color] = self::STATUS_LABELS[$this->status] ?? [$this->status, 'secondary'];
        return '<span class="badge badge-' . $color . ' px-2 py-1">' . e($label) . '</span>';
    }
}