<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A doughnut the customer picked for a box or combo line (D-196). The name
 * is a snapshot, so a renamed doughnut never changes an old order; the
 * stock item is the one the sale took the doughnut from.
 *
 * @property int $id
 * @property int $order_item_id
 * @property int|null $product_id
 * @property int|null $inventory_item_id
 * @property string $product_name_snapshot
 * @property string $quantity
 */
class OrderItemPick extends Model
{
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Picked doughnuts are never changed.'));
        static::deleting(fn () => throw new LogicException('Picked doughnuts are never deleted.'));
    }

    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
