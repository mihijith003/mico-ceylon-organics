<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class VehicleInspectionChecklistItem extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    protected $fillable = ['sort_order', 'name', 'description', 'is_critical', 'status'];

    protected $casts = [
        'is_critical' => 'boolean',
        'status'      => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['sort_order', 'name', 'is_critical', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('vehicle_inspection_checklist_items')
            ->setDescriptionForEvent(fn(string $e) => "Checklist item '{$this->name}' has been {$e}");
    }

    public function scopeActive($query)
    {
        return $query->where('status', true)->orderBy('sort_order')->orderBy('id');
    }

    public function results()
    {
        return $this->hasMany(VehicleInspectionResult::class, 'checklist_item_id');
    }
}
