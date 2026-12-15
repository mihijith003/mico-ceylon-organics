<?php

namespace App\Services;

use RuntimeException;

/** A dryer load is above the dryer's capacity. Not a block: the operator can confirm and load anyway. */
class CapacityWarning extends RuntimeException
{
    public function __construct(public readonly float $capacity, public readonly float $requested, string $dryer)
    {
        parent::__construct(sprintf(
            '%s holds %s kg, but %s kg is being loaded. Load it anyway?',
            $dryer, number_format($capacity, 3), number_format($requested, 3)
        ));
    }
}
