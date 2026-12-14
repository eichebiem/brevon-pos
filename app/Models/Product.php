<?php

namespace App\Models;

use App\Enums\InventoryTrackingMode;
use App\Enums\ProductType;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use LogicException;

/**
 * Sellable product (FR-016, FR-017). Archived (is_active=false), never
 * deleted, so historical order items keep their link (BR-014, D-086).
 *
 * @property int $id
 * @property int $category_id
 * @property string $sku
 * @property string $name
 * @property string|null $description
 * @property ProductType $product_type
 * @property InventoryTrackingMode $inventory_tracking_mode
 * @property int|null $inventory_item_id
 * @property int|null $pick_count
 * @property string $base_unit
 * @property string|null $image_path
 * @property bool $is_active
 * @property bool $is_available_for_pos
 * @property int|null $created_by
 * @property int|null $updated_by
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    protected $fillable = [
        'category_id', 'sku', 'name', 'description', 'product_type', 'inventory_tracking_mode',
        'inventory_item_id', 'pick_count', 'base_unit', 'image_path', 'is_active', 'is_available_for_pos',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'product_type' => ProductType::class,
            'inventory_tracking_mode' => InventoryTrackingMode::class,
            'pick_count' => 'integer',
            'is_active' => 'boolean',
            'is_available_for_pos' => 'boolean',
        ];
    }

    public function delete(): never
    {
        throw new LogicException('Products cannot be deleted; archive them instead.');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<InventoryItem, $this>
     */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ProductPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    /**
     * Per-location availability rows (D-064).
     *
     * @return BelongsToMany<Branch, $this>
     */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'product_branch')->withPivot('is_available')->withTimestamps();
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    /**
     * Pop-ups sell finished-stock items dispatched from the main branch
     * (D-063) and doughnut boxes, which hold those doughnuts (D-196). A combo
     * with a drink is made to order, so it stays at the main branch.
     */
    public function canBeSoldAtPopUp(): bool
    {
        return self::sellableAtPopUp($this->inventory_tracking_mode, $this->product_type);
    }

    public static function sellableAtPopUp(InventoryTrackingMode $mode, ProductType $type): bool
    {
        return $mode === InventoryTrackingMode::FinishedStock
            || ($mode === InventoryTrackingMode::PickedDoughnuts && $type === ProductType::FinishedGood);
    }

    /**
     * Query form of canBeSoldAtPopUp().
     *
     * @param  Builder<Product>  $query
     */
    public function scopePopUpSellable(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('products.inventory_tracking_mode', InventoryTrackingMode::FinishedStock->value)
            ->orWhere(fn (Builder $q) => $q
                ->where('products.inventory_tracking_mode', InventoryTrackingMode::PickedDoughnuts->value)
                ->where('products.product_type', ProductType::FinishedGood->value)));
    }

    /** D-196: the customer picks this many doughnuts for each one sold (boxes, Better Together). */
    public function takesPicks(): bool
    {
        return $this->inventory_tracking_mode === InventoryTrackingMode::PickedDoughnuts;
    }

    /**
     * Doughnuts a customer may pick for a box or combo: finished goods kept
     * as finished stock, with no sizes (D-196).
     *
     * @param  Builder<Product>  $query
     */
    public function scopePickable(Builder $query): void
    {
        $query->where('products.inventory_tracking_mode', InventoryTrackingMode::FinishedStock->value)
            ->where('products.product_type', ProductType::FinishedGood->value)
            ->whereDoesntHave('variants', fn (Builder $q) => $q->where('is_active', true));
    }
}
