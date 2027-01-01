<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Models\OperatingExpense;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SeedsPosFixture;
use Tests\TestCase;

class LabaRugiTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPosFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPosFixture();
    }

    public function test_admin_can_open_laba_rugi_and_see_real_totals(): void
    {
        $this->sellableProduct->update(['cost' => 10000, 'price' => 35000]);

        $this->actingAsAtOutlet($this->cashier);
        $orders = app(OrderService::class);
        $order = $orders->createDraft([
            'outlet_id' => $this->outlet->id,
            'order_type' => OrderType::Pickup->value,
        ]);
        $orders->addItem($order, ['product_id' => $this->sellableProduct->id, 'quantity' => 1]);
        $orders->checkout($order->fresh(), [
            'method' => PaymentMethod::Cash->value,
            'tendered' => 100000,
        ]);

        OperatingExpense::query()->create([
            'outlet_id' => $this->outlet->id,
            'user_id' => $this->admin->id,
            'spent_on' => now()->toDateString(),
            'category' => ExpenseCategory::Rent->value,
            'amount' => 5000,
            'notes' => 'Sewa test',
        ]);

        $this->actingAsAtOutlet($this->cashier)
            ->get(route('reports.laba-rugi'))
            ->assertForbidden();

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.laba-rugi', ['month' => now()->format('Y-m')]))
            ->assertOk()
            ->assertSee('Laba Rugi')
            ->assertSee('Penjualan')
            ->assertSee('HPP')
            ->assertSee('Laba kotor')
            ->assertSee('Laba bersih')
            ->assertSee('Sewa');
    }

    public function test_operational_cost_comes_from_recorded_bop_without_ingredients(): void
    {
        $month = now('Asia/Jakarta')->format('Y-m');
        $day = now('Asia/Jakarta')->toDateString();
        $expense = fn (ExpenseCategory $category, int $amount) => OperatingExpense::query()->create([
            'outlet_id' => $this->outlet->id,
            'user_id' => $this->admin->id,
            'spent_on' => $day,
            'category' => $category->value,
            'amount' => $amount,
        ]);
        $expense(ExpenseCategory::Salary, 4000000);
        $expense(ExpenseCategory::Salary, 500000);
        $expense(ExpenseCategory::Electricity, 750000);
        $expense(ExpenseCategory::Ingredients, 2000000);
        // Bulan lain tidak ikut.
        OperatingExpense::query()->create([
            'outlet_id' => $this->outlet->id, 'user_id' => $this->admin->id,
            'spent_on' => now('Asia/Jakarta')->subMonthNoOverflow()->startOfMonth()->toDateString(),
            'category' => ExpenseCategory::Rent->value, 'amount' => 999000,
        ]);

        $s = app(\App\Services\DashboardService::class)->incomeStatement($this->outlet->id, $month, false);

        $this->assertEquals(5250000, $s['operational']);
        $this->assertEquals(2000000, $s['bop_ingredients']);
        $rows = collect($s['bop_rows'])->keyBy('label');
        $this->assertEquals(4500000, $rows['Gaji']['total']);
        $this->assertSame('2 catatan', $rows['Gaji']['note']);
        $this->assertEquals(750000, $rows['Listrik']['total']);
        $this->assertFalse($rows->has('Bahan Baku'));
        // Semua kategori tampil walau 0, urutan tetap mengikuti kategori BOP; Iuran (lama) hanya kalau ada.
        $this->assertEquals(0, $rows['Sewa']['total']);
        $this->assertSame('', $rows['Sewa']['note']);
        $this->assertFalse($rows->has('Iuran'));
        $expected = collect(ExpenseCategory::cases())
            ->reject(fn ($c) => in_array($c, [ExpenseCategory::Ingredients, ExpenseCategory::Dues], true))
            ->map->label()->values()->all();
        $this->assertSame($expected, array_column($s['bop_rows'], 'label'));
        $this->assertEquals(round($s['gross_profit'] - 5250000, 2), $s['net']);

        $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.laba-rugi', ['month' => $month]))
            ->assertOk()
            ->assertSee(money(4500000))
            ->assertSee(money(5250000))
            ->assertSee('tidak dihitung di sini karena sudah masuk lewat HPP');
    }

    public function test_sidebar_has_single_bop_and_laba_rugi_link(): void
    {
        $html = $this->actingAsAtOutlet($this->admin)
            ->get(route('reports.laba-rugi'))
            ->assertOk()
            ->assertSee('Laba Rugi')
            ->assertSee('Keuangan')
            ->assertSee('Operasional')
            ->assertSee('Laporan')
            ->getContent();

        $this->assertSame(1, preg_match_all('#href="[^"]*/reports/expenses"#', $html));
        $this->assertGreaterThanOrEqual(1, preg_match_all('#/reports/laba-rugi#', $html));
        $this->assertSame(1, preg_match_all('#href="[^"]*/reports/profit"#', $html));
    }
}
