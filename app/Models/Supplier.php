<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Supplier extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    protected $fillable = [
        'supplier_code', 'name', 'contact_person', 'email',
        'phone', 'mobile', 'address', 'city', 'tax_number',
        'payment_terms', 'status', 'notes',
    ];

    protected $casts = ['status' => 'boolean'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['supplier_code', 'name', 'contact_person', 'email', 'phone', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('suppliers')
            ->setDescriptionForEvent(fn(string $e) => "Supplier '{$this->name}' has been {$e}");
    }

    public function supplierItems()
    {
        return $this->hasMany(SupplierItem::class);
    }

    public function items()
    {
        return $this->belongsToMany(Item::class, 'supplier_items')
            ->withPivot(['last_price', 'lead_time_days', 'notes'])
            ->withTimestamps();
    }

    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }
}

