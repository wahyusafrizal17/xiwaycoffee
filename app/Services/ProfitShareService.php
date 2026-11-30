<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Investor;
use App\Models\OperatingExpense;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Carbon;

class ProfitShareService
{
    /**
     * @return list<array{name: string, capital: float, fixed: ?float}>
     */
    public function partners(): array
    {
        $fromDb = Investor::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['name', 'capital', 'share_percent']);

        if ($fromDb->isNotEmpty()) {
            return $fromDb
                ->map(fn (Investor $investor) => [
                    'name' => $investor->name,
                    'capital' => (float) $investor->capital,
                    'fixed' => $investor->share_percent !== null ? (float) $investor->share_percent : null,
                ])
                ->all();
        }

        return array_map(
            fn (array $partner) => [
                'name' => $partner['name'],
                'capital' => (float) $partner['capital'],
                'fixed' => isset($partner['share_percent']) ? (float) $partner['share_percent'] : null,
            ],
            config('pos.partners', []),
        );
    }

    /**
     * @param  list<array{name: string, capital: int|float, fixed?: ?float}>  $partners
     * @return list<array{name: string, capital: int|float, percent: float, amount: float}>
     */
    public function split(float $remainder, array $partners): array
    {
        $percents = $this->percents($partners);
        $shares = [];
        $allocated = 0.0;
        $last = count($partners) - 1;

        foreach ($partners as $i => $partner) {
            $amount = $i === $last
                ? round($remainder - $allocated, 2)
                : round($remainder * $percents[$i] / 100, 2);
            $allocated += $amount;
            $shares[] = [
                'name' => $partner['name'],
                'capital' => $partner['capital'],
                'percent' => $percents[$i],
                'amount' => $amount,
            ];
        }

        return $shares;
    }

    /**
     * Persentase saham: investor dengan saham tetap dapat angka itu; sisanya dibagi
     * ke investor lain sesuai modal (modal awal + topup).
     *
     * @param  list<array{capital: int|float, fixed?: ?float}>  $partners
     * @return list<float>
     */
    public function percents(array $partners): array
    {
        $fixedTotal = 0.0;
        $floatingCapital = 0.0;
        foreach ($partners as $partner) {
            if (($partner['fixed'] ?? null) !== null) {
                $fixedTotal += (float) $partner['fixed'];
            } else {
                $floatingCapital += (float) $partner['capital'];
            }
        }
        $pool = max(0, 100 - $fixedTotal);

        return array_map(fn ($partner) => ($partner['fixed'] ?? null) !== null
            ? (float) $partner['fixed']
            : ($floatingCapital > 0 ? $pool * (float) $partner['capital'] / $floatingCapital : 0.0), $partners);
    }

    public function summarize(array $filters): array
    {
        $orders = Order::query()
            ->where('payment_status', PaymentStatus::Paid->value)
            ->when(filled($filters['outlet_id'] ?? null), fn ($q) => $q->where('outlet_id', $filters['outlet_id']))
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->where('created_at', '>=', wib_start($filters['from'])))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->where('created_at', '<', wib_end($filters['to'])));

        $gross = (float) (clone $orders)->sum('grand_total');
        $serviceFee = (float) (clone $orders)->sum('tax_amount');

        $setoran = $this->foodSetoran($filters);
        $sales = round($gross - $setoran, 2);

        $expenses = OperatingExpense::query()
            ->with('user')
            ->when(filled($filters['outlet_id'] ?? null), fn ($q) => $q->where('outlet_id', $filters['outlet_id']))
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->whereDate('spent_on', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->whereDate('spent_on', '<=', $filters['to']))
            ->orderByDesc('spent_on')
            ->orderByDesc('id')
            ->get();

        $bop = (float) $expenses->sum('amount');
        // Satu definisi dengan dashboard: laba bersih = omzet − HPP − biaya operasional prorata.
        // Catatan BOP hanya realisasi kas, jadi tidak dikurangkan lagi. Kalau rugi, jadi bagi rugi.
        $from = $filters['from'] ?? null ?: (Order::query()->min('created_at') ? Carbon::parse(Order::query()->min('created_at'))->timezone('Asia/Jakarta')->toDateString() : now('Asia/Jakarta')->toDateString());
        $to = $filters['to'] ?? null ?: now('Asia/Jakarta')->toDateString();
        $profit = app(DashboardService::class)->periodProfit(filled($filters['outlet_id'] ?? null) ? (int) $filters['outlet_id'] : null, $from, $to);
        $sales = $profit['omzet'];
        $hpp = $profit['hpp'];
        $months = $profit['months'];
        $operational = $profit['operational'];
        $remainder = $profit['net'];

        return [
            'sales' => $sales,
            'gross' => $gross,
            'food_setoran' => $setoran,
            'service_fee' => round($serviceFee, 2),
            'bop' => $bop,
            'hpp' => $hpp,
            'operational' => $operational,
            'cost_months' => $months,
            'remainder' => $remainder,
            'shares' => $this->split($remainder, $this->partners()),
            'expenses' => $expenses,
        ];
    }

    public function foodSetoran(array $filters): float
    {
        $sales = (float) OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('bundles', 'bundles.id', '=', 'order_items.bundle_id')
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->when(filled($filters['outlet_id'] ?? null), fn ($q) => $q->where('orders.outlet_id', $filters['outlet_id']))
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->where('orders.created_at', '>=', wib_start($filters['from'])))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->where('orders.created_at', '<', wib_end($filters['to'])))
            ->selectRaw('COALESCE(SUM('.order_item_food_amount_sql().'), 0) as sales')
            ->value('sales');

        $cafe = (float) config('pos.food_cafe_percent', 10) / 100;

        return round($sales * (1 - $cafe), 2);
    }
}
