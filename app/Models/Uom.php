<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Uom extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    protected $table = 'units_of_measure';

    protected $fillable = ['code', 'name', 'status'];

    protected $casts = ['status' => 'boolean'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['code', 'name', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('uom')
            ->setDescriptionForEvent(fn(string $e) => "UOM '{$this->code}' has been {$e}");
    }

    public function items()
    {
        return $this->hasMany(Item::class, 'uom_id');
    }
}
