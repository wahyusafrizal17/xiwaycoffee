<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\ExpensePaymentMethod;
use App\Models\BankMovement;
use App\Models\OperatingExpense;
use App\Services\BankAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\SeedsPosFixture;
use Tests\TestCase;

class CashierBopTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPosFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPosFixture();
    }

    public function test_cashier_can_view_and_store_bop(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('reports.expenses'))
            ->assertOk()
            ->assertSee('Bahan Baku')
            ->assertSee('Internet & Telekomunikasi')
            ->assertSee('Maintenance');

        $this->actingAs($this->cashier)
            ->post(route('reports.expenses.store'), [
                'spent_on' => now()->toDateString(),
                'category' => ExpenseCategory::Ingredients->value,
                'amount' => 50000,
                'payment_method' => 'transfer',
                'notes' => 'Tanpa bukti',
            ])
            ->assertSessionHasErrors('evidence');

        $this->actingAs($this->cashier)
            ->post(route('reports.expenses.store'), [
                'spent_on' => now()->toDateString(),
                'category' => ExpenseCategory::Ingredients->value,
                'amount' => 50000,
                'payment_method' => ExpensePaymentMethod::Cash->value,
                'notes' => 'Belanja es batu',
                'evidence' => UploadedFile::fake()->image('bukti.jpg'),
            ])
            ->assertRedirect(route('reports.expenses'));

        $this->actingAs($this->cashier)
            ->get(route('reports.expenses'))
            ->assertOk()
            ->assertSee('Lihat');

        $this->assertDatabaseHas('operating_expenses', [
            'amount' => 50000,
            'category' => 'bahan',
            'payment_method' => 'cash',
            'notes' => 'Belanja es batu',
            'user_id' => $this->cashier->id,
        ]);
    }

    public function test_admin_can_delete_bop_and_restore_the_bank_balance(): void
    {
        $this->actingAs($this->cashier)
            ->post(route('reports.expenses.store'), [
                'spent_on' => now()->toDateString(),
                'category' => ExpenseCategory::Rent->value,
                'amount' => 5000,
                'payment_method' => 'transfer',
                'notes' => 'Sewa yang salah',
                'evidence' => UploadedFile::fake()->image('bukti.jpg'),
            ])
            ->assertRedirect();

        $expense = OperatingExpense::query()->where('notes', 'Sewa yang salah')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('bank.deposits.store'), [
                'occurred_on' => now()->toDateString(),
                'amount' => 10000,
                'notes' => 'Setor setelah BOP',
            ])
            ->assertRedirect();

        $this->actingAs($this->cashier)
            ->delete(route('reports.expenses.destroy', $expense))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('reports.expenses'))
            ->assertOk()
            ->assertSee('Hapus');

        $this->actingAs($this->admin)
            ->delete(route('reports.expenses.destroy', $expense))
            ->assertRedirect();

        $this->assertDatabaseMissing('operating_expenses', ['id' => $expense->id]);
        $this->assertEquals(10000.0, app(BankAccountService::class)->balance($this->outlet->id));
        $this->assertEquals(10000.0, (float) BankMovement::query()->where('notes', 'Setor setelah BOP')->value('balance_after'));
    }

    public function test_legacy_bahan_and_wifi_labels_still_display(): void
    {
        OperatingExpense::query()->create([
            'outlet_id' => $this->outlet->id,
            'user_id' => $this->admin->id,
            'spent_on' => now()->toDateString(),
            'category' => 'bahan',
            'amount' => 100000,
            'notes' => 'Legacy bahan',
        ]);
        OperatingExpense::query()->create([
            'outlet_id' => $this->outlet->id,
            'user_id' => $this->admin->id,
            'spent_on' => now()->toDateString(),
            'category' => 'wifi',
            'amount' => 325000,
            'notes' => 'Legacy wifi',
        ]);

        $this->actingAs($this->admin)
            ->get(route('reports.expenses'))
            ->assertOk()
            ->assertSee('Bahan Baku')
            ->assertSee('Internet & Telekomunikasi')
            ->assertSee('Legacy bahan')
            ->assertSee('Legacy wifi');
    }

    public function test_new_categories_and_filter_work(): void
    {
        $this->actingAs($this->admin)
            ->post(route('reports.expenses.store'), [
                'spent_on' => now()->toDateString(),
                'category' => ExpenseCategory::Electricity->value,
                'amount' => 1000000,
                'payment_method' => 'transfer',
                'notes' => 'Tagihan listrik September 2026',
                'evidence' => UploadedFile::fake()->image('listrik.jpg'),
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post(route('reports.expenses.store'), [
                'spent_on' => now()->toDateString(),
                'category' => ExpenseCategory::Wifi->value,
                'amount' => 325000,
                'payment_method' => 'transfer',
                'evidence' => UploadedFile::fake()->image('wifi.jpg'),
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post(route('reports.expenses.store'), [
                'spent_on' => now()->toDateString(),
                'category' => ExpenseCategory::Maintenance->value,
                'amount' => 500000,
                'payment_method' => 'transfer',
                'evidence' => UploadedFile::fake()->image('maintenance.jpg'),
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->get(route('reports.expenses', ['category' => 'maintenance', 'q' => '']))
            ->assertOk()
            ->assertSee('Maintenance')
            ->assertSee(money(500000));

        $this->assertEquals(3, OperatingExpense::query()->count());
        $this->assertEquals(ExpenseCategory::Ingredients->label(), 'Bahan Baku');
        $this->assertEquals(ExpenseCategory::Wifi->label(), 'Internet & Telekomunikasi');
    }

    public function test_cashier_sees_only_their_own_bop(): void
    {
        OperatingExpense::query()->create([
            'outlet_id' => $this->outlet->id,
            'user_id' => $this->admin->id,
            'spent_on' => now()->toDateString(),
            'category' => ExpenseCategory::Rent->value,
            'amount' => 45000000,
            'notes' => 'Sewa dari admin',
        ]);
        OperatingExpense::query()->create([
            'outlet_id' => $this->outlet->id,
            'user_id' => $this->cashier->id,
            'spent_on' => now()->toDateString(),
            'category' => ExpenseCategory::Ingredients->value,
            'amount' => 25000,
            'notes' => 'Es batu kasir',
        ]);

        $this->actingAs($this->cashier)
            ->get(route('reports.expenses'))
            ->assertOk()
            ->assertSee('Es batu kasir')
            ->assertDontSee('Sewa dari admin');

        $this->actingAs($this->admin)
            ->get(route('reports.expenses'))
            ->assertOk()
            ->assertSee('Es batu kasir')
            ->assertSee('Sewa dari admin');
    }

    public function test_bop_page_filters_by_month_by_default(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 12:00:00', 'Asia/Jakarta'));
        foreach ([['2026-11-20', 'Gas November', 100000], ['2026-12-05', 'Gas Desember', 250000]] as [$date, $notes, $amount]) {
            OperatingExpense::query()->create([
                'outlet_id' => $this->outlet->id,
                'user_id' => $this->admin->id,
                'spent_on' => $date,
                'category' => ExpenseCategory::Gas->value,
                'amount' => $amount,
                'notes' => $notes,
            ]);
        }

        $this->actingAs($this->admin)
            ->get(route('reports.expenses'))
            ->assertOk()
            ->assertSee('Bulanan')
            ->assertSee('Total BOP · Desember 2026')
            ->assertSee('Gas Desember')
            ->assertDontSee('Gas November')
            ->assertSee(money(250000));

        $this->actingAs($this->admin)
            ->get(route('reports.expenses', ['period' => 'month', 'month' => '2026-11']))
            ->assertOk()
            ->assertSee('Total BOP · November 2026')
            ->assertSee('Gas November')
            ->assertDontSee('Gas Desember');

        // Link lama ?date= tetap jalan sebagai filter harian.
        $this->actingAs($this->admin)
            ->get(route('reports.expenses', ['date' => '2026-11-20']))
            ->assertOk()
            ->assertSee('Gas November')
            ->assertDontSee('Gas Desember');
    }

    public function test_cashier_cannot_open_other_reports(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('reports.sales'))
            ->assertForbidden();
    }
}
