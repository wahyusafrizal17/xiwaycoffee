<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Employee;
use App\Models\OperatingExpense;
use App\Models\OrderItem;
use Illuminate\Support\Carbon;

/**
 * Analisa BEP (break even point) cup minuman untuk dashboard.
 *
 * Rata-rata dihitung dari seluruh data sejak cafe buka, sedangkan progres BEP memakai bulan dari filter.
 */
class BepService
{
    public const DAYS_PER_MONTH = 365.25 / 12;

    public function __construct(
        protected DashboardService $dashboard,
        protected ReportService $reports,
    ) {}

    public static function operatingDays(): int
    {
        return max(1, min(31, (int) setting('bep_operating_days', 30)));
    }

    public static function bufferPercent(): float
    {
        return max(0, (float) setting('bep_buffer_percent', 20));
    }

    public function calculate(?int $outletId, array $range): array
    {
        $today = Carbon::now()->startOfDay();
        $month = Carbon::parse($range['to'])->startOfMonth();
        $monthRange = $this->dashboard->monthRange($month->format('Y-m'));
        $daysInMonth = $month->daysInMonth;
        $isCurrent = $month->isSameMonth($today);
        $elapsed = $isCurrent ? $today->day : ($month->gt($today) ? 0 : $daysInMonth);

        $averages = $this->averages($outletId, $today);
        $monthStats = $this->monthStats($outletId, $monthRange, $elapsed, $daysInMonth, $isCurrent);
        $fixed = $this->fixedCosts($outletId, $month);
        $bep = $this->breakEven($averages, $fixed['total'], $monthStats['cups'], $elapsed, $daysInMonth);
        $bep['cash_month'] = $bep['reachable'] ? (int) ceil(max(0, $fixed['cash_total'] - $averages['commission_month']) / $bep['margin']) : null;

        return [
            'month_label' => $monthRange['label'],
            'is_current' => $isCurrent,
            'elapsed' => $elapsed,
            'days_in_month' => $daysInMonth,
            'operating_days' => self::operatingDays(),
            'buffer' => self::bufferPercent(),
            'averages' => $averages,
            'month' => $monthStats,
            'fixed' => $fixed,
            'bep' => $bep,
            'bep_for_period' => $this->bepForPeriod($bep, $range),
            'cashflow' => $this->cashflow($outletId, $today),
            'suggestions' => $this->suggestions($outletId, $averages, $bep, $monthStats, $today),
            'simulator' => [
                'price' => $averages['price_per_cup'],
                'hpp' => $averages['hpp_per_cup'],
                'fixed' => $fixed['total'],
                'commission' => $averages['commission_month'],
                'operating_days' => self::operatingDays(),
                'employees' => Employee::query()
                    ->with('user')
                    ->when($outletId, fn ($q) => $q->where('outlet_id', $outletId))
                    ->where('is_active', true)
                    ->get()
                    ->map(fn (Employee $employee) => [
                        'name' => (string) $employee->user?->name,
                        'salary' => (float) array_sum($employee->payParts()),
                    ])
                    ->sortByDesc('salary')
                    ->values()
                    ->all(),
            ],
        ];
    }

    /**
     * Rata-rata sejak order lunas pertama sampai hari ini.
     */
    protected function averages(?int $outletId, Carbon $today): array
    {
        $first = (clone $this->dashboard->validOrders($outletId, ['from' => '2000-01-01', 'to' => $today->toDateString()]))->min('created_at');
        if (! $first) {
            return [
                'since' => null, 'days' => 0, 'months' => 0.0, 'estimate' => true,
                'omzet_month' => 0.0, 'cups_month' => 0.0, 'cups_day' => 0.0,
                'price_per_cup' => 0.0, 'hpp_per_cup' => 0.0, 'margin_per_cup' => 0.0,
                'commission_month' => 0.0, 'cups_per_order' => 0.0,
            ];
        }

        $since = Carbon::parse($first)->startOfDay();
        $range = ['from' => $since->toDateString(), 'to' => $today->toDateString()];
        $filters = ['outlet_id' => $outletId] + $range;
        $days = $this->dashboard->days($range);
        $months = $days / self::DAYS_PER_MONTH;

        [$drinks, $cups] = $this->dashboard->drinkSales($filters);
        $omzet = $this->dashboard->cafeSales($outletId, $range);
        $food = $this->dashboard->excludeCancelledFood($this->reports->foodSetoran($filters), $filters);
        $orders = (int) (clone $this->dashboard->validOrders($outletId, $range))->count();
        [$price, $hpp] = $this->mixAverages($outletId, $range);

        return [
            'since' => $since->toDateString(),
            'days' => $days,
            'months' => round($months, 2),
            'estimate' => $days < 30,
            'omzet_month' => round($omzet / $months, 2),
            'cups_month' => round($cups / $months, 1),
            'cups_day' => round($cups / $days, 1),
            'price_per_cup' => round($price, 2),
            'hpp_per_cup' => round($hpp, 2),
            'margin_per_cup' => round($price - $hpp, 2),
            'commission_month' => round((float) $food['commission'] / $months, 2),
            'cups_per_order' => $orders > 0 ? round($cups / $orders, 2) : 0.0,
        ];
    }

