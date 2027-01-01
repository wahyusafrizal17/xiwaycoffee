<?php

namespace Tests\Feature;

use App\Enums\DiscountType;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PrinterStation;
use App\Enums\ProductType;
use App\Models\Category;
use App\Models\Discount;
use App\Models\FoodSettlement;
use App\Models\Payment;
use App\Models\Product;
use App\Services\DashboardService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\SeedsPosFixture;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPosFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPosFixture();
    }

    public function test_dashboard_shows_finance_breakdown_and_profit_share(): void
    {
        $drinkCategory = Category::query()->create([
            'name' => 'Coffee',
            'slug' => 'coffee-dash',
            'station' => PrinterStation::Bar->value,
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $drink = Product::query()->create([
            'sku' => 'PRD-DRINK-DASH',
            'name' => 'Sanger Classic',
            'category_id' => $drinkCategory->id,
            'unit_id' => $this->unitPcs->id,
            'type' => ProductType::Finished,
            'price' => 18000,
            'cost' => 5000,
            'is_sellable' => true,
            'is_stockable' => false,
            'is_active' => true,
            'station' => PrinterStation::Bar->value,
        ]);

        $food = Product::query()->create([
            'sku' => 'PRD-FOOD-DASH',
            'name' => 'Ayam Pecak',
            'category_id' => $this->foodCategory->id,
            'unit_id' => $this->unitPcs->id,
            'type' => ProductType::Finished,
            'price' => 15000,
            'cost' => 0,
            'consignment_commission' => 2000,
            'is_sellable' => true,
            'is_stockable' => false,
            'is_active' => true,
        ]);

        $this->actingAsAtOutlet($this->cashier);
        $orders = app(OrderService::class);
        $order = $orders->createDraft([
            'outlet_id' => $this->outlet->id,
            'order_type' => OrderType::Pickup->value,
        ]);
        $orders->addItem($order, ['product_id' => $drink->id, 'quantity' => 1]);
        $orders->addItem($order->fresh(), ['product_id' => $food->id, 'quantity' => 1]);
        $order = $orders->checkout($order->fresh(), [
            'method' => PaymentMethod::Cash->value,
            'tendered' => 100000,
        ]);

        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.expenses.store'), [
                'spent_on' => now()->toDateString(),
                'category' => 'sewa',
                'amount' => 5000,
                'payment_method' => 'transfer',
                'notes' => 'Sewa dashboard',
                'evidence' => UploadedFile::fake()->image('bukti.jpg'),
            ])
            ->assertRedirect();

        $this->actingAsAtOutlet($this->admin)
            ->get(route('dashboard', ['period' => 'today']))
            ->assertOk()
            ->assertSee('Harian')
            ->assertSee('Bulanan')
            ->assertSee('Tahunan')
            ->assertSee('Range tanggal')
            ->assertSee('Terapkan')
            ->assertSee('Pendapatan minuman')
            ->assertSee('Pendapatan makanan')
            ->assertSee('Target minuman')
            ->assertSee('target 50 cup/hari', false)
            ->assertSee('width: 2%', false)
            ->assertDontSee('Jumlah charge')
            ->assertDontSee('>Charge</p>', false)
            ->assertDontSee('tidak masuk bagi hasil')
            ->assertSee('Pendapatan cafe dari makanan')
            ->assertSee('Setoran makanan')
            ->assertSee('Bagi hasil')
            ->assertSee('Pendapatan bersih')
            ->assertSee(money(18000))
            ->assertSee(money(15000))
            ->assertSee(money(1500))
            ->assertSee(money(13500))
            ->assertSee(money(5000))
            ->assertSee('Wahyu')
            ->assertSee('Cash')
            ->assertSee('QRIS')
            ->assertDontSee('Metode bayar')
            ->assertDontSee('>Kategori</h2>', false);

        $today = app(DashboardService::class)->metrics($this->outlet->id, [
            'period' => 'day',
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
            'label' => 'hari ini',
        ]);
        $this->assertEquals(18000.0, $today['drinks']);
        $this->assertEquals(15000.0, $today['food_sales']);
        $this->assertEquals(1.0, $today['drink_cups']);

        $water = Product::query()->create([
            'sku' => 'PRD-WATER-DASH',
            'name' => 'Air Mineral',
            'category_id' => $drinkCategory->id,
            'unit_id' => $this->unitPcs->id,
            'type' => ProductType::Finished,
            'price' => 5000,
            'is_sellable' => true,
            'is_stockable' => false,
            'is_active' => true,
            'station' => PrinterStation::Bar->value,
        ]);
        $waterOrder = $orders->createDraft([
            'outlet_id' => $this->outlet->id,
            'order_type' => OrderType::Pickup->value,
        ]);
        $orders->addItem($waterOrder, ['product_id' => $water->id, 'quantity' => 3]);
        $orders->checkout($waterOrder->fresh(), [
            'method' => PaymentMethod::Cash->value,
            'tendered' => 20000,
        ]);

        $withWater = app(DashboardService::class)->metrics($this->outlet->id, [
            'period' => 'day',
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
            'label' => 'hari ini',
        ]);
        $this->assertEquals(1.0, $withWater['drink_cups']);
        $this->assertEquals(2, $today['drink_target_percent']);

        $this->actingAsAtOutlet($this->admin)
            ->get(route('dashboard', ['period' => 'month', 'month' => now()->format('Y-m')]))
            ->assertOk()
            ->assertSee(strtolower(now()->locale('id')->translatedFormat('F Y')))
            ->assertDontSee('Target omzet');
    }

    public function test_dashboard_ranks_arrival_sources_by_paid_orders(): void
    {
        $this->actingAsAtOutlet($this->cashier);
        $orders = app(OrderService::class);

        foreach (['instagram', 'instagram', 'tiktok'] as $source) {
            $order = $orders->createDraft([
                'outlet_id' => $this->outlet->id,
                'order_type' => OrderType::Pickup->value,
            ]);
            $orders->addItem($order, ['product_id' => $this->sellableProduct->id, 'quantity' => 1]);
            $paid = $orders->checkout($order->fresh(), [
                'method' => PaymentMethod::Cash->value,
                'tendered' => 100000,
                'arrival_source' => $source,
            ]);
            $this->assertSame($source, $paid->arrival_source);
        }

        $this->actingAsAtOutlet($this->admin)
            ->get(route('dashboard', ['period' => 'today']))
            ->assertOk()
            ->assertSeeInOrder(['Instagram', 'Tiktok'])
            ->assertSee('2 order · 67%')
            ->assertSee('1 order · 33%');
    }

    public function test_cashier_dashboard_hides_profit_share(): void
    {
        $this->actingAsAtOutlet($this->cashier)
            ->get(route('dashboard', ['period' => 'today']))
            ->assertOk()
            ->assertSee('Pendapatan kotor')
            ->assertSee('Pendapatan minuman')
            ->assertSee('Pendapatan makanan')
            ->assertSee('Target minuman')
            ->assertSee('0%')
            ->assertSee('width: 0%', false)
            ->assertDontSee('Meja tersedia')
            ->assertDontSee('Jumlah charge')
            ->assertSee('Cash')
            ->assertSee('QRIS')
            ->assertSee('Sumber kedatangan')
            ->assertSee('Belum ada data sumber kedatangan')
            ->assertDontSee('Selain tunai dan QRIS')
            ->assertDontSee('Bagi hasil')
            ->assertDontSee('Pendapatan bersih')
            ->assertDontSee('Breakdown penjualan')
            ->assertDontSee('Wahyu');
    }

    public function test_dashboard_uses_recorded_prices_not_september_promo_cuts(): void
    {
        $food = Product::query()->create([
            'sku' => 'PRD-FOOD-HALF',
            'name' => 'Ayam Half',
            'category_id' => $this->foodCategory->id,
            'unit_id' => $this->unitPcs->id,
            'type' => ProductType::Finished,
            'price' => 20000,
            'consignment_commission' => 2000,
            'is_sellable' => true,
            'is_stockable' => false,
            'is_active' => true,
            'station' => PrinterStation::Kitchen->value,
        ]);

        $this->actingAsAtOutlet($this->cashier);
        $orders = app(OrderService::class);
        $order = $orders->createDraft([
            'outlet_id' => $this->outlet->id,
            'order_type' => OrderType::Pickup->value,
        ]);
        $orders->addItem($order, ['product_id' => $food->id, 'quantity' => 1]);
        $order = $orders->checkout($order->fresh(), [
            'method' => PaymentMethod::Cash->value,
            'tendered' => 100000,
        ]);
        $order->forceFill(['created_at' => '2026-09-20 12:00:00'])->save();

        $metrics = app(DashboardService::class)->metrics($this->outlet->id, [
            'period' => 'day',
            'from' => '2026-09-20',
            'to' => '2026-09-20',
            'label' => '20 Sep 2026',
        ]);

        $this->assertEquals(20000.0, $metrics['food_sales']);
        $this->assertEquals(2000.0, $metrics['food_cafe']);
        $this->assertEquals(18000.0, $metrics['food_setoran']);
        $this->assertEquals(0.0, $metrics['service_fee']);
        $this->assertEquals(2000.0, $metrics['sales']);
        $this->assertEquals(2000.0, $metrics['share_base']);
        $this->assertEquals($metrics['gross'] - $metrics['bop'], $metrics['net']);
    }

    public function test_dashboard_keeps_paid_orders_and_reconciles_payments(): void
    {
        $drinkCategory = Category::query()->create([
            'name' => 'Coffee',
            'slug' => 'coffee-recon',
            'station' => PrinterStation::Bar->value,
            'sort_order' => 2,
            'is_active' => true,
        ]);
        $drink = Product::query()->create([
            'sku' => 'PRD-DRINK-RECON',
            'name' => 'Sanger Recon',
            'category_id' => $drinkCategory->id,
            'unit_id' => $this->unitPcs->id,
            'type' => ProductType::Finished,
            'price' => 20000,
            'is_sellable' => true,
            'is_stockable' => false,
            'is_active' => true,
            'station' => PrinterStation::Bar->value,
        ]);

        $this->actingAsAtOutlet($this->cashier);
        $orders = app(OrderService::class);

        $paid = $orders->createDraft([
            'outlet_id' => $this->outlet->id,
            'order_type' => OrderType::Pickup->value,
        ]);
        $orders->addItem($paid, ['product_id' => $drink->id, 'quantity' => 1]);
        $paid = $orders->checkout($paid->fresh(), [
            'method' => PaymentMethod::Qris->value,
            'tendered' => 100000,
        ]);
        $paid->forceFill(['created_at' => '2026-09-30 23:50:00'])->save();

        $cancelled = $orders->createDraft([
            'outlet_id' => $this->outlet->id,
            'order_type' => OrderType::Pickup->value,
        ]);
        $orders->addItem($cancelled, ['product_id' => $drink->id, 'quantity' => 1]);
        $cancelled = $orders->checkout($cancelled->fresh(), [
            'method' => PaymentMethod::Cash->value,
            'tendered' => 100000,
        ]);
        $cancelled->forceFill([
            'status' => OrderStatus::Cancelled->value,
            'created_at' => '2026-09-15 10:00:00',
        ])->save();

        $outside = $orders->createDraft([
            'outlet_id' => $this->outlet->id,
            'order_type' => OrderType::Pickup->value,
        ]);
        $orders->addItem($outside, ['product_id' => $drink->id, 'quantity' => 1]);
        $outside = $orders->checkout($outside->fresh(), [
            'method' => PaymentMethod::Cash->value,
            'tendered' => 100000,
        ]);
        $outside->forceFill(['created_at' => '2026-08-31 12:00:00'])->save();
        $outside->payments()->update(['created_at' => '2026-09-02 08:00:00']);

        Payment::query()->create([
            'order_id' => $paid->id,
            'user_id' => $this->cashier->id,
            'method' => PaymentMethod::Qris->value,
            'amount' => $paid->grand_total,
            'tendered' => $paid->grand_total,
            'change_amount' => 0,
            'status' => 'paid',
        ]);

        $metrics = app(DashboardService::class)->metrics($this->outlet->id, [
            'period' => 'month',
            'from' => '2026-09-01',
            'to' => '2026-09-30',
            'label' => 'September 2026',
        ]);

        $this->assertEquals((float) $paid->grand_total, $metrics['gross']);
        $this->assertSame(1, $metrics['orders']);
        $this->assertEquals($metrics['gross'] - $metrics['bop'], $metrics['net']);
        $this->assertEquals((float) $paid->grand_total * 2, $metrics['qris']);
        $this->assertEquals(0.0, $metrics['cash']);
        $this->assertEquals((float) $paid->grand_total * 2, $metrics['payment_total']);
        $this->assertFalse($metrics['payments_match']);

        $this->actingAsAtOutlet($this->admin)
            ->get(route('dashboard', ['period' => 'month', 'month' => '2026-09']))
            ->assertOk()
            ->assertSee('Perlu rekonsiliasi', false);
    }

    public function test_category_discount_reduces_drink_revenue_and_leaves_food(): void
    {
        $drinkCategory = Category::query()->create([
            'name' => 'Coffee',
            'slug' => 'coffee-disc',
            'station' => PrinterStation::Bar->value,
            'sort_order' => 2,
            'is_active' => true,
        ]);
        $drink = Product::query()->create([
            'sku' => 'PRD-DRINK-DISC',
            'name' => 'Sanger Diskon',
            'category_id' => $drinkCategory->id,
            'unit_id' => $this->unitPcs->id,
            'type' => ProductType::Finished,
            'price' => 20000,
            'cost' => 3000,
            'is_sellable' => true,
            'is_stockable' => false,
            'is_active' => true,
            'station' => PrinterStation::Bar->value,
        ]);
        $food = Product::query()->create([
            'sku' => 'PRD-FOOD-DISC',
            'name' => 'Nasi Diskon',
            'category_id' => $this->foodCategory->id,
            'unit_id' => $this->unitPcs->id,
            'type' => ProductType::Finished,
            'price' => 10000,
            'cost' => 4000,
            'consignment_commission' => 1000,
            'is_sellable' => true,
            'is_stockable' => false,
            'is_active' => true,
        ]);
        $discount = Discount::query()->create([
            'name' => 'Promo Minuman 50%',
            'code' => 'DRINK50',
            'type' => DiscountType::Percentage,
            'scope' => 'category',
            'value' => 50,
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
            'is_active' => true,
        ]);
        $discount->items()->create(['category_id' => $drinkCategory->id]);

        $this->actingAsAtOutlet($this->cashier);
        $orders = app(OrderService::class);
        $order = $orders->createDraft([
            'outlet_id' => $this->outlet->id,
            'order_type' => OrderType::Pickup->value,
        ]);
        $orders->addItem($order, ['product_id' => $drink->id, 'quantity' => 1]);
        $orders->addItem($order->fresh(), ['product_id' => $food->id, 'quantity' => 1]);
        $orders->applyDiscount($order->fresh(), $discount->id);
        $orders->checkout($order->fresh(), [
            'method' => PaymentMethod::Cash->value,
            'tendered' => 100000,
        ]);

        $metrics = app(DashboardService::class)->metrics($this->outlet->id, [
            'period' => 'day',
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
            'label' => 'hari ini',
        ]);

        $this->assertEquals(10000.0, $metrics['drinks']);
        $this->assertEquals(10000.0, $metrics['food_sales']);
        $this->assertEquals(9000.0, $metrics['food_setoran']);
        $this->assertEquals(20000.0, $metrics['gross']);

        $charts = app(DashboardService::class)->charts($this->outlet->id, [
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
        ]);
        $drinks = $charts['top_drinks']->keyBy('name');
        $food = $charts['top_food']->keyBy('name');
        $this->assertEquals(10000.0, (float) $drinks['Sanger Diskon']->total);
        $this->assertEquals(7000.0, (float) $drinks['Sanger Diskon']->profit);
        $this->assertFalse($drinks->has('Nasi Diskon'));
        $this->assertEquals(10000.0, (float) $food['Nasi Diskon']->total);
        $this->assertEquals(6000.0, (float) $food['Nasi Diskon']->profit);
        $this->assertFalse($food->has('Sanger Diskon'));

        $this->actingAsAtOutlet($this->admin)
            ->get(route('dashboard', ['period' => 'day', 'date' => now()->toDateString()]))
            ->assertOk()
            ->assertSee('Minuman terlaris')
            ->assertSee('Makanan terlaris')
            ->assertSee(money(7000));

        $this->actingAsAtOutlet($this->admin)
            ->get(route('orders.index', ['period' => 'day', 'date' => now()->toDateString()]))
            ->assertOk()
            ->assertSee('Setelah diskon')
            ->assertSee(money(20000))
            ->assertSee(money(10000));
    }

    public function test_dashboard_breakdown_shows_food_setoran_paid_and_remaining(): void
    {
        $food = Product::query()->create([
            'sku' => 'PRD-FOOD-DASH-SETOR',
            'name' => 'Nasi Setor Dash',
            'category_id' => $this->foodCategory->id,
            'unit_id' => $this->unitPcs->id,
            'type' => ProductType::Finished,
            'price' => 20000,
            'consignment_commission' => 2000,
            'is_sellable' => true,
            'is_stockable' => false,
            'is_active' => true,
        ]);

        $this->actingAsAtOutlet($this->cashier);
        $orders = app(OrderService::class);
        $order = $orders->createDraft([
            'outlet_id' => $this->outlet->id,
            'order_type' => OrderType::Pickup->value,
        ]);
        $orders->addItem($order, ['product_id' => $food->id, 'quantity' => 1]);
        $orders->checkout($order->fresh(), [
            'method' => PaymentMethod::Cash->value,
            'tendered' => 100000,
        ]);

        FoodSettlement::query()->create([
            'outlet_id' => $this->outlet->id,
            'user_id' => $this->admin->id,
            'settled_on' => now()->toDateString(),
            'period_from' => now()->toDateString(),
            'period_to' => now()->toDateString(),
            'amount' => 10000,
        ]);

        $this->actingAsAtOutlet($this->admin)
            ->get(route('dashboard', ['period' => 'day', 'date' => now()->toDateString()]))
            ->assertOk()
            ->assertSee('Sudah disetor '.money(10000), false)
            ->assertSee('sisa '.money(8000), false);
    }
}
