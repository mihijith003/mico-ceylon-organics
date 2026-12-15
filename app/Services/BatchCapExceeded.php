<?php

namespace App\Services;

use RuntimeException;

/** A new batch would push a production order past its target; an override reason can allow it. */
class BatchCapExceeded extends RuntimeException
{
    public function __construct(public readonly float $remaining, public readonly float $requested)
    {
        parent::__construct(sprintf(
            'Only %s kg is left to plan on this production order, but this batch is %s kg. Give an override reason to allow it.',
            number_format($remaining, 3),
            number_format($requested, 3)
        ));
    }
}
