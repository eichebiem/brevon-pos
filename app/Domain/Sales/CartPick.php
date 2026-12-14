<?php

namespace App\Domain\Sales;

/** A doughnut the customer picked for a box or combo line, as sent by the POS (D-196). */
final readonly class CartPick
{
    public function __construct(
        public int $productId,
        public int $quantity,
    ) {}
}
