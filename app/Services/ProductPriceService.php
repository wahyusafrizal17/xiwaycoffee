<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductPrice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Harga jual terjadwal: disiapkan lebih dulu, lalu otomatis menggantikan harga kasir pada tanggal berlaku.
 * Transaksi lama tidak terpengaruh karena order item menyimpan harga dan HPP saat transaksi.
 */
class ProductPriceService
{
    public function schedule(Product $product, float $price, string $effectiveFrom, ?int $userId = null, ?string $notes = null): ProductPrice
    {
        if ($price <= 0) {
            throw ValidationException::withMessages(['price' => 'Harga jual harus lebih dari 0.']);
        }

        $date = Carbon::parse($effectiveFrom)->toDateString();
        $row = ProductPrice::query()->firstOrNew(['product_id' => $product->id, 'effective_from' => $date]);
        if ($row->applied_at) {
            throw ValidationException::withMessages(['effective_from' => 'Harga '.$product->name.' untuk tanggal ini sudah berlaku.']);
        }
        $row->fill(['price' => $price, 'user_id' => $userId, 'notes' => $notes])->save();

        $this->applyDue();

        return $row->fresh();
    }

    public function cancel(ProductPrice $price): void
    {
        if ($price->applied_at) {
            throw ValidationException::withMessages(['price' => 'Harga yang sudah berlaku tidak bisa dibatalkan.']);
        }
        $price->delete();
    }

    /**
     * Terapkan semua harga yang tanggal berlakunya sudah tiba (WIB). Aman dipanggil berulang.
     */
    public function applyDue(): int
    {
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $due = ProductPrice::query()
            ->whereNull('applied_at')
            ->whereDate('effective_from', '<=', $today)
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get();

        $count = 0;
        foreach ($due as $row) {
            DB::transaction(function () use ($row, &$count) {
                $product = Product::query()->lockForUpdate()->find($row->product_id);
                if (! $product) {
                    return;
                }
                $row->forceFill(['old_price' => $product->price, 'applied_at' => now()])->save();
                $product->forceFill(['price' => $row->price])->save();
                $count++;
            });
        }

        return $count;
    }

    /** @return array<int, ProductPrice> Harga terjadwal berikutnya per product_id. */
    public function upcoming(): array
    {
        return ProductPrice::query()
            ->whereNull('applied_at')
            ->orderBy('effective_from')
            ->get()
            ->unique('product_id')
            ->keyBy('product_id')
            ->all();
    }
}
