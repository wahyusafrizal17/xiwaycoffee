<?php

namespace App\Console\Commands;

use App\Enums\ProductType;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Unit;
use App\Services\HppService;
use App\Services\ProductPriceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Satu perintah untuk modul HPP: backup, migrasi, impor data Excel, jadwal harga, lalu verifikasi.
 * Impor hanya jalan sekali; berikutnya perintah ini hanya migrasi dan menerapkan harga yang sudah jatuh tempo.
 */
class HppSync extends Command
{
    protected $signature = 'hpp:sync
        {--reimport : Impor ulang data Excel (menimpa harga bahan, resep, dan biaya operasional yang sudah diubah)}
        {--no-backup : Lewati backup database}';

    protected $description = 'Siapkan modul HPP: backup, migrasi, impor data HPP Excel, jadwalkan harga baru, dan verifikasi';

    public const DATA_FILE = 'database/data/hpp_xiway_2026_11.php';

    public const PRICE_EFFECTIVE_FROM = '2026-12-01';

    /** Kategori BOP untuk tiap baris biaya operasional Excel, supaya "sudah dibayar" bisa dicocokkan dengan catatan BOP. */
    protected const COST_CATEGORIES = [
        'Sewa tempat' => 'sewa',
        'Gaji karyawan (total)' => 'gaji',
        'Mesin kopi' => 'peralatan',
        'Listrik' => 'listrik',
        'Listrik neon box' => 'listrik',
        'Perlengkapan bar' => 'peralatan',
        'Iklan' => 'marketing',
        'Iuran bulanan' => 'iuran',
        'WiFi' => 'wifi',
        'Dana tak terduga' => 'lain',
    ];

    protected const UNITS = ['gr' => 'G', 'ml' => 'ML', 'pcs' => 'PCS', 'porsi' => 'POR', 'shot' => 'SHOT'];

    public function handle(HppService $hpp, ProductPriceService $prices): int
    {
        if (! $this->option('no-backup')) {
            $this->backup();
        }

        $this->info('Menjalankan migrasi...');
        $this->call('migrate', ['--force' => true]);

        $data = require base_path(self::DATA_FILE);
        $imported = (bool) setting('hpp_imported_at');

        if (! $imported || $this->option('reimport')) {
            $before = Product::query()->pluck('cost', 'id')->map(fn ($v) => (float) $v)->all();
            DB::transaction(function () use ($data, $hpp, $prices) {
                $this->ensureUnits();
                $ingredients = $this->importIngredients($data['bahan'], $hpp);
                $this->importRecipes($data['resep'], $ingredients, $hpp);
                $this->importCosts($data['biaya']);
                $this->importSettings();
                $this->schedulePrices($data['ringkasan'], $prices);
                $this->remember('hpp_imported_at', now()->toDateTimeString());
            });
            $this->compare($data['ringkasan'], $before);
        } else {
            $this->line('Data HPP sudah pernah diimpor ('.setting('hpp_imported_at').'). Pakai --reimport untuk menimpa ulang.');
        }

        // Transaksi sebelum modul HPP memakai HPP resep juga (sekali saja).
        $this->call('hpp:backfill-snapshot');

        $applied = $prices->applyDue();
        $this->info($applied.' harga jual terjadwal diterapkan hari ini.');

        $this->verify($data, $hpp);

        return self::SUCCESS;
    }

    protected function backup(): void
    {
        $connection = config('database.default');
        $config = config("database.connections.{$connection}");
        if (($config['driver'] ?? null) !== 'mysql') {
            $this->line('Backup dilewati: database bukan MySQL.');

            return;
        }

        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $file = $dir.'/hpp-sync-'.now()->format('Ymd-His').'.sql';
        $process = new Process(
            ['mysqldump', '--single-transaction', '--routines', '-h', (string) $config['host'], '-P', (string) $config['port'], '-u', (string) $config['username'], (string) $config['database'], '--result-file='.$file],
            null,
            ['MYSQL_PWD' => (string) $config['password']],
        );
        $process->setTimeout(600);
        $process->run();

        if ($process->isSuccessful() && is_file($file) && filesize($file) > 0) {
            $this->info('Backup database: '.$file);
        } else {
            $this->warn('Backup gagal ('.trim($process->getErrorOutput()).'). Lanjut tanpa backup; HPP lama tetap tercatat di riwayat.');
        }
    }

    protected function ensureUnits(): void
    {
        foreach ([
            'G' => ['Gram', 'weight'],
            'ML' => ['Milliliter', 'volume'],
            'PCS' => ['Pieces', 'count'],
            'POR' => ['Portion', 'count'],
            'SHOT' => ['Shot', 'count'],
        ] as $code => [$name, $family]) {
            Unit::query()->firstOrCreate(['code' => $code], ['name' => $name, 'family' => $family, 'conversion_factor' => 1]);
        }
    }

