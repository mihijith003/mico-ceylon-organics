<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Grn extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    protected $fillable = [
        'grn_number', 'purchase_order_id', 'received_date', 'received_by',
        'storage_location_id', 'vehicle_inspection_id', 'notes', 'status',
    ];

    protected $casts = ['received_date' => 'date'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['grn_number', 'purchase_order_id', 'received_date', 'storage_location_id', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('grns')
            ->setDescriptionForEvent(fn(string $e) => "GRN '{$this->grn_number}' has been {$e}");
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class)->withTrashed();
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function storageLocation()
    {
        return $this->belongsTo(StorageLocation::class)->withTrashed();
    }

    public function items()
    {
        return $this->hasMany(GrnItem::class);
    }

    public function vehicleInspection()
    {
        return $this->belongsTo(VehicleInspection::class)->withTrashed();
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    public function canBeCompleted(): bool
    {
        return $this->status === 'draft' && $this->items()->count() > 0;
    }

    public function getStatusBadgeAttribute(): string
    {
        return $this->status === 'completed'
            ? '<span class="badge badge-success px-2 py-1">Completed</span>'
            : '<span class="badge badge-secondary px-2 py-1">Draft</span>';
    }
}