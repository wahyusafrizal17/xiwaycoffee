<?php

namespace App\Services;

use App\Enums\ProductType;
use App\Models\Bom;
use App\Models\Product;
use App\Models\ProductCostHistory;
use App\Models\Unit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * HPP dari resep, biaya operasional per gelas, dan laba bersih per menu.
 * Satu sumber angka untuk halaman HPP, dashboard, laporan, dan Analisa BEP.
 */
class HppService
{
    public const CUPS_PER_DAY_DEFAULT = 40;

    public const FOOD_COST_WARNING = 35;

    public static function cupsPerDay(): int
    {
        return max(1, (int) setting('ops_cups_per_day', self::CUPS_PER_DAY_DEFAULT));
    }

    public static function openDays(): int
    {
        return BepService::operatingDays();
    }

    /** Total biaya operasional per bulan, termasuk penyusutan barang sekali beli. */
    public function monthlyCosts(): float
    {
        return (float) array_sum(array_column(bop_items(), 'monthly'));
    }

    /** Biaya operasional tunai per bulan, tanpa penyusutan. */
    public function monthlyCashCosts(): float
    {
        return (float) array_sum(array_column(array_filter(bop_items(), fn ($item) => $item['cash']), 'monthly'));
    }

    /** Biaya ops per gelas = biaya per bulan ÷ (target gelas per hari × hari buka). */
    public function opsPerCup(): float
    {
        return $this->monthlyCosts() / (self::cupsPerDay() * self::openDays());
    }

    /** Harga per satuan bahan = harga beli ÷ isi kemasan. */
    public static function unitCost(float $purchasePrice, float $packSize): float
    {
        return $packSize > 0 ? $purchasePrice / $packSize : 0.0;
    }

    /** @return Collection<int, Product> */
    public function ingredients(): Collection
    {
        return Product::query()
            ->with('unit')
            ->where('type', ProductType::Raw->value)
            ->orderBy('name')
            ->get();
    }

    /**
     * Ubah harga beli bahan, catat riwayat, lalu hitung ulang HPP semua menu yang memakainya.
     */
    public function updateIngredient(Product $ingredient, float $purchasePrice, float $packSize, ?int $unitId = null, ?int $userId = null, string $reason = 'Harga beli diubah'): Product
    {
        if ($packSize <= 0) {
            throw ValidationException::withMessages(['pack_size' => 'Isi kemasan harus lebih dari 0.']);
        }

        return DB::transaction(function () use ($ingredient, $purchasePrice, $packSize, $unitId, $userId, $reason) {
            $oldCost = (float) $ingredient->cost;
            $newCost = self::unitCost($purchasePrice, $packSize);
            $changed = round((float) $ingredient->purchase_price, 2) !== round($purchasePrice, 2)
                || round((float) $ingredient->pack_size, 4) !== round($packSize, 4)
                || round($oldCost, 6) !== round($newCost, 6);

            if ($changed && $ingredient->exists && $ingredient->purchase_price !== null) {
                ProductCostHistory::query()->create([
                    'product_id' => $ingredient->id,
                    'user_id' => $userId,
                    'old_purchase_price' => $ingredient->purchase_price,
                    'new_purchase_price' => $purchasePrice,
                    'old_pack_size' => $ingredient->pack_size,
                    'new_pack_size' => $packSize,
                    'old_cost' => $oldCost,
                    'new_cost' => $newCost,
                    'reason' => $reason,
                ]);
            }

            $ingredient->fill([
                'purchase_price' => $purchasePrice,
                'pack_size' => $packSize,
                'cost' => round($newCost, 6),
                'unit_id' => $unitId ?? $ingredient->unit_id,
            ])->save();

            if ($changed) {
                foreach ($this->menusUsing($ingredient) as $menu) {
                    $this->recalculateMenu($menu, $userId, 'Harga bahan '.$ingredient->name.' berubah');
                }
            }

            return $ingredient->fresh('unit');
        });
    }

    /** @return Collection<int, Product> */
    public function menusUsing(Product $ingredient): Collection
    {
        return Product::query()
            ->whereHas('boms', fn ($bom) => $bom->where('is_active', true)
                ->whereHas('items', fn ($item) => $item->where('component_id', $ingredient->id)))
            ->get();
    }

