<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VehicleInspectionResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'vehicle_inspection_id', 'checklist_item_id', 'is_compliant', 'comments',
    ];

    protected $casts = [
        'is_compliant' => 'boolean',
    ];

    public function inspection()
    {
        return $this->belongsTo(VehicleInspection::class, 'vehicle_inspection_id')->withTrashed();
    }

    public function checklistItem()
    {
        return $this->belongsTo(VehicleInspectionChecklistItem::class, 'checklist_item_id')->withTrashed();
    }
}
