<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductionBatchRawIssue extends Model
{
    use HasFactory, LogsModelActivity;

    protected $fillable = ['production_batch_id', 'stock_batch_id', 'qty', 'unit_cost', 'issued_by'];

    protected $casts = ['qty' => 'decimal:3', 'unit_cost' => 'decimal:4'];

    public function productionBatch()
    {
        return $this->belongsTo(ProductionBatch::class);
    }

    public function stockBatch()
    {
        return $this->belongsTo(StockBatch::class)->withTrashed();
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    protected function activityLabel(): string
    {
        return "Raw issue #{$this->id}";
    }
}