    /**
     * @return array<string, Product> bahan per nama (huruf kecil)
     */
    protected function importIngredients(array $rows, HppService $hpp): array
    {
        $category = Category::query()->firstOrCreate(['name' => 'Ingredients'], ['slug' => 'ingredients', 'sort_order' => 99, 'is_active' => true]);
        $result = [];

        foreach ($rows as [$name, $purchase, $pack, $unitCode, $notes]) {
            $unit = HppService::unitByCode(self::UNITS[strtolower($unitCode)] ?? $unitCode);
            if (! $unit) {
                $this->warn("Satuan '{$unitCode}' untuk bahan {$name} tidak dikenal, dilewati.");

                continue;
            }

            $product = Product::query()
                ->where('type', ProductType::Raw->value)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->first();
            if (! $product) {
                $product = new Product([
                    'sku' => $this->uniqueSku('BHN-'.Str::upper(Str::slug($name))),
                    'name' => $name,
                    'category_id' => $category->id,
                    'unit_id' => $unit->id,
                    'type' => ProductType::Raw->value,
                    'price' => 0,
                    'cost' => 0,
                    'is_sellable' => false,
                    'is_stockable' => false,
                    'is_active' => true,
                ]);
            }
            if ($notes !== '') {
                $product->description = $notes;
            }

            $result[mb_strtolower($name)] = $hpp->updateIngredient($product, (float) $purchase, (float) $pack, $unit->id, null, 'Impor HPP Excel');
        }

        $this->info(count($result).' bahan diimpor.');

        return $result;
    }

    protected function importRecipes(array $rows, array $ingredients, HppService $hpp): void
    {
        $byMenu = [];
        foreach ($rows as [$menu, $ingredient, $qty]) {
            $byMenu[$menu][] = [$ingredient, $qty];
        }

        $menus = $hpp->drinkMenus()->keyBy(fn (Product $p) => mb_strtolower($p->name));
        $missing = [];
        foreach ($byMenu as $menu => $lines) {
            $product = $menus->get(mb_strtolower($menu));
            if (! $product) {
                $missing[] = $menu;

                continue;
            }

            $recipe = [];
            foreach ($lines as [$ingredient, $qty]) {
                $component = $ingredients[mb_strtolower($ingredient)] ?? null;
                if (! $component) {
                    $this->warn("Bahan '{$ingredient}' di resep {$menu} tidak ada di sheet Bahan.");

                    continue;
                }
                $recipe[] = ['component_id' => $component->id, 'quantity' => (float) $qty];
            }

            $hpp->saveRecipe($product, $recipe, null, 'Impor resep Excel');
        }

        $this->info((count($byMenu) - count($missing)).' resep menu diimpor.');
        foreach ($missing as $menu) {
            $this->warn("Menu Excel '{$menu}' tidak ditemukan di POS.");
        }
        foreach ($menus as $key => $product) {
            if (! isset(array_change_key_case($byMenu)[$key])) {
                $this->warn("Menu POS '{$product->name}' belum punya resep di Excel. HPP-nya tetap ".money($product->cost).' sampai resep diinput.');
            }
        }
    }

    protected function importCosts(array $rows): void
    {
        $items = [];
        foreach ($rows as [$name, $amount, $type, $lifetime, $notes]) {
            $items[] = [
                'name' => $name,
                'category' => self::COST_CATEGORIES[$name] ?? 'lain',
                'amount' => (float) $amount,
                'period' => match ($type) {
                    'Tahunan' => 'year',
                    'Sekali beli' => 'once',
                    default => 'month',
                },
                'lifetime' => (int) ($lifetime ?? 0),
                'notes' => $notes,
            ];
        }

        Setting::query()->updateOrCreate(
            ['outlet_id' => null, 'key' => 'bop_plan'],
            ['value' => json_encode($items, JSON_UNESCAPED_UNICODE), 'group' => 'bop'],
        );
        $this->forgetSetting('bop_plan');
        $this->info(count($items).' biaya operasional diimpor.');
    }

    protected function importSettings(): void
    {
        if (setting('ops_cups_per_day') === null) {
            $this->remember('ops_cups_per_day', (string) HppService::CUPS_PER_DAY_DEFAULT);
        }
        Product::query()->whereRaw('LOWER(name) = ?', ['air mineral'])->where('is_sellable', true)->update(['excluded_from_ops' => true]);
    }

    protected function schedulePrices(array $rows, ProductPriceService $prices): void
    {
        $count = 0;
        foreach ($rows as [, $menu, , , $price]) {
            $product = Product::query()->where('is_sellable', true)->whereRaw('LOWER(name) = ?', [mb_strtolower($menu)])->first();
            if ($product) {
                $prices->schedule($product, (float) $price, self::PRICE_EFFECTIVE_FROM, null, 'Harga baru dari Ringkasan HPP Excel');
                $count++;
            }
        }
        $this->info($count.' harga jual baru dijadwalkan berlaku '.self::PRICE_EFFECTIVE_FROM.'.');
    }

