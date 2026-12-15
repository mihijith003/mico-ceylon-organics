<?php

namespace App\Policies;

use App\Models\SalesOrder;
use App\Models\User;

/**
 * Who may touch which order. Status rules (draft only, etc.) live in
 * SalesOrderService, so a wrong status gives a clear message, not a 403.
 */
class SalesOrderPolicy
{
    public function view(User $user, SalesOrder $order): bool
    {
        return $user->hasRole('Admin') || $this->ownsOrder($user, $order);
    }

    /** Edit, submit and cancel. Customers only touch orders they placed in the portal. */
    public function manage(User $user, SalesOrder $order): bool
    {
        return $user->hasRole('Admin')
            || ($this->ownsOrder($user, $order) && $order->source === 'customer_portal');
    }

    public function review(User $user, SalesOrder $order): bool
    {
        return $user->hasRole('Admin');
    }

    private function ownsOrder(User $user, SalesOrder $order): bool
    {
        return $user->hasRole('Customer')
            && $user->customer_id !== null
            && (int) $user->customer_id === (int) $order->customer_id;
    }
}