    /**
     * Simpan resep menu (menggantikan resep aktif) dan hitung HPP-nya.
     *
     * @param  list<array{component_id: int, quantity: float}>  $lines
     */
    public function saveRecipe(Product $menu, array $lines, ?int $userId = null, string $reason = 'Resep diubah'): Product
    {
        return DB::transaction(function () use ($menu, $lines, $userId, $reason) {
            $bom = $menu->activeBom();
            if (! $bom) {
                $bom = Bom::query()->create([
                    'product_id' => $menu->id,
                    'version' => 'Resep',
                    'yield_percentage' => 100,
                    'waste_percentage' => 0,
                    'is_active' => true,
                    'notes' => 'Resep HPP',
                ]);
            }
            // Hanya satu resep aktif per menu.
            Bom::query()->where('product_id', $menu->id)->whereKeyNot($bom->id)->update(['is_active' => false]);

            $bom->items()->delete();
            $components = Product::query()->whereIn('id', array_column($lines, 'component_id'))->get()->keyBy('id');
            foreach ($lines as $line) {
                $component = $components->get((int) $line['component_id']);
                if (! $component || (float) $line['quantity'] <= 0) {
                    continue;
                }
                $bom->items()->create([
                    'component_id' => $component->id,
                    'unit_id' => $component->unit_id,
                    'quantity' => (float) $line['quantity'],
                    'waste_percentage' => 0,
                    'yield_percentage' => 100,
                ]);
            }

            $this->recalculateMenu($menu, $userId, $reason);

            return $menu->fresh();
        });
    }

    /** HPP menu = jumlah (takaran × harga per satuan) dari resep aktif. */
    public function recalculateMenu(Product $menu, ?int $userId = null, string $reason = 'HPP dihitung ulang'): float
    {
        $bom = $menu->activeBom();
        if (! $bom) {
            return (float) $menu->cost;
        }

        $old = (float) $menu->cost;
        $new = $this->recipeCost($bom);
        if (round($old, 2) !== round($new, 2)) {
            ProductCostHistory::query()->create([
                'product_id' => $menu->id,
                'user_id' => $userId,
                'old_cost' => $old,
                'new_cost' => $new,
                'reason' => $reason,
            ]);
        }
        $menu->forceFill(['cost' => $new])->save();

        return $new;
    }

    public function recipeCost(Bom $bom): float
    {
        $bom->loadMissing(['items.component.unit', 'items.unit']);
        $total = 0.0;
        foreach ($bom->items as $item) {
            $qty = (float) $item->quantity;
            $from = $item->unit ?? $item->component?->unit;
            $to = $item->component?->unit;
            if ($from && $to) {
                $qty = $from->convertTo($to, $qty);
            }
            $total += $qty * (float) ($item->component?->cost ?? 0);
        }

        return round($total, 6);
    }

    /**
     * Ringkasan per menu minuman: HPP, biaya ops per gelas, total biaya, harga jual, food cost %, laba bersih.
     *
     * @param  array<int, float>  $prices  Harga pengganti per product_id (untuk pratinjau harga terjadwal).
     * @return list<array<string, mixed>>
     */
    public function summary(array $prices = []): array
    {
        $ops = $this->opsPerCup();

        return $this->drinkMenus()
            ->map(function (Product $menu) use ($ops, $prices) {
                $hpp = (float) $menu->cost;
                $opsCup = $menu->excluded_from_ops ? 0.0 : $ops;
                $price = (float) ($prices[$menu->id] ?? $menu->price);

                return [
                    'product' => $menu,
                    'category' => $menu->category?->name ?? '—',
                    'name' => $menu->name,
                    'has_recipe' => (bool) $menu->boms->firstWhere('is_active', true),
                    'hpp' => $hpp,
                    'ops' => $opsCup,
                    'total' => $hpp + $opsCup,
                    'price' => $price,
                    'food_cost' => $price > 0 ? $hpp / $price * 100 : null,
                    'net' => $price > 0 ? $price - $hpp - $opsCup : null,
                ];
            })
            ->values()
            ->all();
    }

    /** @return Collection<int, Product> */
    public function drinkMenus(): Collection
    {
        return Product::query()
            ->with(['category', 'boms' => fn ($q) => $q->where('is_active', true)])
            ->where('is_sellable', true)
            ->whereHas('category', fn ($q) => $q->whereIn('name', drink_category_names()))
            ->get()
            // Urutan sama dengan sheet Ringkasan HPP: kategori lalu nama menu.
            ->sortBy(fn (Product $menu) => mb_strtolower(($menu->category?->name ?? '').' | '.$menu->name))
            ->values();
    }

    /**
     * Isi ulang snapshot HPP transaksi lama (sebelum $cutoff) dengan HPP resep yang berlaku,
     * hanya untuk menu yang sudah punya resep. Menu tanpa resep tetap memakai HPP lamanya.
     *
     * @return array{items: int, menus: int}
     */
    public function backfillSnapshots(string $cutoff): array
    {
        $items = 0;
        $menus = 0;
        foreach ($this->drinkMenus() as $menu) {
            if ($menu->boms->isEmpty()) {
                continue;
            }
            $updated = DB::table('order_items')
                ->where('product_id', $menu->id)
                ->where('created_at', '<', $cutoff)
                ->update(['unit_cost' => $menu->cost]);
            $items += $updated;
            $menus += $updated > 0 ? 1 : 0;
        }

        return ['items' => $items, 'menus' => $menus];
    }

    public static function unitByCode(string $code): ?Unit
    {
        return Unit::query()->where('code', strtoupper($code))->first();
    }
}
