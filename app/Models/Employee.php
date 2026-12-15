<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use HasFactory, LogsModelActivity, SoftDeletes;

    public const DESIGNATIONS = [
        'peeler'           => 'Peeler',
        'cutter'           => 'Cutter',
        'machine_operator' => 'Machine Operator',
        'supervisor'       => 'Supervisor',
        'other'            => 'Other',
    ];

    protected $fillable = ['employee_code', 'name', 'designation', 'phone', 'status', 'user_id'];

    protected $casts = ['status' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isInOpenWork(): bool
    {
        return CuttingLog::whereNull('ended_at')
                ->where(fn ($q) => $q->where('cutter_employee_id', $this->id)->orWhere('peeler_employee_id', $this->id))
                ->exists()
            || DryingRun::where('status', 'running')->where('loaded_by_employee_id', $this->id)->exists();
    }

    protected function activityLabel(): string
    {
        return "Employee '{$this->employee_code}'";
    }
}
