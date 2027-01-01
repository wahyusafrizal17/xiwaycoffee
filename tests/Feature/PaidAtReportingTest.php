<?php

namespace Tests\Feature;

use App\Enums\OrderType;
use App\Models\Order;
use App\Services\DashboardService;
use App\Services\OrderService;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SeedsPosFixture;
use Tests\TestCase;

class PaidAtReportingTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPosFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPosFixture();
    }

    /** Buat order lalu hold pada $holdAt (WIB), bayar pada $payAt (WIB). */
    private function holdThenPay(string $holdAt, string $payAt): Order
    {
        $this->actingAsAtOutlet($this->cashier);
        $service = app(OrderService::class);

        $this->travelTo(Carbon::parse($holdAt, 'Asia/Jakarta'));
        $order = $service->createDraft(['outlet_id' => $this->outlet->id, 'order_type' => OrderType::Pickup->value]);
        $service->addItem($order, ['product_id' => $this->sellableProduct->id, 'quantity' => 2]);
        $order = $service->hold($order->fresh(), 'Rani');
        $this->assertNull($order->fresh()->paid_at);

        $this->travelTo(Carbon::parse($payAt, 'Asia/Jakarta'));
        $order = $service->checkout($order->fresh(), ['method' => 'cash', 'amount' => (float) $order->fresh()->grand_total, 'tendered' => 500000]);
        $this->travelBack();

        return $order->fresh();
    }

    public function test_held_order_paid_next_day_is_counted_on_payment_day(): void
    {
        $order = $this->holdThenPay('2026-12-10 21:30', '2026-12-11 10:15');

        $this->assertSame('2026-12-11', $order->paid_at->timezone('Asia/Jakarta')->toDateString());
        $this->assertSame('2026-12-10', $order->created_at->timezone('Asia/Jakarta')->toDateString());

        $dashboard = app(DashboardService::class);
        $day = fn (string $d) => ['from' => $d, 'to' => $d];
        $this->assertFalse($dashboard->validOrders($this->outlet->id, $day('2026-12-10'))->whereKey($order->id)->exists());
        $this->assertTrue($dashboard->validOrders($this->outlet->id, $day('2026-12-11'))->whereKey($order->id)->exists());

        // Laporan penjualan & omzet ikut tanggal bayar.
        $reports = app(ReportService::class);
        $stats10 = $reports->salesStats(['outlet_id' => $this->outlet->id, 'from' => '2026-12-10', 'to' => '2026-12-10']);
        $stats11 = $reports->salesStats(['outlet_id' => $this->outlet->id, 'from' => '2026-12-11', 'to' => '2026-12-11']);
        $this->assertSame(0, (int) $stats10['count']);
        $this->assertSame(1, (int) $stats11['count']);
        $this->assertEquals((float) $order->grand_total, (float) $stats11['total']);
    }

    public function test_unpaid_held_order_is_not_counted_yet(): void
    {
        $this->actingAsAtOutlet($this->cashier);
        $service = app(OrderService::class);
        $order = $service->createDraft(['outlet_id' => $this->outlet->id, 'order_type' => OrderType::Pickup->value]);
        $service->addItem($order, ['product_id' => $this->sellableProduct->id, 'quantity' => 1]);
        $service->hold($order->fresh(), 'Rani');

        $today = now('Asia/Jakarta')->toDateString();
        $this->assertFalse(app(DashboardService::class)->validOrders($this->outlet->id, ['from' => $today, 'to' => $today])->whereKey($order->id)->exists());
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_food_setoran_keeps_closed_books_by_created_date(): void
    {
        // Produk titipan mitra (punya komisi) = makanan yang disetor.
        $this->sellableProduct->update(['consignment_commission' => 2000]);

        // Tutup buku setoran 31 Des: order dibuat 31 Des, dibayar 1 Jan tetap milik Desember (sudah disetor).
        $order = $this->holdThenPay('2026-12-31 21:00', '2027-01-01 11:00');
        $reports = app(ReportService::class);

        $dec = $reports->foodSetoran(['outlet_id' => $this->outlet->id, 'from' => '2026-12-01', 'to' => '2026-12-31']);
        $jan = $reports->foodSetoran(['outlet_id' => $this->outlet->id, 'from' => '2027-01-01', 'to' => '2027-01-31']);
        $this->assertGreaterThan(0, $dec['sales'], 'order contoh harus berisi makanan');
        $this->assertEquals(0, (float) $jan['sales']);

        // Selisih bulan yang sudah tutup buku (misalnya kelebihan setor November) tidak dibawa ke Januari.
        $this->holdThenPay('2026-11-20 12:00', '2026-11-20 12:05');
        $carry = $reports->foodSetoranCarryBefore($this->outlet->id, '2027-01-01');
        $this->assertSame([], $carry['months']);
        $this->assertEquals(0.0, $carry['total']);

        // Sesudah tutup buku: ikut tanggal bayar.
        $this->holdThenPay('2027-01-31 21:00', '2027-02-01 10:00');
        $jan = $reports->foodSetoran(['outlet_id' => $this->outlet->id, 'from' => '2027-01-01', 'to' => '2027-01-31']);
        $feb = $reports->foodSetoran(['outlet_id' => $this->outlet->id, 'from' => '2027-02-01', 'to' => '2027-02-28']);
        $this->assertEquals(0, (float) $jan['sales']);
        $this->assertGreaterThan(0, (float) $feb['sales']);
    }
}
