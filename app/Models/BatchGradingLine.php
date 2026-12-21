<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BatchGradingLine extends Model
{
    use HasFactory, LogsModelActivity;

    protected $fillable = ['batch_grading_id', 'grade_id', 'qty', 'remarks', 'stock_batch_id'];

    protected $casts = ['qty' => 'decimal:3'];

    public function grading()
    {
        return $this->belongsTo(BatchGrading::class, 'batch_grading_id');
    }

    public function grade()
    {
        return $this->belongsTo(Grade::class)->withTrashed();
    }

    public function stockBatch()
    {
        return $this->belongsTo(StockBatch::class)->withTrashed();
    }

    protected function activityLabel(): string
    {
        return "Grading line #{$this->id}";
    }
}