    /**
     * Harga jual dan HPP per cup rata-rata tertimbang komposisi penjualan aktual:
     * Σ(qty menu × harga/HPP resep saat ini) ÷ Σ qty. Produk bebas biaya ops (Air Mineral) tidak ikut.
     *
     * @return array{0: float, 1: float}
     */
    protected function mixAverages(?int $outletId, array $range): array
    {
        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->when($outletId, fn ($q) => $q->where('orders.outlet_id', $outletId))
            ->where('orders.created_at', '>=', wib_start($range['from']))
            ->where('orders.created_at', '<', wib_end($range['to']))
            ->whereIn('categories.name', drink_category_names())
            ->where('products.excluded_from_ops', false)
            ->selectRaw('SUM(order_items.quantity) as qty, SUM(order_items.quantity * products.price) as price, SUM(order_items.quantity * products.cost) as hpp')
            ->first();

        $qty = (float) ($rows->qty ?? 0);

        return $qty > 0 ? [(float) $rows->price / $qty, (float) $rows->hpp / $qty] : [0.0, 0.0];
    }

    protected function monthStats(?int $outletId, array $monthRange, int $elapsed, int $daysInMonth, bool $isCurrent): array
    {
        $filters = ['outlet_id' => $outletId, 'from' => $monthRange['from'], 'to' => $monthRange['to']];
        [, $cups] = $this->dashboard->drinkSales($filters);
        $omzet = $this->dashboard->cafeSales($outletId, $monthRange);
        $project = $isCurrent && $elapsed > 0 && $elapsed < $daysInMonth;

        return [
            'cups' => $cups,
            'omzet' => $omzet,
            'pace_day' => $elapsed > 0 ? round($cups / $elapsed, 1) : 0.0,
            'projected' => $project,
            'projected_cups' => $project ? round($cups / $elapsed * $daysInMonth) : $cups,
            'projected_omzet' => $project ? round($omzet / $elapsed * $daysInMonth, 2) : $omzet,
        ];
    }

    /**
     * Biaya operasional sebulan dari modul Biaya Operasional, dan yang sudah dibayar di bulan itu
     * (dicocokkan dengan catatan BOP per kategori). Barang sekali beli adalah penyusutan, bukan tagihan tunai.
     */
    public function fixedCosts(?int $outletId, Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $paidByCategory = OperatingExpense::query()
            ->when($outletId, fn ($q) => $q->where('outlet_id', $outletId))
            ->whereDate('spent_on', '>=', $start->toDateString())
            ->whereDate('spent_on', '<=', $end->toDateString())
            ->get(['category', 'amount'])
            ->groupBy(fn ($expense) => $expense->category?->value)
            ->map(fn ($rows) => (float) $rows->sum('amount'))
            ->all();

        $rows = [];
        foreach (bop_items() as $item) {
            $budget = (float) $item['monthly'];
            $paid = 0.0;
            if ($item['cash']) {
                // Pembayaran satu kategori dipakai untuk menutup biaya dengan kategori yang sama secara berurutan.
                $available = $paidByCategory[$item['category']] ?? 0.0;
                $paid = min($budget, $available);
                $paidByCategory[$item['category']] = $available - $paid;
            }

            $rows[] = [
                'label' => $item['name'],
                'period' => $item['period'],
                'cash' => $item['cash'],
                'budget' => round($budget, 2),
                'paid' => round($paid, 2),
                'unpaid' => $item['cash'] ? round(max(0, $budget - $paid), 2) : 0.0,
            ];
        }

        usort($rows, fn ($a, $b) => $b['budget'] <=> $a['budget']);

        return [
            'rows' => $rows,
            'total' => round(array_sum(array_column($rows, 'budget')), 2),
            'cash_total' => round(array_sum(array_column(array_filter($rows, fn ($row) => $row['cash']), 'budget')), 2),
            'unpaid' => round(array_sum(array_column($rows, 'unpaid')), 2),
        ];
    }

