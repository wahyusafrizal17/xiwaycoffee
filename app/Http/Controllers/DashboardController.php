<?php

namespace App\Http\Controllers;

use App\Services\BepService;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboard): View
    {
        $user = $request->user();
        $foodOnly = ! $user->hasPermission('dashboard.view');
        abort_unless(! $foodOnly || $user->hasPermission('reports.food'), 403);

        // Dashboard makanan: role makanan selalu, lainnya lewat tab Makanan.
        if ($foodOnly || $request->string('tab')->toString() === 'food') {
            $range = $dashboard->resolveRange(['period' => 'month', 'month' => $request->string('month')->toString() ?: null]);

            return view('dashboard.food', [
                'data' => $dashboard->foodOverview(current_outlet_id(), $range),
                'showShare' => $user->hasPermission('reports.view') || $user->hasPermission('reports.food'),
                'canSettle' => $user->hasPermission('reports.view'),
                'foodOnly' => $foodOnly,
            ]);
        }

        // Pemilik & partner: dashboard ringkas 5 bagian. Kasir dan penjual makanan tetap tampilan lengkap lama.
        if ($request->user()->hasPermission('reports.view') && $request->string('tab')->toString() !== 'food') {
            $outletId = $request->integer('outlet_id') ?: current_outlet_id();
            $range = $dashboard->resolveRange(['period' => 'month', 'month' => $request->string('month')->toString() ?: null]);

            return view('dashboard.overview', ['overview' => $dashboard->overview($outletId, $range)]);
        }

        // Kasir: target cup & operasional harian, tanpa data keuangan.
        if ($request->user()->hasPermission('dashboard.view') && $request->string('tab')->toString() !== 'food') {
            $outletId = current_outlet_id();
            $range = $dashboard->resolveRange(['period' => 'month', 'month' => $request->string('month')->toString() ?: null]);

            return view('dashboard.cashier', ['data' => $dashboard->cashierOverview($outletId, $range)]);
        }

        return $this->full($request, $dashboard);
    }

    /** Laporan detail: grafik, jam kedatangan, pembayaran, simulasi BEP, rata-rata, rincian biaya, saran. */
    public function detail(Request $request, DashboardService $dashboard): View
    {
        abort_unless($request->user()->hasPermission('reports.view'), 403);

        return $this->full($request, $dashboard, true);
    }

    protected function full(Request $request, DashboardService $dashboard, bool $detail = false): View
    {
        $foodOnly = ! $request->user()->hasPermission('dashboard.view');
        abort_unless(! $foodOnly || $request->user()->hasPermission('reports.food'), 403);

        $outletId = $foodOnly ? current_outlet_id() : ($request->integer('outlet_id') ?: current_outlet_id());
        if (! $foodOnly && $request->filled('outlet_id') && $request->user()->canAccessOutlet($outletId)) {
            session(['current_outlet_id' => $outletId]);
        }

        $period = $request->string('period')->toString();
        if ($period === 'today') {
            $period = 'day';
        }
        if (! in_array($period, ['day', 'month', 'year', 'range'], true)) {
            $period = 'month';
        }

        $range = $dashboard->resolveRange([
            'period' => $period,
            'date' => $request->string('date')->toString() ?: null,
            'month' => $request->string('month')->toString() ?: null,
            'year' => $request->string('year')->toString() ?: null,
            'from' => $request->string('from')->toString() ?: null,
            'to' => $request->string('to')->toString() ?: null,
        ]);

        $tab = $request->string('tab')->toString();
        if ($foodOnly) {
            $tab = 'food';
        } elseif ($tab !== 'food') {
            $tab = 'cafe';
        }

        $showBep = $tab === 'cafe' && $request->user()->hasPermission('reports.view');

        return view('dashboard.index', [
            'metrics' => $dashboard->metrics($outletId, $range),
            'charts' => $dashboard->charts($outletId, $range, $tab),
            'bep' => $showBep ? app(BepService::class)->calculate($outletId, $range) : null,
            // Kasir melihat target cup hari ini, tidak ikut filter periode.
            'todayTarget' => $tab === 'cafe' && ! $request->user()->hasPermission('reports.view') ? $dashboard->todayTarget($outletId) : null,
            'outletId' => $outletId,
            'tab' => $tab,
            'foodOnly' => $foodOnly,
            'period' => $range['period'],
            'range' => $range,
            'detail' => $detail,
        ]);
    }
}