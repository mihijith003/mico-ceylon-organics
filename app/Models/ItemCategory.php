<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class ItemCategory extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    protected $fillable = ['code', 'name', 'description', 'status'];

    protected $casts = ['status' => 'boolean'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['code', 'name', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('item_categories')
            ->setDescriptionForEvent(fn(string $e) => "Item category '{$this->name}' has been {$e}");
    }

    public function items()
    {
        return $this->hasMany(Item::class, 'item_category_id');
    }
}
