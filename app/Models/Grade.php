<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Grade extends Model
{
    use HasFactory, LogsModelActivity, SoftDeletes;

    protected $fillable = ['code', 'name', 'description', 'sort_order', 'is_sellable', 'is_reject', 'status'];

    protected $casts = [
        'sort_order'  => 'integer',
        'is_sellable' => 'boolean',
        'is_reject'   => 'boolean',
        'status'      => 'boolean',
    ];

    public function gradingLines()
    {
        return $this->hasMany(BatchGradingLine::class);
    }

    public function stockBatches()
    {
        return $this->hasMany(StockBatch::class);
    }

    public function salesOrderItems()
    {
        return $this->hasMany(SalesOrderItem::class, 'required_grade_id');
    }

    /** Active grades that become stock, best first. */
    public function scopeSellable($query)
    {
        return $query->where('status', true)->where('is_sellable', true)->orderBy('sort_order')->orderBy('code');
    }

    /** Ever used on a grading, stock batch or order line: its code and type are then fixed. */
    public function isReferenced(): bool
    {
        return $this->gradingLines()->exists()
            || $this->stockBatches()->exists()
            || $this->salesOrderItems()->exists();
    }

    /** Used by work still open (a draft grading or an order line that is not finished): it cannot be deactivated. */
    public function isInOpenWork(): bool
    {
        return $this->gradingLines()->whereHas('grading', fn ($g) => $g->where('status', 'draft'))->exists()
            || $this->salesOrderItems()->whereHas('salesOrder', fn ($o) => $o->whereIn('status', ['draft', 'submitted', 'approved', 'in_production']))->exists();
    }

    public function typeLabel(): string
    {
        return $this->is_reject ? 'Reject' : 'Sellable';
    }

    protected function activityLabel(): string
    {
        return "Grade '{$this->code}'";
    }
}
