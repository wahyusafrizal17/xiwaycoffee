<?php

namespace App\Services;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Pesan lewat web (scan QR): pesanan masuk ke POS sebagai hold "menunggu konfirmasi".
 * Belum dikirim ke dapur/bar sampai kasir konfirmasi; customer bayar di kasir.
 */
class SelfOrderService
{
    public const MAX_LINES = 30;

    public const MAX_QTY = 20;

    public function __construct(protected OrderService $orders) {}

    public function enabled(?int $outletId = null): bool
    {
        return (bool) (int) setting('self_order_enabled', '1', $outletId);
    }

    /**
     * Link QR. Meja ditandatangani supaya nomor meja tidak bisa diganti dari URL.
     */
    public function link(?DiningTable $table = null): string
    {
        // Tanda tangan relatif (tanpa domain) supaya tetap sah walau dibuka via http/https/www.
        return $table
            ? url(URL::signedRoute('self-order.show', ['meja' => $table->code], absolute: false))
            : route('self-order.show');
    }

    /**
     * Cek tanda tangan link QR meja. Menerima tanda tangan relatif (QR baru) maupun absolut
     * (QR lama) dengan variasi http/https dan www, karena domain bisa dibuka lewat semuanya.
     */
    public function hasValidTableSignature(\Illuminate\Http\Request $request): bool
    {
        if (! $request->query('signature')) {
            return false;
        }

        if (URL::hasCorrectSignature($request, false)) {
            return true;
        }

        $hosts = collect([$request->getHost(), parse_url((string) config('app.url'), PHP_URL_HOST)])
            ->filter()
            ->flatMap(fn ($host) => [preg_replace('/^www\./', '', $host), 'www.'.preg_replace('/^www\./', '', $host)])
            ->unique();
        $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        foreach (['https', 'http'] as $scheme) {
            foreach ($hosts as $host) {
                $candidate = \Illuminate\Http\Request::create($scheme.'://'.$host.$port.$request->getRequestUri());
                if (URL::hasCorrectSignature($candidate, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function tableFromRequest(?string $code, bool $validSignature, int $outletId): ?DiningTable
    {
        if (! $validSignature || blank($code)) {
            return null;
        }

        return DiningTable::query()
            ->where('outlet_id', $outletId)
            ->where('code', $code)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Kode meja aktif untuk pilihan pelanggan yang scan QR umum.
     *
     * @return array<int, string>
     */
    public function tableCodes(int $outletId): array
    {
        return DiningTable::query()
            ->where('outlet_id', $outletId)
            ->where('is_active', true)
            ->orderByRaw('LENGTH(code), code')
            ->pluck('code')
            ->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function catalog(): Collection
    {
        return Product::query()
            ->sellable()
            ->with(['category', 'optionGroups.options' => fn ($q) => $q->where('is_active', true)])
            ->whereHas('category', fn ($q) => $q->where('name', '!=', 'Ingredients')->where('is_active', true))
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Product $product) => $product->category?->name ?: 'Lainnya')
            ->sortKeysUsing(function (string $a, string $b) {
                $order = ['Coffee' => 1, 'Xiway Main' => 2, 'Non Coffee' => 3, 'Fit Tea' => 4, 'Makanan' => 5, 'Mie' => 6, 'Snack' => 7];

                return ($order[$a] ?? 99) <=> ($order[$b] ?? 99) ?: strcmp($a, $b);
            })
            ->map(fn (Collection $items, string $category) => [
                'category' => $category,
                'items' => $items->map(fn (Product $product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'price' => (float) $product->price,
                    'description' => ($description = public_menu_description($product->description))
                        && mb_strtolower(trim($description)) !== mb_strtolower(trim($product->name)) ? $description : null,
                    'image' => $product->image ? $product->imageUrl() : null,
                    'star' => (bool) $product->is_recommended,
                    'option_groups' => $product->optionGroups
                        ->filter(fn ($group) => $group->options->isNotEmpty())
                        ->map(fn ($group) => [
                            'id' => $group->id,
                            'name' => $group->name,
                            'min' => $group->is_required ? max(1, (int) $group->min_select) : (int) $group->min_select,
                            'max' => max(1, (int) $group->max_select, $group->is_required ? max(1, (int) $group->min_select) : (int) $group->min_select),
                            'options' => $group->options->map(fn ($option) => [
                                'id' => $option->id,
                                'name' => $option->name,
                                'price' => (float) $option->price_adjustment,
                            ])->values(),
                        ])->values(),
                ])->values(),
            ])
            ->values();
    }

    /**
     * @param  array{name: string, phone?: ?string, note?: ?string, items: list<array{product_id: int, quantity: int, option_ids?: list<int>, notes?: ?string}>}  $data
     */
    public function place(int $outletId, ?DiningTable $table, array $data): Order
    {
        $lines = collect($data['items'] ?? [])->take(self::MAX_LINES);
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Keranjang masih kosong.']);
        }

        $sellable = Product::query()
            ->sellable()
            ->whereHas('category', fn ($q) => $q->where('name', '!=', 'Ingredients')->where('is_active', true))
            ->whereIn('id', $lines->pluck('product_id'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        return DB::transaction(function () use ($outletId, $table, $data, $lines, $sellable) {
            $order = $this->orders->createDraft([
                'outlet_id' => $outletId,
                'table_id' => $table?->id,
                'channel' => OrderChannel::Web,
                'order_type' => $table ? OrderType::DineIn : OrderType::Pickup,
                'notes' => trim($data['name']),
            ]);

            foreach ($lines as $line) {
                if (! in_array((int) $line['product_id'], $sellable, true)) {
                    throw ValidationException::withMessages(['items' => 'Ada menu yang sudah tidak tersedia. Muat ulang halaman.']);
                }
                $this->orders->addItem($order, [
                    'product_id' => (int) $line['product_id'],
                    'quantity' => max(1, min(self::MAX_QTY, (int) $line['quantity'])),
                    'option_ids' => array_map('intval', $line['option_ids'] ?? []),
                    'notes' => filled($line['notes'] ?? null) ? mb_substr(trim($line['notes']), 0, 120) : null,
                ]);
            }

            $order->forceFill([
                'contact_phone' => filled($data['phone'] ?? null) ? mb_substr(preg_replace('/[^\d+]/', '', $data['phone']), 0, 30) : null,
                'customer_note' => filled($data['note'] ?? null) ? mb_substr(trim($data['note']), 0, 255) : null,
            ])->save();

            $order = $this->orders->recalculate($order->fresh(['items', 'discount']));

            // Hold tanpa kirim ke dapur: menunggu konfirmasi kasir.
            return $this->orders->transition($order, OrderStatus::Held, 'Pesanan web masuk, menunggu konfirmasi kasir');
        });
    }

    public function statusLink(Order $order): string
    {
        return URL::signedRoute('self-order.status', ['order' => $order->order_number]);
    }

    /**
     * @return array{key: string, label: string, hint: string}
     */
    public function status(Order $order): array
    {
        return match (true) {
            $order->status === OrderStatus::Cancelled => ['key' => 'cancelled', 'label' => 'Pesanan dibatalkan', 'hint' => $order->cancel_reason ?: 'Silakan hubungi kasir.'],
            $order->status === OrderStatus::Completed => ['key' => 'done', 'label' => 'Selesai', 'hint' => 'Terima kasih sudah memesan di XIWAY.'],
            $order->awaitingConfirmation() => ['key' => 'waiting', 'label' => 'Menunggu konfirmasi kasir', 'hint' => 'Kasir akan mengecek pesananmu sebentar lagi.'],
            in_array($order->status, [OrderStatus::Ready], true) => ['key' => 'ready', 'label' => 'Pesanan siap', 'hint' => 'Pesananmu segera diantar.'],
            default => ['key' => 'making', 'label' => 'Sedang dibuat', 'hint' => 'Pesanan sudah dikonfirmasi dan sedang disiapkan. Bayar di kasir kapan saja.'],
        };
    }
}
