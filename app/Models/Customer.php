<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Customer extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    protected $fillable = [
        'customer_code', 'name', 'customer_type', 'contact_person',
        'email', 'phone', 'mobile', 'billing_address', 'delivery_address',
        'city', 'tax_number', 'credit_terms', 'credit_limit', 'status', 'notes',
    ];

    protected $casts = [
        'status'       => 'boolean',
        'credit_limit' => 'decimal:2',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['customer_code', 'name', 'customer_type', 'email', 'phone', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('customers')
            ->setDescriptionForEvent(fn(string $e) => "Customer '{$this->name}' has been {$e}");
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }
}
