<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Immutable, append-only stock ledger. Rows can be created but never
 * updated or deleted (no SoftDeletes by design).
 */
class StockTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_id', 'stock_batch_id', 'storage_location_id', 'transaction_type',
        'reference_type', 'reference_id', 'reference_number',
        'qty_in', 'qty_out', 'balance_qty_after', 'unit_cost', 'notes', 'created_by',
    ];

    protected $casts = [
        'qty_in'            => 'decimal:3',
        'qty_out'           => 'decimal:3',
        'balance_qty_after' => 'decimal:3',
        'unit_cost'         => 'decimal:4',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Stock transactions are immutable and cannot be updated.');
        });
        static::deleting(function () {
            throw new LogicException('Stock transactions are immutable and cannot be deleted.');
        });
    }

    public function item()
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function stockBatch()
    {
        return $this->belongsTo(StockBatch::class)->withTrashed();
    }

    public function storageLocation()
    {
        return $this->belongsTo(StorageLocation::class)->withTrashed();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}