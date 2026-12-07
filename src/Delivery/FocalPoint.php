<?php

declare(strict_types=1);

namespace Coho\Delivery;

/** Where a crop centres, as fractions of the width and height. */
final class FocalPoint
{
    public function __construct(
        public readonly float $x,
        public readonly float $y,
    )
    {
    }
}
