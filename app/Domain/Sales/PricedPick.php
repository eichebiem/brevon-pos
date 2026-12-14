<?php

namespace App\Domain\Sales;

use App\Domain\Shared\Quantity;
use App\Models\Product;

/** A picked doughnut checked against the catalog: sellable here and kept as finished stock (D-196). */
final readonly class PricedPick
{
    public function __construct(
        public Product $product,
        public Quantity $quantity,
    ) {}
}
