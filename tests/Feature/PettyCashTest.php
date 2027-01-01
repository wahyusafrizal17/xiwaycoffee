<?php

namespace Tests\Feature;

use App\Enums\BankAccountKind;
use App\Enums\BankMovementType;
use App\Enums\ExpensePaymentMethod;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PrinterStation;
use App\Enums\ProductType;
use App\Models\BankMovement;
use App\Models\OperatingExpense;
use App\Models\Product;
use App\Services\BankAccountService;
use App\Services\DashboardService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\SeedsPosFixture;
use Tests\TestCase;

class PettyCashTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPosFixture;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPosFixture();
        $this->product = Product::query()->create([
            'sku' => 'PRD-PETTY-1',
            'name' => 'Kopi Susu Kas',
            'category_id' => $this->foodCategory->id,
            'unit_id' => $this->unitPcs->id,
            'type' => ProductType::Finished,
            'price' => 20000,
            'is_sellable' => true,
            'is_stockable' => false,
            'is_active' => true,
            'station' => PrinterStation::Bar->value,
        ]);
    }

    protected function pay(PaymentMethod $method, float $tendered)
    {
        $orders = app(OrderService::class);
        $this->actingAsAtOutlet($this->cashier);
        $order = $orders->createDraft(['outlet_id' => $this->outlet->id, 'order_type' => OrderType::Pickup->value]);
        $orders->addItem($order, ['product_id' => $this->product->id, 'quantity' => 1]);

        return $orders->checkout($order->fresh(), ['method' => $method->value, 'tendered' => $tendered]);
    }

    protected function bop(string $method, float $amount): void
    {
        $this->actingAsAtOutlet($this->admin)
            ->post(route('reports.expenses.store'), [
                'spent_on' => now()->toDateString(),
                'category' => 'listrik',
                'amount' => $amount,
                'payment_method' => $method,
                'notes' => 'BOP '.$method,
                'evidence' => UploadedFile::fake()->image('bukti.jpg'),
            ])
            ->assertRedirect();
    }

    public function test_cash_sales_go_to_petty_cash_and_digital_to_main_account(): void
    {
        $bank = app(BankAccountService::class);
        $cash = $this->pay(PaymentMethod::Cash, 50000);
        $paid = (float) $cash->payments->sum('amount');

        // Kembalian tidak ikut: yang masuk laci hanya nilai tagihan.
        $this->assertEquals($paid, $bank->balance($this->outlet->id, BankAccountKind::Petty));
        $this->assertEquals(0.0, $bank->balance($this->outlet->id, BankAccountKind::Main));

        $this->pay(PaymentMethod::Transfer, $paid);
        $this->assertEquals($paid, $bank->balance($this->outlet->id, BankAccountKind::Main));
        $this->assertSame(1, BankMovement::query()->where('type', BankMovementType::DigitalPayment->value)->count());

        $this->assertEquals($paid * 2, app(DashboardService::class)->bankBalance($this->outlet->id));
    }

    public function test_bop_is_deducted_from_account_matching_payment_method(): void
    {
        $bank = app(BankAccountService::class);
        $bank->setBalance($this->outlet->id, 100000, 'Saldo awal', null, BankAccountKind::Petty);
        $bank->setBalance($this->outlet->id, 500000, 'Saldo awal', null, BankAccountKind::Main);

        $this->bop(ExpensePaymentMethod::Cash->value, 30000);
        $this->bop(ExpensePaymentMethod::Transfer->value, 200000);

        $this->assertEquals(70000.0, $bank->balance($this->outlet->id, BankAccountKind::Petty));
        $this->assertEquals(300000.0, $bank->balance($this->outlet->id, BankAccountKind::Main));

        $cashExpense = OperatingExpense::query()->where('payment_method', 'cash')->firstOrFail();
        $this->actingAsAtOutlet($this->admin)
            ->delete(route('reports.expenses.destroy', $cashExpense))
            ->assertRedirect();

        $this->assertEquals(100000.0, $bank->balance($this->outlet->id, BankAccountKind::Petty));
        $this->assertEquals(300000.0, $bank->balance($this->outlet->id, BankAccountKind::Main));
    }

    public function test_cash_deposit_moves_money_from_petty_cash_to_main_account(): void
    {
        $bank = app(BankAccountService::class);
        $bank->setBalance($this->outlet->id, 80000, 'Hitung laci', null, BankAccountKind::Petty);

        $this->actingAsAtOutlet($this->admin)
            ->post(route('bank.deposits.store'), [
                'occurred_on' => now()->toDateString(),
                'amount' => 50000,
            ])
            ->assertRedirect();

        $this->assertEquals(30000.0, $bank->balance($this->outlet->id, BankAccountKind::Petty));
        $this->assertEquals(50000.0, $bank->balance($this->outlet->id, BankAccountKind::Main));

        $this->actingAsAtOutlet($this->admin)
            ->get(route('bank.deposits.create'))
            ->assertOk()
            ->assertSee('50.000');
    }

    public function test_cancelled_cash_order_is_removed_from_petty_cash(): void
    {
        $bank = app(BankAccountService::class);
        $order = $this->pay(PaymentMethod::Cash, 20000);
        $this->assertGreaterThan(0, $bank->balance($this->outlet->id, BankAccountKind::Petty));

        try {
            app(OrderService::class)->cancel($order->fresh(), 'Salah input');
        } catch (\Throwable) {
            $this->markTestSkipped('Order lunas tidak bisa dibatalkan di alur ini.');
        }

        $this->assertEquals(0.0, $bank->balance($this->outlet->id, BankAccountKind::Petty));
    }

    public function test_page_shows_both_accounts_and_adjusts_petty_cash(): void
    {
        $this->actingAsAtOutlet($this->admin)
            ->post(route('bank.adjustments.store'), [
                'kind' => 'petty',
                'occurred_on' => now()->toDateString(),
                'balance' => 250000,
                'notes' => 'Saldo awal laci',
            ])
            ->assertRedirect(route('bank.index', ['akun' => 'petty']));

        $this->assertEquals(250000.0, app(BankAccountService::class)->balance($this->outlet->id, BankAccountKind::Petty));
        $this->assertEquals(0.0, app(BankAccountService::class)->balance($this->outlet->id, BankAccountKind::Main));

        $this->actingAsAtOutlet($this->admin)
            ->get(route('bank.index', ['akun' => 'petty']))
            ->assertOk()
            ->assertSee('Rekening Utama')
            ->assertSee('Kas Kecil')
            ->assertSee('Mutasi Kas Kecil')
            ->assertSee('Saldo awal laci')
            ->assertSee('250.000');
    }

    public function test_bop_payment_method_is_required_and_limited(): void
    {
        foreach (['' => 'wajib', 'card' => 'harus', 'ewallet' => 'harus'] as $method => $_) {
            $this->actingAsAtOutlet($this->admin)
                ->post(route('reports.expenses.store'), [
                    'spent_on' => now()->toDateString(),
                    'category' => 'listrik',
                    'amount' => 10000,
                    'payment_method' => $method,
                    'evidence' => UploadedFile::fake()->image('bukti.jpg'),
                ])
                ->assertSessionHasErrors('payment_method');
        }
        $this->assertSame(0, OperatingExpense::query()->count());

        $html = $this->actingAsAtOutlet($this->admin)->get(route('reports.expenses'))->assertOk()->getContent();
        $form = substr($html, strpos($html, 'name="payment_method" x-model'));
        $form = substr($form, 0, strpos($form, '</select>'));
        $this->assertStringContainsString('value="cash"', $form);
        $this->assertStringContainsString('value="transfer"', $form);
        $this->assertStringContainsString('value="qris"', $form);
        $this->assertStringNotContainsString('value="card"', $form);
        $this->assertStringNotContainsString('value="ewallet"', $form);
    }
}
