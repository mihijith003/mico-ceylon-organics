<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class VehicleInspection extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    public const RESULT_LABELS = [
        'passed'      => ['Accepted', 'success'],
        'conditional' => ['Accepted with Remarks', 'warning'],
        'rejected'    => ['Rejected', 'danger'],
    ];

    protected $fillable = [
        'inspection_number', 'vehicle_number', 'driver_name', 'driver_contact',
        'inspection_date', 'supplier_id', 'purchase_order_id', 'grn_id',
        'overall_result', 'general_remarks', 'inspected_by',
    ];

    protected $casts = [
        'inspection_date' => 'date',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['inspection_number', 'vehicle_number', 'inspection_date', 'overall_result', 'grn_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('vehicle_inspections')
            ->setDescriptionForEvent(fn(string $e) => "Vehicle Inspection '{$this->inspection_number}' has been {$e}");
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class)->withTrashed();
    }

    public function grn()
    {
        return $this->belongsTo(Grn::class)->withTrashed();
    }

    public function inspector()
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function results()
    {
        return $this->hasMany(VehicleInspectionResult::class);
    }

    public function yesCount(): int
    {
        return $this->results->where('is_compliant', true)->count();
    }

    public function noCount(): int
    {
        return $this->results->where('is_compliant', false)->count();
    }

    public function isApprovedForGrn(): bool
    {
        return in_array($this->overall_result, ['passed', 'conditional'], true);
    }

    public function getResultBadgeAttribute(): string
    {
        [$label, $color] = self::RESULT_LABELS[$this->overall_result] ?? [$this->overall_result, 'secondary'];
        $textDark = $color === 'warning' ? ' text-dark' : '';
        return '<span class="badge badge-' . $color . $textDark . ' px-2 py-1">' . e($label) . '</span>';
    }
}
