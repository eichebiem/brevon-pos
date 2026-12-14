<?php

namespace App\Enums;

/** How a sale affects stock (D-046). */
enum InventoryTrackingMode: string
{
    case FinishedStock = 'finished_stock';
    /** D-196: a box or combo; the doughnuts the customer picks leave stock. */
    case PickedDoughnuts = 'picked_doughnuts';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::FinishedStock => 'Deduct finished stock at sale',
            self::PickedDoughnuts => 'Customer picks doughnuts (box or combo)',
            self::None => 'No stock tracking',
        };
    }
}
