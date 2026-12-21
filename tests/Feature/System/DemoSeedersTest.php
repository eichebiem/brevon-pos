<?php

namespace Tests\Feature\System;

use App\Domain\Inventory\InventoryLedger;
use App\Enums\OrderStatus;
use App\Enums\ShiftStatus;
use App\Models\BranchInventory;
use App\Models\CashierShift;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoImagesSeeder;
use Database\Seeders\DemoSalesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * D-198: local-only demo data. Two weeks of sales by Clarrise at the main
 * branch, made through the real checkout, plus sample product photos.
 */
class DemoSeedersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_it_fills_days_of_completed_sales_at_the_main_branch_with_closed_and_reviewed_shifts(): void
    {
        // 1:00 PM Manila: today's shift is still open.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-21 13:00', 'Asia/Manila'));
        $this->seedLocal(days: 3);

        $orders = Order::query()->get();
        $this->assertGreaterThan(40, $orders->count());
        $this->assertSame([OrderStatus::Completed], $orders->pluck('status')->unique()->values()->all());
        $this->assertDatabaseCount('refunds', 0);

        $clarrise = User::query()->where('username', 'clarrise')->sole();
        $this->assertSame([$clarrise->id], $orders->pluck('created_by')->unique()->values()->all());
        $this->assertSame(['BRV01'], $orders->map(fn (Order $o) => explode('-', $o->order_number)[0])->unique()->values()->all());
        $this->assertSame(['2026-12-19', '2026-12-20', '2026-12-21'], $orders->map(fn (Order $o) => CarbonImmutable::instance($o->created_at)->setTimezone('Asia/Manila')->format('Y-m-d'))->unique()->sort()->values()->all());
        $this->assertTrue($orders->every(fn (Order $o) => CarbonImmutable::instance($o->created_at)->lessThan(CarbonImmutable::now())));

        // The 19th was reviewed; yesterday's waits for review; today's is open.
        $shifts = CashierShift::query()->orderBy('opened_at')->get();
        $this->assertSame([ShiftStatus::Closed, ShiftStatus::Closed, ShiftStatus::Open], $shifts->pluck('status')->all());
        $this->assertSame([true, false, false], $shifts->map(fn (CashierShift $s) => $s->reviewed_at !== null)->all());

        // The cashier test accounts are switched off; the owners and Clarrise remain.
        $this->assertSame(['chris', 'clarrise', 'desiree', 'harris'], User::query()->where('is_active', true)->orderBy('username')->pluck('username')->all());

        // Stock never went below zero and the ledger matches the balances.
        $this->assertSame(0, BranchInventory::query()->where('quantity_on_hand', '<', 0)->count());
        $this->assertCount(0, $this->app->make(InventoryLedger::class)->reconcile());

        // Every product has its sample photo.
        $this->assertSame(0, Product::query()->whereNull('image_path')->count());
    }

    public function test_it_refuses_outside_local_and_on_a_database_that_already_has_orders(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-21 21:00', 'Asia/Manila'));
        foreach (['production', 'staging'] as $env) {
            $this->app['env'] = $env;
            $this->runSeeder(DatabaseSeeder::class);
            $this->runSeeder(DemoSalesSeeder::class);
            $this->assertDatabaseCount('orders', 0);
            $this->assertSame(0, Product::query()->whereNotNull('image_path')->count(), $env);
        }

        $this->seedLocal(days: 1);
        $count = Order::query()->count();
        $this->assertGreaterThan(0, $count);
        $this->runSeeder(DemoSalesSeeder::class, days: 1);
        $this->assertSame($count, Order::query()->count());
    }

    public function test_sample_photos_never_replace_an_uploaded_photo(): void
    {
        $this->app['env'] = 'local';
        $this->runSeeder(DatabaseSeeder::class);
        $latte = Product::query()->where('sku', 'CF-LATTE')->sole();
        $latte->forceFill(['image_path' => 'products/real-latte.jpg'])->save();

        $this->runSeeder(DemoImagesSeeder::class);

        $this->assertSame('products/real-latte.jpg', $latte->fresh()?->image_path);
        $this->assertSame('products/sample-cf-americano.jpg', Product::query()->where('sku', 'CF-AMERICANO')->sole()->image_path);
        Storage::disk('public')->assertExists('products/sample-cf-americano.jpg');
        $this->assertSame(0, Product::query()->whereNull('image_path')->count());
    }

    private function seedLocal(int $days): void
    {
        $this->app['env'] = 'local';
        $this->runSeeder(DatabaseSeeder::class);
        $this->runSeeder(DemoSalesSeeder::class, $days);
    }

    /** @param class-string $class */
    private function runSeeder(string $class, ?int $days = null): void
    {
        $seeder = $this->app->make($class)->setContainer($this->app);
        if ($seeder instanceof DemoSalesSeeder && $days !== null) {
            $seeder->days = $days;
        }
        $seeder->__invoke();
    }
}
