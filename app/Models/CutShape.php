<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CutShape extends Model
{
    use HasFactory, LogsModelActivity, SoftDeletes;

    protected $fillable = ['code', 'name', 'description', 'status'];

    protected $casts = ['status' => 'boolean'];

    public function cuttingLogs()
    {
        return $this->hasMany(CuttingLog::class);
    }

    public function isInOpenWork(): bool
    {
        return $this->cuttingLogs()->whereNull('ended_at')->exists();
    }

    protected function activityLabel(): string
    {
        return "Cut shape '{$this->code}'";
    }
}
