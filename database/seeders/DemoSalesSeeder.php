<?php

namespace Database\Seeders;

use App\Domain\Access\PermissionCatalog;
use App\Domain\Discounts\BeneficiaryInput;
use App\Domain\Discounts\DiscountRequest;
use App\Domain\Inventory\StockAdjustments;
use App\Domain\Inventory\StockWaste;
use App\Domain\Sales\CartLine;
use App\Domain\Sales\CartPick;
use App\Domain\Sales\CartPricer;
use App\Domain\Sales\CheckoutData;
use App\Domain\Sales\CheckoutService;
use App\Domain\Sales\PaymentInput;
use App\Domain\Shared\BusinessClock;
use App\Domain\Shared\Money;
use App\Domain\Shared\Quantity;
use App\Domain\Shifts\CashDrawer;
use App\Domain\Shifts\ExpectedCash;
use App\Domain\Shifts\ShiftService;
use App\Enums\DiscountKind;
use App\Enums\InventoryTrackingMode;
use App\Enums\LocationType;
use App\Enums\OrderType;
use App\Enums\ProductType;
use App\Enums\StockAdjustmentKind;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\CashierShift;
use App\Models\Discount;
use App\Models\LoginEvent;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Terminal;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\SeedsAccounts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * LOCAL ONLY demo data (user request 2026-12-21, D-198): two weeks of
 * realistic trading at the main branch so the client can see the dashboard,
 * reports, orders, shifts, stock and audit log filled in. Nothing here is a
 * real sale. It also adds the sample product photos (DemoImagesSeeder).
 * Run it on purpose after a fresh seed:
 *
 *   php artisan migrate:fresh --seed
 *   php artisan db:seed --class=DemoSalesSeeder
 *
 * Every day (the last 14 business days, today included up to the current
 * time): an owner (Harris, Desiree, Chris in turn) records the morning bake
 * as a stock adjustment; Clarrise, the cashier, opens a shift with ₱1,000 at
 * POS-1 and sells through the real checkout (singles, boxes with picked
 * doughnuts, coffee, matcha, lemonade, Better Together; cash and GCash; a
 * few SC/PWD discounts); she closes the shift at 8 PM, the owner reviews it
 * (yesterday's is left for review) and writes off the unsold doughnuts as
 * waste. Today's shift stays open if it is not 8 PM yet. No refunds or voids.
 *
 * The clock is moved to each moment (Carbon test-now), so order numbers,
 * timestamps and the audit log carry the right dates. Same data every run
 * for the same start date (fixed random seed).
 */
class DemoSalesSeeder extends Seeder
{
    use SeedsAccounts;

    public const DAYS = 14;

    /** How many days to fill (tests use fewer). */
    public int $days = self::DAYS;

    public const CASHIER = ['username' => 'clarrise', 'name' => 'Clarrise', 'email' => 'clarrise@brevon.test', 'role' => PermissionCatalog::CASHIER];

    /** Owners take turns opening the shop. */
    private const OWNERS = ['harris', 'desiree', 'chris'];

    /** Relative number of orders by hour of the day (8 AM to 7 PM). */
    private const HOURS = [8 => 14, 9 => 13, 10 => 10, 11 => 10, 12 => 12, 13 => 10, 14 => 9, 15 => 12, 16 => 13, 17 => 11, 18 => 9, 19 => 7];

    /** Days on which the drawer count was off: day index => [difference, note]. */
    private const VARIANCES = [3 => ['-20.00', 'Short ₱20. Counted twice; probably wrong change given during the lunch rush.'], 9 => ['10.00', 'Over ₱10. A customer left their change.']];

    private const SENIORS = [
        ['senior_citizen', 'Lourdes M. Santos', 'Blk 4 Lot 12 Mabuhay Homes, Imus, Cavite'],
        ['senior_citizen', 'Ernesto D. Ramos', '27 Gen. Trias Drive, Rosario, Cavite'],
        ['pwd', 'Mariel C. Dizon', '15 Aguinaldo Highway, Bacoor, Cavite'],
        ['senior_citizen', 'Teresita L. Cruz', '8 Molino Road, Bacoor, Cavite'],
        ['pwd', 'Jomar P. Villanueva', '102 Tejero St, General Trias, Cavite'],
    ];

    private const NOTES = ['Less ice', 'Less sugar', 'Extra hot', 'No straw', 'Separate the drinks', 'Pack the box with a ribbon'];

    private Randomizer $rng;

    private Branch $main;

    private Terminal $terminal;

    private User $cashier;

    /** @var list<User> */
    private array $owners = [];

    /** @var list<Product> regular doughnuts */
    private array $regular = [];

    /** @var list<Product> premium doughnuts */
    private array $premium = [];

    /** @var list<Product> */
    private array $boxes = [];

    private ?Product $combo = null;

    /** @var array<string, list<array{0: Product, 1: list<ProductVariant>}>> drinks by category */
    private array $drinks = [];

    private ?Discount $scpwd = null;

    private int $gcash = 0;

    public function __construct(
        private readonly CheckoutService $checkout,
        private readonly CartPricer $pricer,
        private readonly ShiftService $shifts,
        private readonly CashDrawer $drawer,
        private readonly ExpectedCash $expected,
        private readonly StockAdjustments $adjustments,
        private readonly StockWaste $waste,
    ) {}

    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('DemoSalesSeeder skipped: demo sales are only for APP_ENV=local, never staging or production.');

            return;
        }
        if (Order::query()->exists()) {
            $this->command?->warn('DemoSalesSeeder skipped: this database already has orders. Rebuild it first with php artisan migrate:fresh --seed.');

            return;
        }

        $frozen = [Carbon::getTestNow(), CarbonImmutable::getTestNow()];
        $now = BusinessClock::now();
        $first = $now->startOfDay()->subDays($this->days - 1);
        $this->rng = new Randomizer(new Mt19937((int) $first->format('Ymd')));

        try {
            $this->call(DemoImagesSeeder::class);
            $this->team();
            $this->backdateSetup($first->subDay()->setTime(9, 0));
            $this->menu();

            for ($day = 0; $day < $this->days; $day++) {
                $orders = $this->day($day, $first->addDays($day), $now);
                $this->command?->info(sprintf('%s: %d orders', $first->addDays($day)->format('D M j'), $orders));
            }
        } finally {
            // Put the clock back as it was (real time, or a test's frozen time).
            Carbon::setTestNow($frozen[0]);
            CarbonImmutable::setTestNow($frozen[1]);
        }
    }

    /** Clarrise at the main branch; the cashier1/cashier2 test accounts are switched off. */
    private function team(): void
    {
        $this->seedAccounts([self::CASHIER], LocalUsersSeeder::PASSWORD);
        User::query()->whereIn('username', array_column(LocalUsersSeeder::ACCOUNTS, 'username'))->update(['is_active' => false]);

        $this->cashier = User::query()->where('username', self::CASHIER['username'])->firstOrFail();
        $this->owners = array_map(fn (string $u) => User::query()->where('username', $u)->firstOrFail(), self::OWNERS);
        $this->main = Branch::query()->where('location_type', LocationType::Permanent)->firstOrFail();
        $this->terminal = Terminal::query()->where('branch_id', $this->main->id)->where('terminal_code', 'POS-1')->firstOrFail();
    }

    /** The menu, prices, opening stock and accounts were "set up" the day before the first sale. */
    private function backdateSetup(CarbonImmutable $at): void
    {
        $stamp = $at->utc()->toDateTimeString();
        DB::table('product_prices')->update(['effective_from' => $stamp, 'created_at' => $stamp, 'updated_at' => $stamp]);
        DB::table('inventory_movements')->update(['created_at' => $stamp]);
        DB::table('audit_logs')->update(['created_at' => $stamp]);
        foreach (['products', 'product_variants', 'categories', 'users', 'inventory_items', 'discounts', 'payment_methods'] as $table) {
            DB::table($table)->update(['created_at' => $stamp, 'updated_at' => $stamp]);
        }
    }

    private function menu(): void
    {
        $doughnuts = Product::query()->with('category')
            ->where('is_active', true)
            ->where('product_type', ProductType::FinishedGood)
            ->where('inventory_tracking_mode', InventoryTrackingMode::FinishedStock)
            ->whereNotNull('inventory_item_id')
            ->orderBy('id')->get();
        foreach ($doughnuts as $doughnut) {
            if ($doughnut->category?->name === 'Premium') {
                $this->premium[] = $doughnut;
            } else {
                $this->regular[] = $doughnut;
            }
        }

        $this->boxes = array_values(Product::query()->where('is_active', true)->where('inventory_tracking_mode', InventoryTrackingMode::PickedDoughnuts)
            ->where('product_type', ProductType::FinishedGood)->orderBy('pick_count')->get()->all());
        $this->combo = Product::query()->where('is_active', true)->where('inventory_tracking_mode', InventoryTrackingMode::PickedDoughnuts)
            ->where('product_type', ProductType::MadeToOrder)->first();

        $drinks = Product::query()->with(['category', 'variants' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->where('is_active', true)->where('product_type', ProductType::MadeToOrder)
            ->where('inventory_tracking_mode', InventoryTrackingMode::None)->get();
        foreach ($drinks as $drink) {
            $this->drinks[(string) $drink->category?->name][] = [$drink, array_values($drink->variants->all())];
        }

        $this->scpwd = Discount::query()->where('kind', DiscountKind::SeniorPwd)->where('is_active', true)->first();
    }

    /** One trading day. Returns the number of orders made. */
    private function day(int $index, CarbonImmutable $date, CarbonImmutable $now): int
    {
        $opening = $date->setTime(8, 0);
        if ($now->lessThan($opening->subMinutes(30))) {
            return 0; // today, before the shop opens
        }
        $owner = $this->owners[$index % count($this->owners)];

        // Plan the whole day first, so the morning bake covers it.
        $weekday = (int) $date->format('N');
        $busy = match (true) {
            $weekday >= 6 => 1.45,
            $weekday === 5 => 1.2,
            default => 1.0,
        };
        $count = (int) round(38 * $busy * ($this->rng->getInt(85, 115) / 100));
        $orders = [];
        foreach ($this->times($date, $count) as $time) {
            $orders[] = [$time, $this->order()];
        }

        $needed = [];
        foreach ($orders as [, $order]) {
            foreach ($order['lines'] as $line) {
                foreach ($this->doughnutsIn($line) as $productId => $qty) {
                    $needed[$productId] = ($needed[$productId] ?? 0) + $qty;
                }
            }
        }

        // 7:20 the owner signs in and records the morning bake.
        $this->at($date->setTime(7, 20));
        $this->signIn($owner);
        $this->at($date->setTime(7, 30));
        $bake = [];
        foreach ([...$this->regular, ...$this->premium] as $doughnut) {
            $qty = ($needed[$doughnut->id] ?? 0) + $this->rng->getInt(1, 4);
            $bake[] = ['inventory_item_id' => (int) $doughnut->inventory_item_id, 'quantity' => (string) $qty];
        }
        $this->adjustments->create($owner, $this->main, StockAdjustmentKind::Change, 'Morning bake', $bake);

        // 7:55 Clarrise signs in; 8:00 she opens the shift.
        $this->at($date->setTime(7, 55));
        $this->signIn($this->cashier);
        $this->at($opening);
        $shift = $this->shifts->open($this->cashier, $this->terminal, Money::fromDecimal('1000.00'));

        $made = 0;
        foreach ($orders as [$time, $order]) {
            if ($time->greaterThanOrEqualTo($now)) {
                break;
            }
            $this->at($time);
            $this->sell($order);
            $made++;
        }

        $closing = $date->setTime(20, 0);
        if ($now->lessThan($closing->addMinutes(20))) {
            return $made; // today: the shift is still open
        }

        // 8:00 PM Clarrise counts the drawer and closes the shift.
        $this->at($closing);
        $shift = CashierShift::query()->findOrFail($shift->id);
        [$difference, $note] = self::VARIANCES[$index] ?? ['0.00', null];
        $counted = $this->expected->for($shift)->add(Money::fromDecimal($difference));
        $shift = $this->shifts->close($this->cashier, $shift, $counted, $note);

        // 8:10 PM the owner reviews it (yesterday's is left waiting for review).
        $yesterday = $date->isSameDay($now->subDay());
        if (! $yesterday) {
            $this->at($date->setTime(20, 10));
            $this->drawer->review($owner, $shift, $note === null ? null : 'Checked with Clarrise; noted for the week.');
        }

        // 8:15 PM unsold doughnuts are written off.
        $this->at($date->setTime(20, 15));
        $left = BranchInventory::query()->where('branch_id', $this->main->id)->where('quantity_on_hand', '>', 0)
            ->whereIn('inventory_item_id', array_map(fn (Product $p) => $p->inventory_item_id, [...$this->regular, ...$this->premium]))
            ->get(['inventory_item_id', 'quantity_on_hand']);
        if ($left->isNotEmpty()) {
            $this->waste->record($owner, $this->main, 'Unsold at closing', array_values($left->map(fn (BranchInventory $b) => [
                'inventory_item_id' => (int) $b->inventory_item_id, 'quantity' => (string) $b->quantity_on_hand,
            ])->all()));
        }

        return $made;
    }

    /**
     * Order times between 8:05 AM and 7:55 PM, busier at the morning and afternoon peaks.
     *
     * @return list<CarbonImmutable>
     */
    private function times(CarbonImmutable $date, int $count): array
    {
        $total = array_sum(self::HOURS);
        $times = [];
        for ($i = 0; $i < $count; $i++) {
            $roll = $this->rng->getInt(1, $total);
            foreach (self::HOURS as $hour => $weight) {
                $roll -= $weight;
                if ($roll <= 0) {
                    break;
                }
            }
            $minute = $hour === 8 ? $this->rng->getInt(5, 59) : ($hour === 19 ? $this->rng->getInt(0, 55) : $this->rng->getInt(0, 59));
            $times[] = $date->setTime($hour, $minute, $this->rng->getInt(0, 59));
        }
        usort($times, fn (CarbonImmutable $a, CarbonImmutable $b) => $a <=> $b);

        return $times;
    }

    /**
     * A believable order.
     *
     * @return array{lines: list<array{product: Product, variant: ProductVariant|null, qty: int, picks: array<int, int>}>, type: OrderType, notes: string|null, scpwd: bool}
     */
    private function order(): array
    {
        $lines = [];
        $roll = $this->rng->getInt(1, 100);
        if ($roll <= 42) {
            // Singles, sometimes with a drink.
            foreach ($this->pickDistinct($this->doughnutPool(), $this->weighted([1 => 5, 2 => 3, 3 => 2])) as $doughnut) {
                $lines[] = $this->line($doughnut, null, $this->weighted([1 => 6, 2 => 3, 3 => 1]));
            }
            if ($this->chance(35)) {
                $lines[] = $this->drinkLine();
            }
        } elseif ($roll <= 62 && $this->boxes !== []) {
            // A box (half dozen more often), sometimes with drinks.
            $box = count($this->boxes) > 1 && $this->chance(30) ? $this->boxes[1] : $this->boxes[0];
            $lines[] = $this->line($box, null, 1, $this->picks((int) $box->pick_count));
            if ($this->chance(40)) {
                for ($i = $this->rng->getInt(1, 2); $i > 0; $i--) {
                    $lines[] = $this->drinkLine();
                }
            }
        } elseif ($roll <= 90 || $this->combo === null) {
            for ($i = $this->weighted([1 => 6, 2 => 3, 3 => 1]); $i > 0; $i--) {
                $lines[] = $this->drinkLine();
            }
        } else {
            // Better Together: Classic Lemonade 16oz + one doughnut each.
            for ($i = $this->weighted([1 => 3, 2 => 1]); $i > 0; $i--) {
                $lines[] = $this->line($this->combo, null, 1, $this->picks(1));
            }
            if ($this->chance(30)) {
                $lines[] = $this->line($this->doughnutPool()[$this->rng->getInt(0, count($this->doughnutPool()) - 1)], null, 1);
            }
        }

        // The same drink twice becomes one line of 2.
        $merged = [];
        foreach ($lines as $line) {
            $key = $line['picks'] === [] ? $line['product']->id.':'.($line['variant']->id ?? '') : 'box:'.count($merged);
            if (isset($merged[$key])) {
                $merged[$key]['qty'] += $line['qty'];
            } else {
                $merged[$key] = $line;
            }
        }

        $type = $this->weighted(['dine_in' => 55, 'takeout' => 41, 'advance_order' => 4]);
        $notes = $type === 'advance_order' ? 'For pickup at '.$this->rng->getInt(2, 5).' PM' : ($this->chance(7) ? self::NOTES[$this->rng->getInt(0, count(self::NOTES) - 1)] : null);

        return ['lines' => array_values($merged), 'type' => OrderType::from($type), 'notes' => $notes, 'scpwd' => $this->scpwd !== null && $this->chance(4)];
    }

    /**
     * Rings the order up through the real checkout, as Clarrise would.
     *
     * @param  array{lines: list<array{product: Product, variant: ProductVariant|null, qty: int, picks: array<int, int>}>, type: OrderType, notes: string|null, scpwd: bool}  $order
     */
    private function sell(array $order): void
    {
        $lines = array_map(fn (array $l) => new CartLine(
            $l['product']->id,
            $l['variant']?->id,
            Quantity::fromInt($l['qty']),
            null,
            array_map(fn (int $id, int $qty) => new CartPick($id, $qty), array_keys($l['picks']), array_values($l['picks'])),
        ), $order['lines']);

        $discount = $order['scpwd'] ? $this->seniorDiscount($order['lines']) : null;
        $total = $this->pricer->price($this->main, $lines, $discount)->grandTotal;

        $payment = $this->chance(35)
            ? new PaymentInput('GCASH', null, $this->gcashReference())
            : new PaymentInput('CASH', $this->tendered($total));

        $this->checkout->checkout($this->cashier, new CheckoutData(
            (string) Str::uuid(),
            $order['type'],
            $lines,
            $payment,
            $order['notes'],
            $total,
            $discount,
        ));
    }

    /**
     * SC/PWD on one beneficiary item (a drink or single doughnut, so the
     * discount stays under the manager-approval limit).
     *
     * @param  list<array{product: Product, variant: ProductVariant|null, qty: int, picks: array<int, int>}>  $lines
     */
    private function seniorDiscount(array $lines): ?DiscountRequest
    {
        foreach ($lines as $i => $line) {
            if ($line['picks'] === [] && $line['qty'] === 1 && $this->scpwd !== null) {
                [$type, $name, $address] = self::SENIORS[$this->rng->getInt(0, count(self::SENIORS) - 1)];

                return new DiscountRequest(
                    $this->scpwd->id,
                    [$i],
                    new BeneficiaryInput($type, $name, ($type === 'pwd' ? 'PWD-' : 'SC-').$this->rng->getInt(100000, 999999), $address),
                );
            }
        }

        return null;
    }

    /** What the customer hands over: exact, or the next round amount. */
    private function tendered(Money $total): Money
    {
        $pesos = (int) ceil($total->minor() / 100);
        $options = [$pesos, (int) ceil($pesos / 50) * 50, (int) ceil($pesos / 100) * 100];
        if ($pesos < 500) {
            $options[] = 500;
        }
        if ($pesos < 1000) {
            $options[] = 1000;
        }
        $choice = max($options[$this->rng->getInt(0, count($options) - 1)], $pesos);

        return Money::fromMinor(max($choice * 100, $total->minor()));
    }

    /** A unique 13-digit GCash reference. */
    private function gcashReference(): string
    {
        $this->gcash++;

        return sprintf('%d%06d%06d', 1, $this->rng->getInt(0, 999999), $this->gcash);
    }

    /** @return array{product: Product, variant: ProductVariant|null, qty: int, picks: array<int, int>} */
    private function drinkLine(): array
    {
        $category = $this->weighted(array_filter(['Coffee' => 55, 'Matcha series' => 20, 'Lemonade series' => 25], fn ($w, $c) => isset($this->drinks[$c]), ARRAY_FILTER_USE_BOTH));
        [$drink, $variants] = $this->drinks[$category][$this->rng->getInt(0, count($this->drinks[$category]) - 1)];
        $variant = null;
        if ($variants !== []) {
            // The first size (iced 16oz / 16oz) is the usual one.
            $variant = count($variants) > 1 && $this->chance(25) ? $variants[1] : $variants[0];
        }

        return $this->line($drink, $variant, 1);
    }

    /**
     * Doughnuts for a box: a few flavours, any mix of regular and premium.
     *
     * @return array<int, int> product id => quantity
     */
    private function picks(int $count): array
    {
        $flavours = $this->pickDistinct($this->doughnutPool(), min($count, $this->rng->getInt(1, 6)));
        $picks = [];
        foreach ($flavours as $flavour) {
            $picks[$flavour->id] = 1;
        }
        for ($left = $count - count($flavours); $left > 0; $left--) {
            $id = $flavours[$this->rng->getInt(0, count($flavours) - 1)]->id;
            $picks[$id]++;
        }

        return $picks;
    }

    /** @return list<Product> regular doughnuts appear twice as often */
    private function doughnutPool(): array
    {
        return [...$this->regular, ...$this->regular, ...$this->premium];
    }

    /**
     * @param  list<Product>  $pool
     * @return list<Product>
     */
    private function pickDistinct(array $pool, int $count): array
    {
        $chosen = [];
        while (count($chosen) < $count && count($chosen) < count(array_unique(array_map(fn (Product $p) => $p->id, $pool)))) {
            $product = $pool[$this->rng->getInt(0, count($pool) - 1)];
            $chosen[$product->id] = $product;
        }

        return array_values($chosen);
    }

    /**
     * @param  array<int, int>  $picks
     * @return array{product: Product, variant: ProductVariant|null, qty: int, picks: array<int, int>}
     */
    private function line(Product $product, ?ProductVariant $variant, int $qty, array $picks = []): array
    {
        return ['product' => $product, 'variant' => $variant, 'qty' => $qty, 'picks' => $picks];
    }

    /**
     * Doughnuts a line takes from stock: product id => quantity.
     *
     * @param  array{product: Product, variant: ProductVariant|null, qty: int, picks: array<int, int>}  $line
     * @return array<int, int>
     */
    private function doughnutsIn(array $line): array
    {
        if ($line['picks'] !== []) {
            return $line['picks'];
        }

        return $line['product']->inventory_item_id !== null ? [$line['product']->id => $line['qty']] : [];
    }

    /**
     * @template T of int|string
     *
     * @param  array<T, int>  $weights
     * @return T
     */
    private function weighted(array $weights): int|string
    {
        $roll = $this->rng->getInt(1, array_sum($weights));
        foreach ($weights as $value => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $value;
            }
        }

        return array_key_first($weights);
    }

    private function chance(int $percent): bool
    {
        return $this->rng->getInt(1, 100) <= $percent;
    }

    private function signIn(User $user): void
    {
        $login = new LoginEvent;
        $login->forceFill([
            'user_id' => $user->id,
            'identifier' => $user->username,
            'succeeded' => true,
            'ip_address' => '192.168.1.'.($user->is($this->cashier) ? 21 : 10),
            'user_agent' => $user->is($this->cashier)
                ? 'Mozilla/5.0 (Linux; Android 14; SM-X210) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36'
                : 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_6) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15',
        ])->save();
        $user->forceFill(['last_login_at' => now()])->save();
    }

    /** Move the clock to a business-time moment. */
    private function at(CarbonImmutable $moment): void
    {
        $utc = $moment->utc();
        Carbon::setTestNow(Carbon::instance($utc));
        CarbonImmutable::setTestNow($utc);
    }
}
