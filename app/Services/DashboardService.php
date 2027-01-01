<?php

namespace App\Services;

use App\Enums\BankAccountKind;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\TableStatus;
use App\Models\BankAccount;
use App\Models\DiningTable;
use App\Models\Employee;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(
        protected ProfitShareService $shares,
        protected ReportService $reports,
    ) {}

    /**
     * @param  array{period?: string, date?: string, month?: string, year?: string, from?: string, to?: string}  $params
     */
    public function resolveRange(array $params): array
    {
        $period = $params['period'] ?? 'day';
        if ($period === 'today') {
            $period = 'day';
        }

        $today = Carbon::now();

        return match ($period) {
            'month' => $this->monthRange($params['month'] ?? $today->format('Y-m')),
            'year' => $this->yearRange($params['year'] ?? $today->format('Y')),
            'range' => $this->customRange($params['from'] ?? null, $params['to'] ?? null),
            default => $this->dayRange($params['date'] ?? $today->toDateString()),
        };
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public function periodFilters(Request $request, string $default = 'day'): array
    {
        $period = $request->string('period')->toString();
        if ($period === 'today') {
            $period = 'day';
        }
        if ($period === 'week') {
            $period = 'range';
            $request->merge([
                'from' => $request->from ?: now()->startOfWeek()->toDateString(),
                'to' => $request->to ?: now()->toDateString(),
            ]);
        }
        if (! in_array($period, ['day', 'month', 'year', 'range'], true)) {
            $period = ($request->filled('from') && $request->filled('to')) ? 'range' : $default;
        }

        $range = $this->resolveRange([
            'period' => $period,
            'date' => $request->string('date')->toString() ?: null,
            'month' => $request->string('month')->toString() ?: null,
            'year' => $request->string('year')->toString() ?: null,
            'from' => $request->string('from')->toString() ?: null,
            'to' => $request->string('to')->toString() ?: null,
        ]);
        $filters = $request->all();
        $filters['from'] = $range['from'];
        $filters['to'] = $range['to'];
        $filters['period'] = $range['period'];

        return [$filters, $range];
    }

    public function metrics(?int $outletId, array $range): array
    {
        $filters = [
            'outlet_id' => $outletId,
            'from' => $range['from'],
            'to' => $range['to'],
        ];

        $summary = $this->shares->summarize($filters);
        $food = $this->excludeCancelledFood($this->reports->foodSetoran($filters), $filters);
        [$drinks, $drinkCups] = $this->drinkSales($filters);
        $gross = round((float) (clone $this->validOrders($outletId, $range))->sum('grand_total'), 2);
        $setoran = (float) $food['setoran'];
        $setoranPaid = $outletId
            ? $this->reports->foodSetoranPaidWithin($outletId, $range['from'], $range['to'])
            : 0.0;
        // Omzet cafe = minuman setelah diskon + komisi makanan. Setoran makanan milik mitra bukan omzet.
        $sales = round($drinks + (float) $food['commission'], 2);
        $bop = (float) $summary['bop'];

        // Operasional dan omzet bersih selalu per bulan: filter harian/range memakai bulan tanggal akhirnya.
        $opsRange = in_array($range['period'], ['month', 'year'], true)
            ? $range
            : $this->monthRange(Carbon::parse($range['to'])->format('Y-m'));
        // Satu definisi laba (periodProfit) dipakai dashboard, Laba Rugi, dan bagi hasil.
        $profit = $this->periodProfit($outletId, $opsRange['from'], $opsRange['to']);
        $opsSales = $profit['omzet'];
        $months = $profit['months'];
        $operational = $profit['operational'];
        $opsHpp = $profit['hpp'];
        $serviceFee = round((float) (clone $this->validOrders($outletId, $range))->sum('tax_amount'), 2);
        $net = $profit['net'];
        $shareBase = $net;

        $orderCount = (int) (clone $this->validOrders($outletId, $range))->count();

        $tables = DiningTable::query()
            ->when($outletId, fn ($q) => $q->where('outlet_id', $outletId))
            ->where('is_active', true);

        $paymentTotals = $this->paymentTotals($outletId, $range);
        $paymentGap = round($paymentTotals['total'] - $gross, 2);
        $drinkDailyTarget = (int) setting('drink_daily_target', 0) ?: (int) config('pos.drink_daily_target', 50);
        $days = max(1, (int) Carbon::parse($range['from'])->startOfDay()->diffInDays(Carbon::parse($range['to'])->startOfDay()) + 1);
        $drinkTarget = $drinkDailyTarget * $days;

        return [
            'period' => $range['period'],
            'from' => $range['from'],
            'to' => $range['to'],
            'label' => $range['label'],
            'gross' => $gross,
            'drinks' => $drinks,
            'food_sales' => (float) $food['sales'],
            'food_cafe' => (float) $food['commission'],
            'food_setoran' => $setoran,
            'food_setoran_paid' => $setoranPaid,
            'food_setoran_remaining' => round(max(0, $setoran - $setoranPaid), 2),
            // Total belum disetor sejak awal (sama dengan kartu Kas), termasuk kelebihan/kekurangan setor bulan lain.
            'food_setoran_outstanding' => $foodOutstanding = $outletId ? $this->reports->foodSetoranBalance($outletId)['outstanding'] : 0.0,
            'food_setoran_carry' => round($foodOutstanding - max(0, $setoran - $setoranPaid), 2),
            'sales' => $sales,
            'ops_label' => $opsRange['label'],
            'ops_sales' => $opsSales,
            'bank_balance' => $this->bankBalance($outletId),
            'bop' => $bop,
            'operational' => $operational,
            'ops_hpp' => $opsHpp,
            'ops_fixed' => $operational,
            'ops_variable' => $opsHpp,
            'expense_groups' => collect($this->recordedOperational($outletId, $opsRange['from'], $opsRange['to'])['rows'])
                ->filter(fn (array $row) => $row['total'] > 0)
                ->sortByDesc('total')
                ->map(fn (array $row) => [
                    'label' => $row['label'],
                    'amount' => $row['total'],
                    'percent' => $operational > 0 ? (int) round($row['total'] / $operational * 100) : 0,
                ])
                ->values()
                ->all(),
            'net' => $net,
            'share_base' => $shareBase,
            'shares' => $this->shares->split($shareBase, $this->shares->partners()),
            'cash' => $paymentTotals['cash'],
            'qris' => $paymentTotals['qris'],
            'other' => $paymentTotals['other'],
            'payment_total' => $paymentTotals['total'],
            'payment_gap' => $paymentGap,
            'payments_match' => abs($paymentGap) < 1,
            'orders' => $orderCount,
            'aov' => $orderCount > 0 ? $gross / $orderCount : 0,
            'service_fee' => $serviceFee,
            'drink_cups' => $drinkCups,
            'drink_daily_target' => $drinkDailyTarget,
            'drink_target' => $drinkTarget,
            'drink_target_percent' => $drinkTarget > 0 ? (int) round($drinkCups / $drinkTarget * 100) : 0,
            ...$this->dailyAverage($outletId, $range, $sales, $drinks),
            'occupied_tables' => (clone $tables)->where('status', TableStatus::Occupied->value)->count(),
            'available_tables' => (clone $tables)->where('status', TableStatus::Available->value)->count(),
        ];
    }

    /**
     * Laba rugi bulanan dengan dasar yang sama seperti dashboard:
     * omzet cafe (tanpa bagian vendor makanan) − HPP − BOP − gaji tetap − sewa ruko.
     */
    public function incomeStatement(?int $outletId, string $month, bool $withPrevious = true): array
    {
        $range = $this->monthRange($month);
        $filters = ['outlet_id' => $outletId, 'from' => $range['from'], 'to' => $range['to']];
        $rate = (float) config('pos.food_cafe_percent', 10) / 100;

        $orders = $this->validOrders($outletId, $range);
        $gross = round((float) (clone $orders)->sum('grand_total'), 2);
        $service = round((float) (clone $orders)->sum('tax_amount'), 2);
        $discount = round((float) (clone $orders)->sum('discount_amount'), 2);
        $orderCount = (int) (clone $orders)->count();
        [$drinks, $cups] = $this->drinkSales($filters);
        $food = $this->excludeCancelledFood($this->reports->foodSetoran($filters), $filters);
        $other = round($gross - $drinks - (float) $food['sales'] - $service, 2);
        $setoran = (float) $food['setoran'];
        // Satu definisi: omzet = minuman setelah diskon + komisi makanan (charge & penyesuaian bukan omzet).
        $omzet = round($drinks + (float) $food['commission'], 2);
        $costMonths = $this->costMonths($range['from'], $range['to']);

        $net = order_item_net_total_sql();
        $foodAmount = order_item_food_amount_sql();
        $categories = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('bundles', 'bundles.id', '=', 'order_items.bundle_id')
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->when($outletId, fn ($q) => $q->where('orders.outlet_id', $outletId))
            ->where('orders.paid_at', '>=', wib_start($range['from']))
            ->where('orders.paid_at', '<', wib_end($range['to']))
            ->selectRaw("COALESCE(categories.name, 'Lainnya') as name")
            ->selectRaw('SUM(order_items.quantity) as qty')
            ->selectRaw("SUM({$net}) as sales")
            ->selectRaw('SUM(order_items.quantity * COALESCE(order_items.unit_cost, products.cost, 0)) as hpp')
            ->selectRaw("SUM({$foodAmount}) as food")
            ->groupBy('categories.name')
            ->get()
            ->map(function ($row) use ($rate) {
                $sales = (float) $row->sales;
                $hpp = (float) $row->hpp;
                // Makanan titipan: bagian cafe hanya komisinya, sisanya disetor ke vendor.
                $vendor = (float) $row->food * (1 - $rate);
                $profit = $sales - $hpp - $vendor;

                return [
                    'name' => (string) $row->name,
                    'qty' => (float) $row->qty,
                    'sales' => round($sales, 2),
                    'hpp' => round($hpp, 2),
                    'consignment' => (float) $row->food > $sales / 2,
                    'profit' => round($profit, 2),
                    'margin' => $sales > 0 ? round($profit / $sales * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('sales')
            ->values()
            ->all();

        $hpp = round(array_sum(array_column($categories, 'hpp')), 2);
        $grossProfit = round($omzet - $hpp, 2);

        $bop = $this->recordedOperational($outletId, $range['from'], $range['to']);
        $bopRows = $bop['rows'];
        $operational = $bop['total'];
        $ingredientsBop = $bop['ingredients'];
        $recordedBop = $bop['recorded'];
        $netProfit = round($grossProfit - $operational, 2);

        $previous = null;
        if ($withPrevious) {
            $prevMonth = Carbon::createFromFormat('!Y-m', $range['month'])->subMonth()->format('Y-m');
            $previous = $this->incomeStatement($outletId, $prevMonth, false);
        }

        return [
            'label' => $range['label'],
            'month' => $range['month'],
            'from' => $range['from'],
            'to' => $range['to'],
            'drinks' => round($drinks, 2),
            'food_sales' => (float) $food['sales'],
            'service' => $service,
            'other' => abs($other) < 1 ? 0.0 : $other,
            'gross' => $gross,
            'discount' => $discount,
            'setoran' => $setoran,
            'commission' => (float) $food['commission'],
            'omzet' => $omzet,
            'cost_months' => $costMonths,
            'categories' => $categories,
            'hpp' => $hpp,
            'gross_profit' => $grossProfit,
            'gross_margin' => $omzet > 0 ? round($grossProfit / $omzet * 100, 1) : 0.0,
            'bop_rows' => $bopRows,
            'bop_recorded' => $recordedBop,
            'bop_ingredients' => $ingredientsBop,
            'operational' => $operational,
            'net' => $netProfit,
            'net_margin' => $omzet > 0 ? round($netProfit / $omzet * 100, 1) : 0.0,
            'status' => $netProfit > 0 ? 'Laba' : ($netProfit < 0 ? 'Rugi' : 'Impas'),
            'orders' => $orderCount,
            'aov' => $orderCount > 0 ? round($gross / $orderCount, 2) : 0.0,
            'cups' => $cups,
            'previous' => $previous,
        ];
    }

    /**
     * Omzet rata-rata per hari. Filter harian memakai awal bulan s.d. tanggal itu, supaya ada pembanding.
     */
    protected function dailyAverage(?int $outletId, array $range, float $sales, float $drinks): array
    {
        $avgRange = $range;
        if ($range['period'] === 'day') {
            $avgRange = [
                'period' => 'range',
                'from' => Carbon::parse($range['to'])->startOfMonth()->toDateString(),
                'to' => $range['to'],
            ];
            $sales = $this->cafeSales($outletId, $avgRange);
            [$drinks] = $this->drinkSales(['outlet_id' => $outletId, 'from' => $avgRange['from'], 'to' => $avgRange['to']]);
        }
        $days = $this->days($avgRange);

        return [
            'avg_days' => $days,
            'avg_from' => $avgRange['from'],
            'avg_to' => $avgRange['to'],
            'avg_sales' => round($sales / $days, 2),
            'avg_drinks' => round($drinks / $days, 2),
        ];
    }

    /** Jam tutup cafe (WIB), dipakai untuk menghitung sisa waktu mengejar target harian. */
    public const CLOSING_HOUR = 22;

    /**
     * Target cup minuman hari ini (WIB) untuk kasir: BEP per hari bulan berjalan, tidak ikut filter periode.
     * Bila BEP tidak bisa dihitung (harga di bawah HPP atau belum ada data), pakai target minuman bawaan.
     */
    public function todayTarget(?int $outletId): array
    {
        $now = Carbon::now('Asia/Jakarta');
        $today = $now->toDateString();
        [, $cups] = $this->drinkSales(['outlet_id' => $outletId, 'from' => $today, 'to' => $today]);
        $manual = (int) setting('drink_daily_target', 0);
        $bep = $manual > 0 ? null : app(BepService::class)->calculate($outletId, $this->monthRange($now->format('Y-m')))['bep'];
        $fromBep = $bep && $bep['reachable'] && $bep['day'] > 0;
        $target = match (true) {
            $manual > 0 => $manual,
            $fromBep => (int) ceil($bep['day']),
            default => (int) config('pos.drink_daily_target', 50),
        };
        $remaining = max(0, $target - (int) $cups);
        $hoursLeft = max(0, round(self::CLOSING_HOUR - ($now->hour + $now->minute / 60), 1));

        return [
            'date_label' => $now->locale('id')->translatedFormat('l, d F Y'),
            'from_bep' => $fromBep,
            'cups' => (int) $cups,
            'target' => $target,
            'remaining' => $remaining,
            'percent' => $target > 0 ? min(100, (int) round($cups / $target * 100)) : 100,
            'reached' => $remaining === 0,
            'hours_left' => $hoursLeft,
            'per_hour' => $remaining > 0 && $hoursLeft > 0 ? (int) ceil($remaining / $hoursLeft) : null,
            'closing' => sprintf('%02d.00', self::CLOSING_HOUR),
        ];
    }

    /** Omzet cafe: semua order lunas dikurangi setoran makanan. */
    public function cafeSales(?int $outletId, array $range): float
    {
        $filters = ['outlet_id' => $outletId, 'from' => $range['from'], 'to' => $range['to']];
        $food = $this->excludeCancelledFood($this->reports->foodSetoran($filters), $filters);
        $gross = (float) (clone $this->validOrders($outletId, $range))->sum('grand_total');

        return round($gross - (float) $food['setoran'], 2);
    }

    /** Total saldo Rekening Utama + Kas Kecil saat ini, sama dengan halaman Keuangan → Rekening. */
    public function bankBalance(?int $outletId): float
    {
        $bank = app(BankAccountService::class);
        $outlets = $outletId ? [$outletId] : BankAccount::query()->distinct()->pluck('outlet_id')->all();
        $total = 0.0;
        foreach ($outlets as $id) {
            foreach (BankAccountKind::cases() as $kind) {
                $total += $bank->balance((int) $id, $kind);
            }
        }

        return round($total, 2);
    }

    /**
     * Gaji bulanan karyawan aktif.
     */
    public function fixedSalary(?int $outletId, array $range): float
    {
        $monthly = Employee::query()
            ->when($outletId, fn ($q) => $q->where('outlet_id', $outletId))
            ->where('is_active', true)
            ->get()
            ->sum(fn (Employee $employee) => array_sum($employee->payParts()));

        return round($monthly * $this->months($range), 2);
    }

    /**
     * Jumlah bulan biaya tetap: bulanan penuh, tahunan per bulan berjalan, harian/range prorata kalender.
     */
    protected function months(array $range): float
    {
        $from = Carbon::parse($range['from']);
        $to = Carbon::parse($range['to']);

        return match ($range['period']) {
            'month' => 1,
            'year' => $to->month,
            default => ($from->diffInDays($to) + 1) / $from->daysInMonth,
        };
    }

    /**
     * Laba/rugi bersih periode (tanggal WIB):
     * omzet (minuman setelah diskon + komisi makanan) − HPP snapshot − biaya operasional dari catatan BOP.
     *
     * @return array{omzet: float, drinks: float, commission: float, hpp: float, months: float, operational_month: float, operational: float, net: float}
     */
    /**
     * Biaya operasional = catatan di halaman BOP pada periode (tanggal WIB), kecuali Bahan Baku
     * (bahan baku sudah masuk lewat HPP resep, supaya tidak terhitung dua kali).
     * Satu sumber untuk Laba Rugi, dashboard, dan bagi hasil.
     *
     * @return array{rows: list<array{label: string, total: float, note: string}>, total: float, ingredients: float, recorded: float}
     */
    public function recordedOperational(?int $outletId, string $from, string $to): array
    {
        $expenses = \App\Models\OperatingExpense::query()
            ->when($outletId, fn ($q) => $q->where('outlet_id', $outletId))
            ->whereDate('spent_on', '>=', $from)
            ->whereDate('spent_on', '<=', $to)
            ->get(['category', 'amount']);
        $isIngredient = fn ($expense) => $expense->category === \App\Enums\ExpenseCategory::Ingredients;

        // Semua kategori tampil (walau 0) dengan urutan tetap, supaya periode yang dibandingkan sejajar.
        // Iuran (kategori lama) hanya tampil kalau ada catatannya.
        $byCategory = $expenses->reject($isIngredient)->groupBy(fn ($expense) => $expense->category?->value ?? \App\Enums\ExpenseCategory::Other->value);
        $rows = collect(\App\Enums\ExpenseCategory::cases())
            ->reject(fn ($category) => $category === \App\Enums\ExpenseCategory::Ingredients)
            ->map(function ($category) use ($byCategory) {
                $group = $byCategory->get($category->value, collect());

                return [
                    'label' => $category->label(),
                    'total' => round((float) $group->sum('amount'), 2),
                    'note' => $group->count() ? $group->count().' catatan' : '',
                ];
            })
            ->reject(fn (array $row) => $row['total'] == 0 && $row['label'] === \App\Enums\ExpenseCategory::Dues->label())
            ->values()
            ->all();

        return [
            'rows' => $rows,
            'total' => round(array_sum(array_column($rows, 'total')), 2),
            'ingredients' => round((float) $expenses->filter($isIngredient)->sum('amount'), 2),
            'recorded' => round((float) $expenses->sum('amount'), 2),
        ];
    }

    public function periodProfit(?int $outletId, string $from, string $to): array
    {
        $filters = ['outlet_id' => $outletId, 'from' => $from, 'to' => $to];
        [$drinks] = $this->drinkSales($filters);
        $commission = (float) $this->excludeCancelledFood($this->reports->foodSetoran($filters), $filters)['commission'];
        $omzet = round($drinks + $commission, 2);
        $hpp = $this->salesHpp($outletId, ['from' => $from, 'to' => $to]);
        // Anggaran bulanan (menu HPP & Biaya) hanya untuk proyeksi; biaya yang dihitung = catatan BOP.
        $monthly = (float) array_sum(array_column(bop_items(), 'monthly'));
        $months = $this->costMonths($from, $to);
        $operational = $this->recordedOperational($outletId, $from, $to)['total'];

        return [
            'omzet' => $omzet,
            'drinks' => round($drinks, 2),
            'commission' => round($commission, 2),
            'hpp' => $hpp,
            'months' => $months,
            'operational_month' => round($monthly, 2),
            'operational' => $operational,
            'net' => round($omzet - $hpp - $operational, 2),
        ];
    }

    /**
     * Porsi bulan biaya operasional: tiap bulan dihitung hari pada periode ÷ jumlah hari bulan itu.
     * Bulan penuh = 1; bulan berjalan s/d hari ini = hari berjalan ÷ jumlah hari.
     */
    public function costMonths(string $from, string $to): float
    {
        $cursor = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();
        $months = 0.0;
        while ($cursor->lte($end)) {
            $segmentEnd = $cursor->copy()->endOfMonth()->startOfDay()->min($end);
            $months += ($cursor->diffInDays($segmentEnd) + 1) / $cursor->daysInMonth;
            $cursor = $segmentEnd->copy()->addDay();
        }

        return $months;
    }

    /** Toleransi status BEP: laba/rugi dalam ±2% dari total biaya dianggap impas. */
    public const BEP_TOLERANCE = 0.02;

    /**
     * Data dashboard utama (5 bagian): status bulan, progres BEP, kas, menu, bagi hasil/rugi.
     */
    public function overview(?int $outletId, array $range): array
    {
        $now = Carbon::now('Asia/Jakarta')->startOfDay();
        $month = Carbon::parse($range['to'])->startOfMonth();
        $monthRange = $this->monthRange($month->format('Y-m'));
        $daysInMonth = $month->daysInMonth;
        $isCurrent = $month->isSameMonth($now);
        $elapsed = $isCurrent ? $now->day : ($month->gt($now) ? 0 : $daysInMonth);

        $profit = $this->periodProfit($outletId, $monthRange['from'], $monthRange['to']);
        $totalCost = round($profit['hpp'] + $profit['operational'], 2);
        $net = $profit['net'];
        $projection = match (true) {
            $elapsed === 0 => null,
            // Biaya ops akhir bulan: catatan BOP sejauh ini, atau anggaran bulanan bila catatan belum sampai anggaran.
            $isCurrent && $elapsed < $daysInMonth => round(($profit['omzet'] - $profit['hpp']) / $elapsed * $daysInMonth - max($profit['operational'], $profit['operational_month']), 2),
            default => $net,
        };
        $tolerance = max(1, $totalCost * self::BEP_TOLERANCE);
        $status = abs($net) <= $tolerance ? 'bep' : ($net > 0 ? 'untung' : 'rugi');

        $bep = app(BepService::class)->calculate($outletId, $monthRange);
        $cash = $bep['cashflow'];
        $gross = round((float) (clone $this->validOrders($outletId, $monthRange))->sum('grand_total'), 2);
        $payments = $this->paymentTotals($outletId, $monthRange);
        $partners = $this->shares->partners();

        return [
            'month_label' => $monthRange['label'],
            'from' => $monthRange['from'],
            'to' => $monthRange['to'],
            'is_current' => $isCurrent,
            'elapsed' => $elapsed,
            'days_in_month' => $daysInMonth,
            'profit' => $profit,
            'total_cost' => $totalCost,
            'net' => $net,
            'projection' => $projection,
            'status' => $status,
            'orders' => (int) (clone $this->validOrders($outletId, $monthRange))->count(),
            'cups' => (int) $bep['month']['cups'],
            'bep' => $bep['bep'],
            'averages' => $bep['averages'],
            'cash' => $cash,
            'payment_gap' => round($payments['total'] - $gross, 2),
            'gross' => $gross,
            'payment_total' => $payments['total'],
            'menus' => $this->menuPerformance($outletId, $monthRange, 10),
            'hours' => $this->arrivalHours($outletId, $monthRange),
            'shares' => $this->shares->split($net, $partners),
            'shares_payable' => $net > 0 && $cash['safe'] > 0,
        ];
    }

    /**
     * Data dashboard makanan (bulanan): pendapatan, komisi cafe, setoran ke mitra (termasuk kelebihan/tunggakan
     * bulan lain), angka hari ini, tren 14 hari, dan menu terlaris/paling sepi.
     */
    public function foodOverview(?int $outletId, array $range): array
    {
        $now = Carbon::now('Asia/Jakarta')->startOfDay();
        $today = $now->toDateString();
        $month = Carbon::parse($range['to'])->startOfMonth();
        $monthRange = $this->monthRange($month->format('Y-m'));
        $elapsed = $month->isSameMonth($now) ? $now->day : ($month->gt($now) ? 0 : $month->daysInMonth);
        $filters = ['outlet_id' => $outletId, 'from' => $monthRange['from'], 'to' => $monthRange['to']];
        $rate = (float) config('pos.food_cafe_percent', 10) / 100;

        $food = $this->excludeCancelledFood($this->reports->foodSetoran($filters), $filters);
        $paid = $outletId ? $this->reports->foodSetoranPaidWithin($outletId, $monthRange['from'], $monthRange['to']) : 0.0;
        $remaining = round(max(0, (float) $food['setoran'] - $paid), 2);
        $outstanding = $outletId ? (float) $this->reports->foodSetoranBalance($outletId)['outstanding'] : $remaining;

        $menus = $this->foodMenus($outletId, $monthRange);
        $todayMenus = $this->foodMenus($outletId, ['from' => $today, 'to' => $today]);
        $portions = (float) $menus->sum('qty');
        $top = $menus->sortBy([['qty', 'desc'], ['sales', 'desc']])->take(5)->values();
        $pool = $menus->count() > 10 ? $menus->reject(fn ($row) => $top->contains('name', $row['name'])) : $menus;

        return [
            'month_label' => $monthRange['label'],
            'from' => $monthRange['from'],
            'to' => $monthRange['to'],
            'elapsed' => $elapsed,
            'rate' => $rate,
            'sales' => round((float) $food['sales'], 2),
            'commission' => round((float) $food['commission'], 2),
            'setoran' => round((float) $food['setoran'], 2),
            'paid' => $paid,
            'remaining' => $remaining,
            'outstanding' => round($outstanding, 2),
            'carry' => round($outstanding - $remaining, 2),
            'portions' => $portions,
            'pace' => $elapsed > 0 ? round($portions / $elapsed, 1) : 0.0,
            'today_portions' => (float) $todayMenus->sum('qty'),
            'today_sales' => round((float) $todayMenus->sum('sales'), 2),
            'trend' => $this->kindTrend($outletId, Carbon::parse($monthRange['to'])->subDays(13)->toDateString(), $monthRange['to'], 'food'),
            'top' => $top->all(),
            'bottom' => $pool->sortBy([['qty', 'asc'], ['name', 'asc']])->take(5)->values()->all(),
        ];
    }

    /**
     * Menu makanan titipan (termasuk yang tidak terjual): qty, penjualan, bagian mitra, dan komisi cafe.
     */
    protected function foodMenus(?int $outletId, array $range)
    {
        $amount = order_item_food_amount_sql();
        $rate = (float) config('pos.food_cafe_percent', 10) / 100;
        $sold = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('bundles', 'bundles.id', '=', 'order_items.bundle_id')
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->when($outletId, fn ($q) => $q->where('orders.outlet_id', $outletId))
            ->where('orders.paid_at', '>=', wib_start($range['from']))
            ->where('orders.paid_at', '<', wib_end($range['to']))
            ->whereRaw("({$amount}) > 0")
            ->groupBy('order_items.product_id', 'order_items.name')
            ->selectRaw("order_items.product_id, order_items.name, SUM(order_items.quantity) as qty, SUM({$amount}) as sales")
            ->get();

        $byProduct = $sold->groupBy('product_id');
        $catalog = Product::query()
            ->where('is_sellable', true)
            ->where('is_active', true)
            ->where('consignment_commission', '>', 0)
            ->orderBy('name')
            ->get(['id', 'name']);

        $rows = $catalog->map(function (Product $menu) use ($byProduct, $rate) {
            $items = $byProduct->get($menu->id, collect());
            $sales = round((float) $items->sum('sales'), 2);

            return ['name' => $menu->name, 'qty' => (float) $items->sum('qty'), 'sales' => $sales, 'commission' => round($sales * $rate, 2), 'setoran' => round($sales * (1 - $rate), 2)];
        });
        // Item terjual dari produk yang sudah tidak aktif tetap dihitung.
        $orphans = $sold->reject(fn ($row) => $catalog->contains('id', $row->product_id))
            ->map(fn ($row) => ['name' => (string) $row->name, 'qty' => (float) $row->qty, 'sales' => round((float) $row->sales, 2), 'commission' => round((float) $row->sales * $rate, 2), 'setoran' => round((float) $row->sales * (1 - $rate), 2)]);

        return $rows->concat($orphans)->values();
    }

    /**
     * Data dashboard kasir: target cup hari ini, ringkasan hari ini, progres cup bulan ini,
     * menu terlaris/paling sepi (qty saja), pembayaran hari ini, dan jam ramai. Tanpa data keuangan.
     */
    public function cashierOverview(?int $outletId, array $range): array
    {
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $todayRange = ['from' => $today, 'to' => $today];
        $month = Carbon::parse($range['to'])->startOfMonth();
        $monthRange = $this->monthRange($month->format('Y-m'));
        $now = Carbon::now('Asia/Jakarta')->startOfDay();
        $elapsed = $month->isSameMonth($now) ? $now->day : ($month->gt($now) ? 0 : $month->daysInMonth);

        [$todayDrinks] = $this->drinkSales(['outlet_id' => $outletId] + $todayRange);
        [, $monthCups] = $this->drinkSales(['outlet_id' => $outletId, 'from' => $monthRange['from'], 'to' => $monthRange['to']]);
        $target = $this->todayTarget($outletId);
        $menus = $this->menuPerformance($outletId, $monthRange);
        $strip = fn (array $rows) => array_map(fn ($row) => ['name' => $row['name'], 'qty' => $row['qty']], $rows);

        return [
            'target' => $target,
            'today' => [
                'orders' => (int) (clone $this->validOrders($outletId, $todayRange))->count(),
                'cups' => $target['cups'],
                'drinks' => round($todayDrinks, 2),
                'payments' => $this->paymentTotals($outletId, $todayRange),
            ],
            'month_label' => $monthRange['label'],
            'month_cups' => (int) $monthCups,
            'month_pace' => $elapsed > 0 ? round($monthCups / $elapsed, 1) : 0.0,
            'month_target' => $target['target'] * max(1, $elapsed),
            'elapsed' => $elapsed,
            'top' => $strip($menus['top']),
            'bottom' => $strip($menus['bottom']),
            'hours' => $this->arrivalHours($outletId, ['from' => Carbon::parse($today)->subDays(29)->toDateString(), 'to' => $today]),
        ];
    }

    /**
     * Performa menu minuman pada periode (termasuk yang tidak terjual): qty, omzet, laba kotor, margin,
     * dan laba bersih per gelas saat ini (harga − HPP resep − biaya ops per gelas).
     *
     * @return array{top: list<array>, bottom: list<array>, rows: list<array>}
     */
    public function menuPerformance(?int $outletId, array $range, int $limit = 5): array
    {
        $net = order_item_net_total_sql();
        $sold = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->when($outletId, fn ($q) => $q->where('orders.outlet_id', $outletId))
            ->where('orders.paid_at', '>=', wib_start($range['from']))
            ->where('orders.paid_at', '<', wib_end($range['to']))
            ->whereNotNull('order_items.product_id')
            ->groupBy('order_items.product_id')
            ->selectRaw("order_items.product_id, SUM(order_items.quantity) as qty, SUM({$net}) as omzet, SUM(order_items.quantity * COALESCE(order_items.unit_cost, products.cost, 0)) as hpp")
            ->get()
            ->keyBy('product_id');

        $perCup = collect(app(HppService::class)->summary())->keyBy(fn ($row) => $row['product']->id);
        $rows = app(HppService::class)->drinkMenus()
            ->filter(fn ($menu) => $menu->is_active)
            ->map(function ($menu) use ($sold, $perCup) {
                $row = $sold->get($menu->id);
                $omzet = round((float) ($row->omzet ?? 0), 2);
                $gross = round($omzet - (float) ($row->hpp ?? 0), 2);

                return [
                    'name' => $menu->name,
                    'qty' => (float) ($row->qty ?? 0),
                    'omzet' => $omzet,
                    'gross_profit' => $gross,
                    'margin' => $omzet > 0 ? round($gross / $omzet * 100, 1) : null,
                    'net_per_cup' => $perCup->get($menu->id)['net'] ?? null,
                ];
            })
            ->values();

        $top = $rows->sortBy([['qty', 'desc'], ['omzet', 'desc']])->take($limit)->values();
        // Menu sedikit (≤ 10): daftar paling sepi boleh beririsan dengan terlaris supaya tidak kosong.
        $pool = $rows->count() > 10 ? $rows->reject(fn ($row) => $top->contains('name', $row['name'])) : $rows;
        $bottom = $pool->sortBy([['qty', 'asc'], ['name', 'asc']])->take(5)->values();

        return ['top' => $top->all(), 'bottom' => $bottom->all(), 'rows' => $rows->all()];
    }

    /** HPP terjual (snapshot per order item) pada periode. */
    public function salesHpp(?int $outletId, array $range): float
    {
        return round((float) OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->when($outletId, fn ($q) => $q->where('orders.outlet_id', $outletId))
            ->where('orders.paid_at', '>=', wib_start($range['from']))
            ->where('orders.paid_at', '<', wib_end($range['to']))
            ->selectRaw('COALESCE(SUM(order_items.quantity * COALESCE(order_items.unit_cost, products.cost, 0)), 0) as total')
            ->value('total'), 2);
    }

    public function charts(?int $outletId, array $range, string $tab = 'cafe'): array
    {
        // 14 hari (WIB) sampai tanggal akhir filter, supaya bulan lalu juga punya grafik.
        $trendTo = Carbon::parse($range['to'])->toDateString();
        $trendFrom = Carbon::parse($trendTo)->subDays(13)->toDateString();

        return [
            'sales_trend' => $this->kindTrend($outletId, $trendFrom, $trendTo, $tab === 'food' ? 'food' : 'drink'),
            'top_drinks' => $this->topProducts($outletId, $range, 'drink'),
            'top_food' => $this->topProducts($outletId, $range, 'food'),
            'arrival_sources' => $this->arrivalSources($outletId, $range),
            'arrival_hours' => $this->arrivalHours($outletId, $range),
        ];
    }

    /**
     * Rata-rata order lunas per jam (WIB) per hari pada periode, plus jam paling ramai dan sepi.
     *
     * @return array{rows: list<array{hour: int, label: string, avg: float}>, days: int, peak: ?array, quiet: ?array}
     */
    public function arrivalHours(?int $outletId, array $range): array
    {
        $counts = array_fill(0, 24, 0);
        foreach ((clone $this->validOrders($outletId, $range))->pluck('created_at') as $at) {
            $counts[(int) Carbon::parse($at)->timezone('Asia/Jakarta')->format('G')]++;
        }

        $days = $this->days($range);
        $open = array_keys(array_filter($counts, fn ($count) => round($count / $days, 1) > 0));
        // Tampilkan jam buka (09-22) dan jam lain yang rutin ada order, bukan order nyasar tengah malam.
        $first = min([9, ...$open]);
        $last = max([21, ...$open]);

        $rows = [];
        for ($hour = $first; $hour <= $last; $hour++) {
            $rows[] = [
                'hour' => $hour,
                'label' => sprintf('%02d.00', $hour),
                'avg' => round($counts[$hour] / $days, 1),
            ];
        }

        $busy = collect($rows)->filter(fn ($row) => $row['avg'] > 0);
        $window = collect($rows)->filter(fn ($row) => $row['hour'] >= 9 && $row['hour'] <= 21);

        return [
            'rows' => $rows,
            'days' => $days,
            'peak' => $busy->sortByDesc('avg')->first(),
            'quiet' => $busy->isEmpty() ? null : $window->sortBy('avg')->first(),
        ];
    }

    public function days(array $range): int
    {
        return max(1, (int) Carbon::parse($range['from'])->startOfDay()->diffInDays(Carbon::parse($range['to'])->startOfDay()) + 1);
    }

    /**
     * Omzet harian minuman atau makanan, setelah diskon, sama dengan kartu pendapatan.
     */
    protected function kindTrend(?int $outletId, string $from, string $to, string $kind)
    {
        $amount = $kind === 'drink' ? order_item_drink_amount_sql() : order_item_food_amount_sql();

        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('bundles', 'bundles.id', '=', 'order_items.bundle_id')
            ->when($outletId, fn ($q) => $q->where('orders.outlet_id', $outletId))
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->where('orders.paid_at', '>=', wib_start($from))
            ->where('orders.paid_at', '<', wib_end($to))
            ->selectRaw("orders.paid_at as at, ({$amount}) as amount")
            ->get();

        // Dikelompokkan per tanggal WIB, bukan tanggal UTC di database.
        return $rows
            ->groupBy(fn ($row) => Carbon::parse($row->at, 'UTC')->timezone('Asia/Jakarta')->toDateString())
            ->map(fn ($day, $date) => (object) ['d' => $date, 'total' => round((float) $day->sum('amount'), 2)])
            ->sortKeys()
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, object{name: string, qty: float|int, total: float|int, profit: float|int}>
     */
    public function topProducts(?int $outletId, array $range, string $kind)
    {
        $net = order_item_net_total_sql();
        $drinkNames = collect(drink_category_names())
            ->map(fn (string $name) => "'".str_replace("'", "''", $name)."'")
            ->implode(', ');

        $lines = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->when($outletId, fn ($q) => $q->where('orders.outlet_id', $outletId))
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.paid_at', '>=', wib_start($range['from']))
            ->where('orders.paid_at', '<', wib_end($range['to']))
            ->when($kind === 'drink', fn ($q) => $q->whereRaw("categories.name IN ({$drinkNames})"))
            ->when($kind === 'food', fn ($q) => $q->where(function ($q) use ($drinkNames) {
                $q->whereNull('categories.name')->orWhereRaw("categories.name NOT IN ({$drinkNames})");
            }))
            ->selectRaw("order_items.name as name, order_items.quantity as qty, ({$net}) as line_total, order_items.quantity * COALESCE(order_items.unit_cost, products.cost, 0) as line_cost");

        return DB::query()
            ->fromSub($lines, 'lines')
            ->selectRaw('name, SUM(qty) as qty, SUM(line_total) as total, SUM(line_total) - SUM(line_cost) as profit')
            ->groupBy('name')
            ->orderByDesc('qty')
            ->get();
    }

    /**
     * @return list<array{key: string, label: string, qty: int, percent: int}>
     */
    protected function arrivalSources(?int $outletId, array $range): array
    {
        $rows = Order::query()
            ->when($outletId, fn ($q) => $q->where('outlet_id', $outletId))
            ->where('payment_status', PaymentStatus::Paid->value)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('paid_at', '>=', wib_start($range['from']))
            ->where('paid_at', '<', wib_end($range['to']))
            ->whereNotNull('arrival_source')
            ->where('arrival_source', '!=', '')
            ->selectRaw('arrival_source, COUNT(*) as qty')
            ->groupBy('arrival_source')
            ->orderByDesc('qty')
            ->orderBy('arrival_source')
            ->get();

        $total = (int) $rows->sum('qty');
        $labels = config('pos.arrival_sources', []);

        return $rows->map(fn ($row) => [
            'key' => (string) $row->arrival_source,
            'label' => $labels[$row->arrival_source] ?? (string) $row->arrival_source,
            'qty' => (int) $row->qty,
            'percent' => $total > 0 ? (int) round($row->qty / $total * 100) : 0,
        ])->all();
    }

    /**
     * @return array{cash: float, qris: float, other: float, total: float}
     */
    protected function paymentTotals(?int $outletId, array $range): array
    {
        $rows = DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->when($outletId, fn ($q) => $q->where('orders.outlet_id', $outletId))
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->where('orders.paid_at', '>=', wib_start($range['from']))
            ->where('orders.paid_at', '<', wib_end($range['to']))
            ->selectRaw('payments.method, SUM(payments.amount) as total')
            ->groupBy('payments.method')
            ->pluck('total', 'method');

        $cash = (float) ($rows['cash'] ?? 0);
        $qris = (float) ($rows['qris'] ?? 0);
        $total = round((float) $rows->sum(), 2);

        return [
            'cash' => $cash,
            'qris' => $qris,
            'other' => round($total - $cash - $qris, 2),
            'total' => $total,
        ];
    }

    /**
     * Order lunas yang tidak dibatalkan, menurut tanggal bayar (paid_at) — sama dengan kartu lain.
     */
    public function validOrders(?int $outletId, array $range)
    {
        return Order::query()
            ->when($outletId, fn ($q) => $q->where('outlet_id', $outletId))
            ->where('payment_status', PaymentStatus::Paid->value)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('paid_at', '>=', wib_start($range['from']))
            ->where('paid_at', '<', wib_end($range['to']));
    }

    /**
     * @param  array{sales: float, commission: float, setoran: float, rows: mixed}  $food
     * @return array{sales: float, commission: float, setoran: float, rows: mixed}
     */
    public function excludeCancelledFood(array $food, array $filters): array
    {
        // Order batal sudah dikecualikan langsung di ReportService::foodSetoran; dipertahankan agar pemanggil lama tetap jalan.
        return $food;
    }

    /**
     * @return array{0: float, 1: float}
     */
    public function drinkSales(array $filters): array
    {
        $row = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('bundles', 'bundles.id', '=', 'order_items.bundle_id')
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->when(filled($filters['outlet_id'] ?? null), fn ($q) => $q->where('orders.outlet_id', $filters['outlet_id']))
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->where('orders.paid_at', '>=', wib_start($filters['from'])))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->where('orders.paid_at', '<', wib_end($filters['to'])))
            ->selectRaw('COALESCE(SUM('.order_item_drink_amount_sql().'), 0) as sales, COALESCE(SUM('.order_item_drink_cups_sql().'), 0) as cups')
            ->first();

        return [(float) $row->sales, (float) $row->cups];
    }

    /**
     * @return array{period: string, from: string, to: string, label: string, date?: string, month?: string, year?: string}
     */
    protected function dayRange(string $date): array
    {
        $day = Carbon::parse($date)->startOfDay();

        return [
            'period' => 'day',
            'from' => $day->toDateString(),
            'to' => $day->toDateString(),
            'date' => $day->toDateString(),
            'label' => $day->locale('id')->translatedFormat('d F Y'),
        ];
    }

    /**
     * @return array{period: string, from: string, to: string, label: string, month: string}
     */
    public function monthRange(string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = (clone $start)->endOfMonth();
        if ($end->isFuture()) {
            $end = Carbon::now()->startOfDay();
        }

        return [
            'period' => 'month',
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'month' => $start->format('Y-m'),
            'label' => $start->locale('id')->translatedFormat('F Y'),
        ];
    }

    /**
     * @return array{period: string, from: string, to: string, label: string, year: string}
     */
    protected function yearRange(string $year): array
    {
        $y = (int) $year;
        $start = Carbon::create($y, 1, 1)->startOfDay();
        $end = Carbon::create($y, 12, 31)->startOfDay();
        if ($end->isFuture()) {
            $end = Carbon::now()->startOfDay();
        }

        return [
            'period' => 'year',
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'year' => (string) $y,
            'label' => 'Tahun '.$y,
        ];
    }

    /**
     * @return array{period: string, from: string, to: string, label: string}
     */
    protected function customRange(?string $from, ?string $to): array
    {
        $fromDate = Carbon::parse($from ?: now()->startOfMonth()->toDateString())->startOfDay();
        $toDate = Carbon::parse($to ?: now()->toDateString())->startOfDay();
        if ($toDate->lt($fromDate)) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        return [
            'period' => 'range',
            'from' => $fromDate->toDateString(),
            'to' => $toDate->toDateString(),
            'label' => $fromDate->locale('id')->translatedFormat('d M Y').' – '.$toDate->locale('id')->translatedFormat('d M Y'),
        ];
    }
}
