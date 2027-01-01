<?php

namespace Tests\Feature;

use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PrinterStation;
use App\Enums\ProductType;
use App\Models\FoodSettlement;
use App\Models\Product;
use App\Services\OrderService;
use App\Services\ProfitShareService;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\SeedsPosFixture;
use Tests\TestCase;

class ProfitShareTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPosFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPosFixture();
    }

    public function test_remainder_splits_by_capital_and_last_partner_gets_the_cents(): void
    {
        $shares = (new ProfitShareService)->split(750000, config('pos.partners'));

        $this->assertSame('Wahyu', $shares[0]['name']);
        $this->assertEquals(226890.76, $shares[0]['amount']);
        $this->assertSame('Rizky', $shares[1]['name']);
        $this->assertEquals(340336.13, $shares[1]['amount']);
        $this->assertSame('Johan', $shares[2]['name']);
        $this->assertEquals(182773.11, $shares[2]['amount']);
        $this->assertEquals(750000.0, round(array_sum(array_column($shares, 'amount')), 2));
    }

    public function test_profit_report_subtracts_bop_then_splits(): void
    {
        $this->actingAsAtOutlet($this->cashier);
        $orders = app(OrderService::class);
        $order = $orders->createDraft([
            'outlet_id' => $this->outlet->id,
            'order_type' => OrderType::Pickup->value,
        ]);
        $orders->addItem($order, ['product_id' => $this->sellableProduct->id, 'quantity' => 1]);
        $order = $orders->checkout($order->fresh(), [
            'method' => PaymentMethod::Cash->value,
            'tendered' => 100000,
        ]);

        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.expenses.store'), [
                'spent_on' => now()->toDateString(),
                'category' => 'sewa',
                'amount' => 10000,
                'payment_method' => 'transfer',
                'notes' => 'Sewa bulan ini',
                'evidence' => UploadedFile::fake()->image('bukti.jpg'),
            ])
            ->assertRedirect();

        $sales = (float) $order->grand_total;
        $remainder = $sales - (float) $order->tax_amount - 10000;

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.profit', ['period' => 'today']))
            ->assertOk()
            ->assertSee('Wahyu')
            ->assertSee('Rizky')
            ->assertSee('Johan')
            ->assertSee('Sewa bulan ini');

        $summary = app(ProfitShareService::class)->summarize([
            'outlet_id' => $this->outlet->id,
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
        ]);

        $this->assertEquals($sales, $summary['sales']);
        $this->assertEquals(10000.0, $summary['bop']);
        $this->assertEquals($remainder, $summary['remainder']);
        $this->assertEquals($remainder, round(array_sum(array_column($summary['shares'], 'amount')), 2));
    }

    public function test_cashier_cannot_open_profit_share(): void
    {
        $this->actingAsAtOutlet($this->cashier)
            ->get(route('reports.profit'))
            ->assertForbidden();
    }

    public function test_food_setoran_excludes_vendor_share_from_cafe_omzet(): void
    {
        $food = Product::query()->create([
            'sku' => 'PRD-FOOD-CONS',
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

        $item = $order->items()->first();
        $this->assertEquals(2000.0, (float) $item->consignment_commission);
        $this->assertEquals(13500.0, round((float) $item->total * 0.9, 2));

        $summary = app(ProfitShareService::class)->summarize([
            'outlet_id' => $this->outlet->id,
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
        ]);

        $this->assertEquals(13500.0, $summary['food_setoran']);
        $this->assertEquals(round((float) $order->grand_total - 13500, 2), $summary['sales']);

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.setoran', ['period' => 'today']))
            ->assertOk()
            ->assertSee('Ayam Pecak');
    }

    public function test_admin_can_settle_outstanding_food_setoran(): void
    {
        $food = Product::query()->create([
            'sku' => 'PRD-FOOD-SETTLE',
            'name' => 'Ayam Pecak Settle',
            'category_id' => $this->foodCategory->id,
            'unit_id' => $this->unitPcs->id,
            'type' => ProductType::Finished,
            'price' => 15000,
            'cost' => 0,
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
        $orders->checkout($order->fresh(), [
            'method' => PaymentMethod::Cash->value,
            'tendered' => 100000,
        ]);

        $this->actingAsAtOutlet($this->cashier)
            ->post(route('reports.setoran.store'), [
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
                'settled_on' => now()->toDateString(),
                'notes' => 'Kasir tidak boleh',
            ])
            ->assertForbidden();

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.setoran'))
            ->assertOk()
            ->assertSee('Belum disetor')
            ->assertSee(money(13500));

        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.setoran.store'), [
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
                'settled_on' => now()->toDateString(),
                'notes' => 'Setoran minggu ini',
            ])
            ->assertRedirect(route('reports.setoran', [
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
            ]));

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.setoran'))
            ->assertOk()
            ->assertSee('Belum disetor')
            ->assertSee(money(0))
            ->assertSee('Setoran minggu ini');
    }

    public function test_food_setoran_can_be_recorded_for_a_date_range(): void
    {
        $food = Product::query()->create([
            'sku' => 'PRD-FOOD-RANGE',
            'name' => 'Ayam Range',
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
        foreach (['2026-09-21', '2026-09-24'] as $date) {
            $order = $orders->createDraft([
                'outlet_id' => $this->outlet->id,
                'order_type' => OrderType::Pickup->value,
            ]);
            $orders->addItem($order, ['product_id' => $food->id, 'quantity' => 1]);
            $order = $orders->checkout($order->fresh(), [
                'method' => PaymentMethod::Cash->value,
                'tendered' => 100000,
            ]);
            $order->forceFill(['created_at' => $date.' 12:00:00'])->save();
        }

        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.setoran.store'), [
                'from' => '2026-09-21',
                'to' => '2026-09-22',
                'settled_on' => '2026-09-22',
                'notes' => 'Setoran dua hari',
            ])
            ->assertRedirect();

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.setoran', ['from' => '2026-09-21', 'to' => '2026-09-24']))
            ->assertOk()
            ->assertSee('Setoran dua hari')
            ->assertSee(money(18000));

        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.setoran.store'), [
                'from' => '2026-09-21',
                'to' => '2026-09-21',
                'settled_on' => '2026-09-25',
            ])
            ->assertSessionHasErrors('from');
    }

    public function test_food_setoran_can_be_paid_in_installments(): void
    {
        $food = Product::query()->create([
            'sku' => 'PRD-FOOD-CICIL',
            'name' => 'Nasi Cicil',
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
        $orders->checkout($order->fresh(), [
            'method' => PaymentMethod::Cash->value,
            'tendered' => 100000,
        ]);

        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.setoran.store'), [
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
                'settled_on' => now()->toDateString(),
                'amount' => 20000,
            ])
            ->assertSessionHasErrors('amount');

        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.setoran.store'), [
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
                'settled_on' => now()->toDateString(),
                'amount' => 10000,
                'notes' => 'Cicilan pertama',
            ])
            ->assertRedirect();

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.setoran'))
            ->assertOk()
            ->assertSee('Cicilan pertama')
            ->assertSee('Dicicil '.money(10000), false)
            ->assertSee('sisa '.money(8000), false)
            ->assertSee(money(8000));

        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.setoran.store'), [
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
                'settled_on' => now()->toDateString(),
                'amount' => 8000,
            ])
            ->assertRedirect();

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.setoran'))
            ->assertOk()
            ->assertSee(money(0));
    }

    public function test_setoran_inside_the_period_reduces_the_remainder(): void
    {
        $food = Product::query()->create([
            'sku' => 'PRD-FOOD-WIDER',
            'name' => 'Nasi Wider',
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
        foreach (['2026-10-01', '2026-10-02'] as $date) {
            $order = $orders->createDraft([
                'outlet_id' => $this->outlet->id,
                'order_type' => OrderType::Pickup->value,
            ]);
            $orders->addItem($order, ['product_id' => $food->id, 'quantity' => 1]);
            $order = $orders->checkout($order->fresh(), [
                'method' => PaymentMethod::Cash->value,
                'tendered' => 100000,
            ]);
            $order->forceFill(['created_at' => $date.' 12:00:00'])->save();
        }

        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.setoran.store'), [
                'from' => '2026-10-01',
                'to' => '2026-10-01',
                'settled_on' => '2026-10-01',
                'amount' => 10000,
                'notes' => 'Cicilan awal',
            ])
            ->assertRedirect();

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.setoran', ['from' => '2026-10-01', 'to' => '2026-10-02']))
            ->assertOk()
            ->assertSee('Dicicil '.money(10000), false)
            ->assertSee('sisa '.money(26000), false)
            ->assertSee(money(26000));

        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.setoran.store'), [
                'from' => '2026-10-01',
                'to' => '2026-10-02',
                'settled_on' => '2026-10-02',
                'amount' => 36000,
            ])
            ->assertSessionHasErrors('amount');

        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.setoran.store'), [
                'from' => '2026-10-01',
                'to' => '2026-10-02',
                'settled_on' => '2026-10-02',
                'amount' => 26000,
            ])
            ->assertRedirect();

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.setoran', ['from' => '2026-10-01', 'to' => '2026-10-02']))
            ->assertOk()
            ->assertSee(money(0));
    }

    public function test_period_remainder_ignores_older_settlements(): void
    {
        $food = Product::query()->create([
            'sku' => 'PRD-FOOD-CAP',
            'name' => 'Nasi Cap',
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
        $orders->checkout($order->fresh(), [
            'method' => PaymentMethod::Cash->value,
            'tendered' => 100000,
        ]);

        FoodSettlement::query()->create([
            'outlet_id' => $this->outlet->id,
            'user_id' => $this->admin->id,
            'settled_on' => '2026-09-01',
            'period_from' => '2026-09-01',
            'period_to' => '2026-09-01',
            'amount' => 5000,
        ]);

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.setoran', ['period' => 'day', 'date' => now()->toDateString()]))
            ->assertOk()
            ->assertSee(money(18000));

        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.setoran.store'), [
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
                'settled_on' => now()->toDateString(),
                'amount' => 10000,
            ])
            ->assertRedirect();

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.setoran', ['period' => 'day', 'date' => now()->toDateString()]))
            ->assertOk()
            ->assertSee('Setoran periode − sudah disetor', false)
            ->assertSee(money(8000));
    }

    public function test_catalog_seeder_marks_food_as_consignment(): void
    {
        $this->seed(CatalogSeeder::class);

        $sanger = Product::query()->where('name', 'Sanger Classic')->where('is_active', true)->first();
        $this->assertNotNull($sanger);
        $this->assertFalse($sanger->is_stockable);
        $this->assertEquals(0.0, (float) $sanger->consignment_commission);

        $pecak = Product::query()->where('name', 'Ayam Pecak')->where('is_active', true)->first();
        $this->assertNotNull($pecak);
        $this->assertFalse($pecak->is_stockable);
        $this->assertEquals(2000.0, (float) $pecak->consignment_commission);
        $this->assertTrue($pecak->is_recommended === false);

        $nasi = Product::query()->where('name', 'Nasi Ayam Pecak')->where('is_active', true)->first();
        $this->assertTrue((bool) $nasi?->is_recommended);

        $mie = Product::query()->where('name', 'Mie Aceh Biasa')->where('is_active', true)->with('variants')->first();
        $this->assertEquals(['Goreng', 'Tumis', 'Kuah'], $mie?->variants->pluck('name')->all());
    }

    public function test_food_role_sees_only_food_sales(): void
    {
        $user = $this->makeUser('Irma', 'irma@test.local', 'food', [$this->outlet]);

        $this->actingAsAtOutlet($user)
            ->get(route('reports.setoran'))
            ->assertOk()
            ->assertSee('Penjualan makanan', false)
            ->assertSee('Setoran Makanan', false)
            ->assertDontSee('Catat setoran', false)
            ->assertDontSee('>POS</span>', false);

        $this->actingAsAtOutlet($user)->get(route('reports.sales'))->assertForbidden();
        $this->actingAsAtOutlet($user)->get(route('dashboard'))->assertForbidden();
        $this->actingAsAtOutlet($user)
            ->post(route('reports.setoran.store'), [
                'from' => '2026-09-01',
                'to' => '2026-09-30',
                'settled_on' => '2026-09-30',
            ])
            ->assertForbidden();

        auth()->logout();

        $this->post(route('login'), [
            'email' => 'irma@test.local',
            'password' => 'password',
        ])->assertRedirect(route('reports.setoran'));
    }
}