    protected function breakEven(array $averages, float $fixed, float $cups, int $elapsed, int $daysInMonth): array
    {
        $margin = $averages['margin_per_cup'];
        $base = max(0, $fixed - $averages['commission_month']);
        if ($margin <= 0) {
            return ['reachable' => false, 'margin' => $margin, 'base' => $base];
        }

        $operatingDays = self::operatingDays();
        $month = (int) ceil($base / $margin);
        $day = $month / $operatingDays;
        $expected = min($month, $day * $elapsed);
        $remainingDays = max(0, $daysInMonth - $elapsed);
        $remainingCups = max(0, $month - $cups);

        $status = match (true) {
            $cups >= $month => 'green',
            $cups >= $expected => 'yellow',
            default => 'red',
        };

        return [
            'reachable' => true,
            'margin' => $margin,
            'base' => $base,
            'month' => $month,
            'day' => round($day, 1),
            'omzet' => round($month * $averages['price_per_cup'], 2),
            'expected' => round($expected),
            'status' => $status,
            'profit' => round(max(0, $cups - $month) * $margin, 2),
            'remaining_cups' => $remainingCups,
            'remaining_days' => $remainingDays,
            'needed_per_day' => $remainingDays > 0 ? round($remainingCups / $remainingDays, 1) : null,
            // Kekurangan rata-rata cup/hari terhadap BEP (lebih realistis daripada mengejar sisa hari).
            'pace_day' => $elapsed > 0 ? round($cups / $elapsed, 1) : 0.0,
            'shortfall_per_day' => $elapsed > 0 ? round(max(0, $day - $cups / $elapsed), 1) : round($day, 1),
            'progress' => $month > 0 ? min(100, round($cups / $month * 100, 1)) : 100,
            'expected_percent' => $month > 0 ? min(100, round($expected / $month * 100, 1)) : 0,
            'target_day' => round($day * (1 + self::bufferPercent() / 100), 1),
        ];
    }

    /** Jumlah cup BEP untuk periode filter, dipakai sebagai marker di kartu target minuman. */
    protected function bepForPeriod(array $bep, array $range): ?float
    {
        if (! $bep['reachable']) {
            return null;
        }

        return match ($range['period']) {
            'month' => (float) $bep['month'],
            'year' => (float) $bep['month'] * Carbon::parse($range['to'])->month,
            default => $bep['month'] / self::operatingDays() * $this->dashboard->days($range),
        };
    }

    /**
     * Alur saldo saat ini: rekening − setoran makanan belum disetor − sisa biaya tetap bulan ini.
     */
    protected function cashflow(?int $outletId, Carbon $today): array
    {
        $balance = $this->dashboard->bankBalance($outletId);
        $setoran = $this->reports->foodSetoranBalance($outletId);
        $fixed = $this->fixedCosts($outletId, $today);
        $own = round($balance - $setoran['outstanding'], 2);
        $safe = round($own - $fixed['unpaid'], 2);

        return [
            'balance' => $balance,
            'setoran_accrued' => round($setoran['accrued'], 2),
            'setoran_settled' => $setoran['settled'],
            'setoran_outstanding' => $setoran['outstanding'],
            'own' => $own,
            'unpaid' => $fixed['unpaid'],
            'unpaid_rows' => array_values(array_filter($fixed['rows'], fn ($row) => $row['unpaid'] > 0)),
            'safe' => $safe,
            'month_label' => $today->locale('id')->translatedFormat('F Y'),
        ];
    }

    /** @return list<string> */
    protected function suggestions(?int $outletId, array $averages, array $bep, array $month, Carbon $today): array
    {
        $tips = [];
        $cups = fn ($v) => number_format($v, 1, ',', '.');

        if ($bep['reachable']) {
            $gap = $bep['day'] - $month['pace_day'];
            $tips[] = $gap > 0
                ? "Untuk BEP butuh rata-rata {$cups($bep['day'])} cup/hari, sekarang {$cups($month['pace_day'])} cup/hari. Kurang {$cups($gap)} cup/hari."
                : "Untuk BEP butuh rata-rata {$cups($bep['day'])} cup/hari, sekarang {$cups($month['pace_day'])} cup/hari. Sudah di atas BEP {$cups(-$gap)} cup/hari.";
        }

        $last30 = ['from' => $today->copy()->subDays(29)->toDateString(), 'to' => $today->toDateString()];
        $hours = $this->dashboard->arrivalHours($outletId, $last30);
        if ($hours['quiet'] && $hours['peak']) {
            $open = collect($hours['rows'])->filter(fn ($row) => $row['hour'] >= 9 && $row['hour'] <= 21);
            $typical = (float) $open->avg('avg');
            $extra = max(0, ($typical - $hours['quiet']['avg']) * $averages['cups_per_order']);
            $label = $hours['quiet']['label'].'–'.sprintf('%02d.00', $hours['quiet']['hour'] + 1);
            $tips[] = "Jam sepi {$label} rata-rata {$cups($hours['quiet']['avg'])} order/jam (30 hari terakhir). "
                ."Kalau promo di jam ini menaikkannya ke rata-rata jam lain ({$cups($typical)} order/jam), tambah sekitar {$cups($extra)} cup/hari.";
        }

        $best = $this->dashboard->topProducts($outletId, $last30, 'drink')
            ->filter(fn ($row) => (float) $row->qty >= 5)
            ->sortByDesc(fn ($row) => (float) $row->profit / (float) $row->qty)
            ->first();
        if ($best) {
            $tips[] = "Produk margin tertinggi: {$best->name} (profit ".money((float) $best->profit / (float) $best->qty).'/cup). Dorong produk ini.';
        }

        if ($bep['reachable']) {
            $tips[] = "Target harian yang disarankan: {$cups($bep['target_day'])} cup/hari (BEP + buffer ".number_format(self::bufferPercent(), 0, ',', '.').'%).';
        }

        return $tips;
    }
}
