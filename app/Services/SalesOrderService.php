<?php

namespace App\Services;

use App\Models\Item;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Every change to a sales order goes through here, inside a transaction on a locked row. */
class SalesOrderService
{
    /**
     * Create a draft, or replace the header and lines of an existing draft.
     *
     * @param  array<string,mixed>  $header  customer_id, order_date, required_date, notes
     * @param  array<int,array<string,mixed>>  $lines  item_id, qty_ordered, unit_price?, remarks?
     */
    public function save(?SalesOrder $order, array $header, array $lines, User $by, string $source): SalesOrder
    {
        return DB::transaction(function () use ($order, $header, $lines, $by, $source) {
            if ($order) {
                $order = $this->lock($order);
                if (! $order->isEditable()) {
                    throw new RuntimeException("Only draft orders can be edited. {$order->so_number} is {$order->status}.");
                }
                $order->update($header);
                $order->items()->delete();
            } else {
                $order = SalesOrder::create($header + [
                    'so_number'  => CodeGenerator::next('SO'),
                    'source'     => $source,
                    'status'     => 'draft',
                    'created_by' => $by->id,
                ]);
            }

            foreach ($lines as $line) {
                $item = Item::with('uom')->findOrFail($line['item_id']);
                if (! $item->status || ! $item->isProducible()) {
                    throw new RuntimeException("{$item->name} cannot be ordered: it is inactive or not set up for production.");
                }

                $order->items()->create([
                    'item_id'      => $item->id,
                    'uom_id'       => $item->uom_id,
                    'qty_ordered'  => round((float) $line['qty_ordered'], 3),
                    'unit_price'   => isset($line['unit_price']) && $line['unit_price'] !== '' ? $line['unit_price'] : null,
                    'remarks'      => $line['remarks'] ?? null,
                ]);
            }

            if ($order->wasRecentlyCreated === false) {
                activity('sales_orders')->performedOn($order)->log("Lines of '{$order->so_number}' have been replaced");
            }

            return $order;
        });
    }

    public function submit(SalesOrder $order): SalesOrder
    {
        return DB::transaction(function () use ($order) {
            $order = $this->lock($order);
            if (! $order->items()->exists()) {
                throw new RuntimeException('Add at least one line before submitting.');
            }
            $this->move($order, 'submitted', 'submitted', ['submitted_at' => now()]);

            return $order;
        });
    }

    public function approve(SalesOrder $order, User $by): SalesOrder
    {
        return DB::transaction(function () use ($order, $by) {
            $order = $this->lock($order);
            $this->move($order, 'approved', 'approved', ['approved_by' => $by->id, 'approved_at' => now(), 'rejected_reason' => null]);

            return $order;
        });
    }

    public function reject(SalesOrder $order, string $reason): SalesOrder
    {
        return DB::transaction(function () use ($order, $reason) {
            $order = $this->lock($order);
            $this->move($order, 'rejected', 'rejected', ['rejected_reason' => $reason]);

            return $order;
        });
    }

    /** @param bool $beforeApprovalOnly customers may cancel only while the order is still theirs */
    public function cancel(SalesOrder $order, bool $beforeApprovalOnly = false): SalesOrder
    {
        return DB::transaction(function () use ($order, $beforeApprovalOnly) {
            $order = $this->lock($order);
            if ($beforeApprovalOnly && ! in_array($order->status, ['draft', 'submitted'], true)) {
                throw new RuntimeException("{$order->so_number} is {$order->status} and can only be cancelled by the factory.");
            }
            $this->move($order, 'cancelled', 'cancelled');

            return $order;
        });
    }

    private function lock(SalesOrder $order): SalesOrder
    {
        return SalesOrder::lockForUpdate()->findOrFail($order->id);
    }

    private function move(SalesOrder $order, string $to, string $verb, array $attributes = []): void
    {
        if (! $order->canTransitionTo($to)) {
            throw new RuntimeException("{$order->so_number} is {$order->status} and cannot be {$verb}.");
        }

        $order->transitionTo($to, $attributes);
    }
}
