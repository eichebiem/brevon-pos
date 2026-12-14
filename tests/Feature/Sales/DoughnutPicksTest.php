<?php

namespace Tests\Feature\Sales;

use App\Domain\Access\PermissionCatalog;
use App\Domain\Locations\LocationService;
use App\Domain\Printing\EscPosReceipt;
use App\Domain\Refunds\RefundApproval;
use App\Domain\Sales\OrderReceipt;
use App\Domain\Shared\Money;
use App\Enums\InventoryTrackingMode;
use App\Enums\ProductType;
use App\Models\Branch;
use App\Models\Discount;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemPick;
use App\Models\Product;
use App\Models\Refund;
use App\Models\User;
use Database\Seeders\DiscountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithCheckout;
use Tests\TestCase;

/** D-196: boxes and Better Together record the doughnuts the customer picks, and those leave stock. */
class DoughnutPicksTest extends TestCase
{
    use InteractsWithCheckout;
    use RefreshDatabase;

    private Product $choco;

    private Product $kitkat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCheckout();
        $this->choco = $this->doughnut('44.00', '10');
        $this->kitkat = $this->doughnut('49.00', '10', name: 'Kitkat Doughnut');
    }

    private function box(int $picks = 6, string $price = '279.00', ProductType $type = ProductType::FinishedGood, string $name = 'Assorted Half Dozen', ?Branch $location = null): Product
    {
        $product = Product::factory()->create([
            'name' => $name,
            'product_type' => $type,
            'inventory_tracking_mode' => InventoryTrackingMode::PickedDoughnuts,
            'inventory_item_id' => null,
            'pick_count' => $picks,
        ]);
        $this->sellAt($product, $location ?? $this->mainLocation(), $price);

        return $product;
    }

    /** @param list<array{0: Product, 1: int}> $picks */
    private function line(Product $box, array $picks): array
    {
        return ['product_id' => $box->id, 'quantity' => 1, 'picks' => array_map(fn (array $p) => ['product_id' => $p[0]->id, 'quantity' => $p[1]], $picks)];
    }

    private function stock(Product $doughnut, ?Branch $location = null): string
    {
        /** @var InventoryItem $item */
        $item = $doughnut->inventoryItem;

        return $this->onHand($location ?? $this->mainLocation(), $item);
    }

    public function test_a_box_records_the_picked_doughnuts_and_takes_them_from_stock(): void
    {
        $box = $this->box();
        $cashier = $this->cashierOnShift();

        $this->actingAs($cashier)->postJson('/pos/quote', ['items' => [$this->line($box, [[$this->choco, 4], [$this->kitkat, 2]])]])
            ->assertOk()
            ->assertJsonPath('grand_total', '279.00')
            ->assertJsonPath('lines.0.picks.0.name', 'Choco Custard')
            ->assertJsonPath('lines.0.picks.1.quantity', '2.000');

        $this->checkout($cashier, $this->payload([
            $this->line($box, [[$this->choco, 4], [$this->kitkat, 2]]),
            ['product_id' => $this->choco->id, 'quantity' => 1],
        ], extra: ['expected_total' => '323.00']))->assertSessionHasNoErrors()->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame('323.00', $order->grand_total, 'any doughnut, same box price');
        $this->assertSame('5.000', $this->stock($this->choco), '10 − 4 in the box − 1 single');
        $this->assertSame('8.000', $this->stock($this->kitkat));
        $item = OrderItem::query()->where('product_id', $box->id)->sole();
        $this->assertSame([['Choco Custard', '4.000'], ['Kitkat Doughnut', '2.000']], $item->picks->map(fn (OrderItemPick $p) => [$p->product_name_snapshot, $p->quantity])->all());

        // The receipt (browser and printer) lists what is in the box.
        $receipt = app(OrderReceipt::class)->for($order);
        $this->assertSame([['name' => 'Choco Custard', 'quantity' => '4.000'], ['name' => 'Kitkat Doughnut', 'quantity' => '2.000']], $receipt['items'][0]['picks']);
        $this->assertStringContainsString('  4 Choco Custard', app(EscPosReceipt::class)->render($receipt));
    }

    public function test_the_box_needs_exactly_its_number_of_doughnuts_one_box_a_line(): void
    {
        $box = $this->box();
        $cashier = $this->cashierOnShift();
        $quote = fn (array $line) => $this->actingAs($cashier)->postJson('/pos/quote', ['items' => [$line]]);

        $quote($this->line($box, [[$this->choco, 5]]))->assertJsonValidationErrors(['items.0' => 'Pick 6 doughnuts for Assorted Half Dozen (5 picked).']);
        $quote($this->line($box, [[$this->choco, 7]]))->assertJsonValidationErrors(['items.0' => '(7 picked)']);
        $quote(['product_id' => $box->id, 'quantity' => 1])->assertJsonValidationErrors(['items.0' => '(0 picked)']);
        $quote([...$this->line($box, [[$this->choco, 6]]), 'quantity' => 2])->assertJsonValidationErrors(['items.0' => 'on its own line']);
        $quote(['product_id' => $this->choco->id, 'quantity' => 1, 'picks' => [['product_id' => $this->kitkat->id, 'quantity' => 1]]])
            ->assertJsonValidationErrors(['items.0' => 'does not take picked doughnuts']);

        // Only doughnuts sold here can go in: not a drink, not another box, not one from elsewhere.
        $latte = $this->coffee()['product'];
        $quote($this->line($box, [[$this->choco, 5], [$latte, 1]]))->assertJsonValidationErrors(['items.0' => 'is not sold here']);
        $quote($this->line($box, [[$this->choco, 5], [$box, 1]]))->assertJsonValidationErrors(['items.0' => 'is not sold here']);
        $elsewhere = Product::factory()->finishedStock()->create(['name' => 'Elsewhere']);
        $quote($this->line($box, [[$this->choco, 5], [$elsewhere, 1]]))->assertJsonValidationErrors(['items.0' => 'is not sold here']);
    }

    public function test_not_enough_picked_doughnuts_stops_the_sale(): void
    {
        $dozen = $this->box(12, '549.00', name: 'Assorted Dozen');
        $cashier = $this->cashierOnShift();

        $this->checkout($cashier, $this->payload([$this->line($dozen, [[$this->choco, 11], [$this->kitkat, 1]])]))
            ->assertSessionHasErrors(['items' => "Not enough {$this->choco->inventoryItem?->name} in stock: 10 left, 11 in this order."]);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame('10.000', $this->stock($this->choco));
    }

    public function test_better_together_takes_any_one_doughnut_and_stays_at_the_main_branch(): void
    {
        $combo = $this->box(1, '99.00', ProductType::MadeToOrder, 'Better Together (Classic Lemonade 16oz + Doughnut)');
        $cashier = $this->cashierOnShift();

        $this->checkout($cashier, $this->payload([$this->line($combo, [[$this->kitkat, 1]])], extra: ['expected_total' => '99.00']))
            ->assertSessionHasNoErrors();
        $this->assertSame('9.000', $this->stock($this->kitkat), 'a premium doughnut is fine');

        // Pop-ups sell boxes but not the combo (it has a drink).
        $popUp = Branch::factory()->popUp()->create(['code' => 'POP-SMX1']);
        $this->assertFalse($combo->canBeSoldAtPopUp());
        $this->assertTrue($this->box(6, name: 'Box B')->canBeSoldAtPopUp());
        $this->actingAs($this->owner)->put("/admin/products/{$combo->id}", [
            ...$this->productForm($combo), 'location_ids' => [$this->mainLocation()->id, $popUp->id],
        ])->assertSessionHasErrors('location_ids');
    }

    public function test_pop_ups_sell_boxes_from_their_own_doughnuts(): void
    {
        $popUp = Branch::factory()->popUp()->create(['code' => 'POP-SMX1']);
        $box = $this->box(6, '279.00');
        $combo = $this->box(1, '99.00', ProductType::MadeToOrder, 'Better Together');

        // Copying the main branch's menu brings the box (and the doughnuts), not the combo.
        $this->choco->locations()->syncWithoutDetaching([$popUp->id => ['is_available' => true]]);
        app(LocationService::class)->copyAvailabilityFromMain($popUp);
        $this->assertTrue($box->locations()->whereKey($popUp->id)->exists());
        $this->assertFalse($combo->locations()->whereKey($popUp->id)->exists());

        /** @var InventoryItem $item */
        $item = $this->choco->inventoryItem;
        $this->postStock($this->owner, $popUp, $item, '8');
        $cashier = $this->cashierOnShift($popUp);

        $this->actingAs($cashier)->get('/pos')->assertInertia(fn ($page) => $page
            ->where('catalog.products', fn ($products) => collect($products)->contains(fn ($p) => $p['id'] === $box->id && $p['pick_count'] === 6)
                && ! collect($products)->contains(fn ($p) => $p['id'] === $combo->id)));

        $this->checkout($cashier, $this->payload([$this->line($box, [[$this->choco, 6]])]))->assertSessionHasNoErrors();
        $this->assertSame('2.000', $this->stock($this->choco, $popUp));
        $this->assertSame('10.000', $this->stock($this->choco), 'the main branch keeps its stock');
    }

    public function test_refunding_a_box_returns_its_doughnuts_when_ticked(): void
    {
        $box = $this->box();
        $cashier = $this->cashierOnShift();
        $manager = $this->staff(PermissionCatalog::MANAGER, null, ['username' => 'mgr', 'password' => 'secret-pass']);
        $this->checkout($cashier, $this->payload([$this->line($box, [[$this->choco, 4], [$this->kitkat, 2]])]))->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        $item = OrderItem::query()->sole();

        // The refund dialog says what is in each box, so the cashier picks the right one.
        $this->actingAs($cashier)->get("/pos/orders/{$order->id}")->assertInertia(fn ($page) => $page
            ->where('workflow.refund.lines.0.picks', [['name' => 'Choco Custard', 'quantity' => '4.000'], ['name' => 'Kitkat Doughnut', 'quantity' => '2.000']]));

        $refund = fn (string $quantity) => $this->actingAs($cashier)->post("/orders/{$order->id}/refunds", [
            'lines' => [['order_item_id' => $item->id, 'quantity' => $quantity, 'return_to_stock' => true]],
            'reason' => 'Customer changed their mind',
            'seen_refunded' => '0.00',
            'approver_username' => $manager->username,
            'approver_password' => 'secret-pass',
        ]);

        $refund('0.5')->assertSessionHasErrors(["lines.{$item->id}" => 'Assorted Half Dozen is refunded whole, with all its doughnuts.']);
        $refund('1')->assertSessionHasNoErrors();

        $this->assertSame('279.00', Refund::query()->sole()->amount);
        $this->assertSame('10.000', $this->stock($this->choco));
        $this->assertSame('10.000', $this->stock($this->kitkat));
    }

    public function test_product_form_sets_the_pick_count(): void
    {
        $category = $this->choco->category;
        $form = [
            'category_id' => $category->id, 'sku' => 'BX-TEST', 'name' => 'Test Box', 'product_type' => 'finished_good',
            'inventory_tracking_mode' => 'picked_doughnuts', 'base_price' => '279.00', 'location_ids' => [$this->mainLocation()->id],
        ];

        $this->actingAs($this->owner)->post('/admin/products', $form)->assertSessionHasErrors('pick_count');
        $this->actingAs($this->owner)->post('/admin/products', [...$form, 'pick_count' => 6])->assertSessionHasNoErrors();
        $product = Product::query()->where('sku', 'BX-TEST')->sole();
        $this->assertSame(6, $product->pick_count);
        $this->assertNull($product->inventory_item_id, 'a box has no stock of its own');

        // A doughnut with its own stock cannot be turned into a box.
        $this->actingAs($this->owner)->put("/admin/products/{$this->choco->id}", [...$this->productForm($this->choco), 'inventory_tracking_mode' => 'picked_doughnuts', 'pick_count' => 6])
            ->assertSessionHasErrors('inventory_tracking_mode');
        // Other products never keep a pick count.
        $this->actingAs($this->owner)->put("/admin/products/{$product->id}", [...$this->productForm($product), 'inventory_tracking_mode' => 'none', 'product_type' => 'made_to_order', 'pick_count' => 6])
            ->assertSessionHasNoErrors();
        $this->assertNull($product->refresh()->pick_count);
    }

    public function test_refunds_under_100_need_no_manager_and_scpwd_seeds_at_20_percent(): void
    {
        $this->seed(DiscountSeeder::class);
        $this->assertSame('20.00', Discount::query()->where('code', 'SCPWD')->value('value'));

        $approval = app(RefundApproval::class);
        /** @var User $cashier */
        $cashier = $this->staff(PermissionCatalog::CASHIER, $this->mainLocation());
        $this->assertFalse($approval->needsApproval($cashier, Money::fromDecimal('99.99')));
        $this->assertTrue($approval->needsApproval($cashier, Money::fromDecimal('100.00')));
    }

    /** @return array<string, mixed> */
    private function productForm(Product $product): array
    {
        return [
            'category_id' => $product->category_id,
            'sku' => $product->sku,
            'name' => $product->name,
            'product_type' => $product->product_type->value,
            'inventory_tracking_mode' => $product->inventory_tracking_mode->value,
            'pick_count' => $product->pick_count,
            'location_ids' => [$this->mainLocation()->id],
        ];
    }
}
