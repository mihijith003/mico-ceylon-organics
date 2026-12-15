<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Dryer extends Model
{
    use HasFactory, LogsModelActivity, SoftDeletes;

    protected $fillable = ['dryer_code', 'name', 'capacity_kg', 'min_temp_c', 'max_temp_c', 'status', 'is_active'];

    protected $casts = [
        'capacity_kg' => 'decimal:3',
        'min_temp_c'  => 'decimal:1',
        'max_temp_c'  => 'decimal:1',
        'is_active'   => 'boolean',
    ];

    protected $attributes = ['status' => 'available', 'is_active' => true];

    public function dryingRuns()
    {
        return $this->hasMany(DryingRun::class);
    }

    public function openRun()
    {
        return $this->hasOne(DryingRun::class)->where('status', 'running');
    }

    protected function activityLabel(): string
    {
        return "Dryer '{$this->dryer_code}'";
    }
}
