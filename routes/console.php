<?php

use App\Services\BankAccountService;
use App\Services\ProductPriceService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('bank:close-qris', function (BankAccountService $bank) {
    $result = $bank->closeQris();
    $this->info($result['count'].' pembayaran QRIS masuk rekening, total '.number_format($result['total'], 0, ',', '.'));
})->purpose('Masukkan QRIS yang belum tercatat ke saldo rekening');

Schedule::command('bank:close-qris')->dailyAt('00:00')->timezone('Asia/Jakarta');

Artisan::command('hpp:apply-prices', function (ProductPriceService $prices) {
    $this->info($prices->applyDue().' harga jual terjadwal diterapkan.');
})->purpose('Terapkan harga jual terjadwal yang tanggal berlakunya sudah tiba');

Schedule::command('hpp:apply-prices')->dailyAt('00:01')->timezone('Asia/Jakarta');

Artisan::command('hpp:backfill-snapshot {--force : Jalankan ulang walau sudah pernah}', function (App\Services\HppService $hpp) {
    $cutoff = setting('hpp_imported_at');
    if (! $cutoff) {
        $this->error('Modul HPP belum diimpor. Jalankan php artisan hpp:sync dulu.');

        return 1;
    }
    if (setting('hpp_snapshot_backfilled_at') && ! $this->option('force')) {
        $this->line('Snapshot HPP transaksi lama sudah diisi ('.setting('hpp_snapshot_backfilled_at').').');

        return 0;
    }

    $result = $hpp->backfillSnapshots($cutoff);
    App\Models\Setting::query()->updateOrCreate(['outlet_id' => null, 'key' => 'hpp_snapshot_backfilled_at'], ['value' => now()->toDateTimeString(), 'group' => 'hpp']);
    Illuminate\Support\Facades\Cache::forget('setting..hpp_snapshot_backfilled_at');
    foreach (Illuminate\Support\Facades\DB::table('outlets')->pluck('id') as $id) {
        Illuminate\Support\Facades\Cache::forget("setting.{$id}.hpp_snapshot_backfilled_at");
    }
    $this->info($result['items'].' item transaksi sebelum '.$cutoff.' memakai HPP resep ('.$result['menus'].' menu).');

    return 0;
})->purpose('Isi snapshot HPP transaksi lama dengan HPP resep yang berlaku');

Artisan::command('dashboard:check {month? : Bulan YYYY-MM, default bulan ini} {--outlet= : ID outlet}', function (App\Services\DashboardService $dashboard) {
    $month = $this->argument('month') ?: now('Asia/Jakarta')->format('Y-m');
    $outletId = $this->option('outlet') ? (int) $this->option('outlet') : null;
    $range = $dashboard->resolveRange(['period' => 'month', 'month' => $month]);
    [$from, $to] = [wib_start($range['from']), wib_end($range['to'])];

    // Data mentah langsung dari tabel transaksi (tanggal WIB).
    $orders = Illuminate\Support\Facades\DB::table('orders')->where('created_at', '>=', $from)->where('created_at', '<', $to)
        ->when($outletId, fn ($q) => $q->where('outlet_id', $outletId));
    $rawPaid = (clone $orders)->where('payment_status', 'paid')->where('status', '!=', 'cancelled')->count();
    $items = Illuminate\Support\Facades\DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
        ->where('orders.created_at', '>=', $from)->where('orders.created_at', '<', $to)
        ->where('orders.payment_status', 'paid')->where('orders.status', '!=', 'cancelled')
        ->when($outletId, fn ($q) => $q->where('orders.outlet_id', $outletId));

    $overview = $dashboard->overview($outletId, $range);
    $menuOmzet = round(array_sum(array_column($overview['menus']['rows'], 'omzet')), 2);
    $rows = [
        ['Order lunas', $rawPaid, $overview['orders']],
        ['Omzet minuman (jumlah per menu vs total)', number_format($menuOmzet, 2, ',', '.'), number_format($overview['profit']['drinks'], 2, ',', '.')],
        ['Item tanpa snapshot HPP', (clone $items)->whereNull('order_items.unit_cost')->count(), 0],
    ];
    $this->info('Pengecekan dashboard '.$range['label'].' ('.$range['from'].' s/d '.$range['to'].' WIB)');
    $this->table(['Cek', 'Data mentah', 'Dashboard'], array_map(fn ($r) => [...$r], $rows));
    $this->line('Transaksi terakhir di database: '.((clone $orders)->max('created_at') ?? '-').' UTC');
    $this->line('Cup (tanpa produk bebas biaya ops): '.$overview['cups'].' · omzet kafe '.money($overview['profit']['omzet']).' · HPP '.money($overview['profit']['hpp']).' · laba/rugi '.money($overview['net']));

    $ok = $rawPaid === $overview['orders'] && abs($menuOmzet - $overview['profit']['drinks']) < 1 && $rows[2][1] === 0;
    $ok ? $this->info('COCOK') : $this->error('ADA SELISIH, kirim hasil ini ke developer.');

    return $ok ? 0 : 1;
})->purpose('Bandingkan data transaksi mentah dengan angka dashboard untuk satu bulan');