    protected function compare(array $rows, array $before): void
    {
        $this->newLine();
        $this->info('Perbandingan HPP: lama di POS vs baru dari resep');
        $table = [];
        foreach ($rows as [$category, $menu, $excelHpp]) {
            $product = Product::query()->where('is_sellable', true)->whereRaw('LOWER(name) = ?', [mb_strtolower($menu)])->first();
            if (! $product) {
                continue;
            }
            $old = $before[$product->id] ?? 0.0;
            $new = (float) $product->cost;
            $table[] = [$category, $menu, money($old), money($new), ($new - $old >= 0 ? '+' : '').money($new - $old), abs($new - (float) $excelHpp) < 0.01 ? 'cocok' : 'BEDA '.money($excelHpp)];
        }
        $this->table(['Kategori', 'Menu', 'HPP lama', 'HPP resep', 'Selisih', 'vs Excel'], $table);
    }

    /** Cocokkan 3 menu contoh dengan sheet Ringkasan HPP, langkah demi langkah. */
    protected function verify(array $data, HppService $hpp): void
    {
        $this->newLine();
        $monthly = $hpp->monthlyCosts();
        $cups = HppService::cupsPerDay() * HppService::openDays();
        $ops = $hpp->opsPerCup();
        $this->info('Biaya ops per gelas = '.money($monthly).' ÷ ('.HppService::cupsPerDay().' gelas × '.HppService::openDays().' hari = '.$cups.' gelas) = '.number_format($ops, 2, ',', '.'));

        $excel = collect($data['ringkasan'])->keyBy(fn ($row) => $row[1]);
        foreach (['Double Sanger', 'Kopi Susu Xiway', 'Air Mineral'] as $name) {
            $product = Product::query()->with('category')->where('is_sellable', true)->where('name', $name)->first();
            $bom = $product?->activeBom();
            if (! $product || ! $bom) {
                $this->warn("{$name}: resep belum ada.");

                continue;
            }
            $this->newLine();
            $this->line("<options=bold>{$name}</>");
            foreach ($bom->items()->with(['component.unit'])->get() as $item) {
                $line = (float) $item->quantity * (float) $item->component->cost;
                $this->line(sprintf('  %-28s %8s %-5s × %12s = %12s', $item->component->name, rtrim(rtrim(number_format((float) $item->quantity, 4, ',', '.'), '0'), ','), $item->component->unit?->code, number_format((float) $item->component->cost, 4, ',', '.'), number_format($line, 2, ',', '.')));
            }
            $opsCup = $product->excluded_from_ops ? 0.0 : $ops;
            $price = (float) ($excel[$name][4] ?? $product->price);
            $net = $price - (float) $product->cost - $opsCup;
            $this->line('  HPP '.number_format((float) $product->cost, 2, ',', '.').' + biaya ops '.number_format($opsCup, 2, ',', '.').($product->excluded_from_ops ? ' (bebas biaya ops)' : '').' = '.number_format((float) $product->cost + $opsCup, 2, ',', '.'));
            $this->line('  Laba bersih = harga '.money($price).' − total biaya = '.number_format($net, 2, ',', '.'));
            [$excelHpp, $excelOps] = [(float) $excel[$name][2], (float) $excel[$name][3]];
            $excelNet = $price - $excelHpp - $excelOps;
            $ok = abs((float) $product->cost - $excelHpp) < 0.01 && abs($opsCup - $excelOps) < 0.01 && abs($net - $excelNet) < 0.01;
            $this->line('  Excel: HPP '.number_format($excelHpp, 2, ',', '.').', ops '.number_format($excelOps, 2, ',', '.').', laba '.number_format($excelNet, 2, ',', '.').' → '.($ok ? '<info>COCOK</info>' : '<error>BEDA</error>'));
        }
    }

    protected function remember(string $key, string $value): void
    {
        Setting::query()->updateOrCreate(['outlet_id' => null, 'key' => $key], ['value' => $value, 'group' => 'hpp']);
        $this->forgetSetting($key);
    }

    protected function forgetSetting(string $key): void
    {
        Cache::forget("setting..{$key}");
        foreach (DB::table('outlets')->pluck('id') as $id) {
            Cache::forget("setting.{$id}.{$key}");
        }
    }

    protected function uniqueSku(string $base): string
    {
        $base = Str::limit($base, 45, '');
        $sku = $base;
        $i = 2;
        while (Product::withTrashed()->where('sku', $sku)->exists()) {
            $sku = $base.'-'.$i++;
        }

        return $sku;
    }
}
