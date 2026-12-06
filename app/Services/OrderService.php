<?php

namespace App\Services;

use App\Enums\BankMovementType;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementType;
use App\Models\Bundle;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        protected NumberGenerator $numbers,
        protected InventoryService $inventory,
        protected DiscountService $discounts,
        protected LoyaltyService $loyalty,
        protected AuditService $audit,
        protected TableService $tables,
    ) {}

    public function createDraft(array $data): Order
    {
        return DB::transaction(function () use ($data) {
            $order = Order::query()->create([
                'order_number' => $this->numbers->next(config('pos.order_prefix', 'ORD'), 'orders', 'order_number'),
                'outlet_id' => $data['outlet_id'],
                'user_id' => Auth::id(),
                'customer_id' => $data['customer_id'] ?? null,
                'table_id' => $data['table_id'] ?? null,
                'channel' => $data['channel'] ?? $this->channelFromType($data['order_type'] ?? null),
                'order_type' => $data['order_type'] ?? OrderType::DineIn,
                'status' => OrderStatus::Draft,
                'payment_status' => PaymentStatus::Unpaid,
                'tax_rate' => tax_rate(),
                'guest_count' => $data['guest_count'] ?? 1,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->recordHistory($order, null, OrderStatus::Draft->value, 'Order dibuat');

            if (! empty($data['table_id'])) {
                $this->tables->occupy((int) $data['table_id'], $order);
            }

            return $order->fresh(['items']);
        });
    }

    public function addItem(Order $order, array $payload): OrderItem
    {
        $this->assertMutable($order);

        return DB::transaction(function () use ($order, $payload) {
            $bundle = ! empty($payload['bundle_id'])
                ? Bundle::query()->with('items.product')->find($payload['bundle_id'])
                : null;
            $picks = collect($payload['bundle_picks'] ?? [])->map(fn ($id) => (int) $id)->filter()->unique()->sort()->values()->all();
            if ($bundle) {
                $this->assertBundlePicks($bundle, $picks);
                $anchor = $bundle->items->first(fn ($item) => ! filled($item->choice_group))
                    ?? $bundle->items->first(fn ($item) => in_array((int) $item->product_id, $picks, true));
                $product = Product::query()->with(['optionGroups.options', 'category'])->findOrFail($anchor->product_id);
            } else {
                $product = Product::query()->with(['optionGroups.options', 'category'])->findOrFail($payload['product_id']);
            }
            $variant = ! empty($payload['product_variant_id'])
                ? ProductVariant::query()->find($payload['product_variant_id'])
                : null;

            $selectedOptions = $bundle
                ? collect()
                : $this->resolveSelectedOptions($product, $payload['option_ids'] ?? []);

            $qty = (float) ($payload['quantity'] ?? 1);
            $base = $bundle
                ? (float) $bundle->price
                : (float) $product->price + (float) ($variant?->price_adjustment ?? 0);
            $optionTotal = (float) $selectedOptions->sum(fn (ProductOption $option) => (float) $option->price_adjustment);
            $price = $base + $optionTotal;

            $name = $bundle?->name ?? $product->name;
            if ($bundle) {
                $chosen = $bundle->items
                    ->filter(fn ($item) => filled($item->choice_group) && in_array((int) $item->product_id, $picks, true))
                    ->map(fn ($item) => $item->product?->name)
                    ->filter()
                    ->implode(', ');
                if ($chosen !== '') {
                    $name .= ' · '.$chosen;
                }
            }
            if ($variant) {
                $name = "{$product->name} ({$variant->name})";
            }
            if ($selectedOptions->isNotEmpty()) {
                $name .= ' · '.$selectedOptions->pluck('name')->implode(', ');
            }

            $notes = $payload['notes'] ?? null;
            $optionIds = $selectedOptions->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();

            // Baris yang sudah terkirim ke dapur tidak digabung, supaya tambahannya terkirim sendiri.
            $existing = $order->items()
                ->with('options')
                ->whereNull('sent_at')
                ->where('product_id', $product->id)
                ->where('product_variant_id', $variant?->id)
                ->where('bundle_id', $bundle?->id)
                ->when(
                    filled($notes),
                    fn ($q) => $q->where('notes', $notes),
                    fn ($q) => $q->where(fn ($inner) => $inner->whereNull('notes')->orWhere('notes', '')),
                )
                ->get()
                ->first(function (OrderItem $item) use ($optionIds, $picks) {
                    $existingIds = $item->options->pluck('product_option_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                    $existingPicks = collect($item->bundle_picks ?? [])->map(fn ($id) => (int) $id)->sort()->values()->all();

                    return $existingIds === $optionIds && $existingPicks === $picks;
                });

            if ($existing) {
                $existing->quantity = (float) $existing->quantity + $qty;
                $existing->total = ((float) $existing->unit_price * (float) $existing->quantity) - (float) $existing->discount_amount;
                $existing->save();
                $this->recalculate($order->fresh(['items', 'discount']));

                return $existing->fresh(['options']);
            }

            $item = $order->items()->create([
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'bundle_id' => $bundle?->id,
                'bundle_picks' => $picks ?: null,
                'name' => $name,
                'quantity' => $qty,
                'unit_price' => $price,
                // Snapshot HPP saat transaksi, supaya laporan lama tidak berubah saat resep/harga bahan diubah.
                'unit_cost' => (float) ($product->cost ?? 0),
                'discount_amount' => 0,
                'tax_amount' => 0,
                'total' => $price * $qty,
                'consignment_commission' => (float) ($product->consignment_commission ?? 0),
                'notes' => $notes,
                'station' => $product->station ?? $product->category?->station,
                'status' => 'new',
                'sent_at' => $this->awaitsSend($order) ? null : now(),
            ]);

            foreach ($selectedOptions as $option) {
                $item->options()->create([
                    'product_option_id' => $option->id,
                    'group_name' => $option->group->name,
                    'name' => $option->name,
                    'price_adjustment' => $option->price_adjustment,
                ]);
            }

            $this->recalculate($order->fresh(['items', 'discount']));

            return $item->fresh(['options']);
        });
    }

    /**
     * @param  list<int>  $picks
     */
    protected function assertBundlePicks(Bundle $bundle, array $picks): void
    {
        $groups = $bundle->items->filter(fn ($item) => filled($item->choice_group))->groupBy('choice_group');
        foreach ($groups as $name => $choices) {
            $chosen = $choices->filter(fn ($item) => in_array((int) $item->product_id, $picks, true));
            if ($chosen->count() !== 1) {
                throw ValidationException::withMessages([
                    'bundle_picks' => 'Pilih satu '.$name.'.',
                ]);
            }
        }
    }

    /**
     * @param  list<int|string>  $optionIds
     * @return Collection<int, ProductOption>
     */
    protected function resolveSelectedOptions(Product $product, array $optionIds): Collection
    {
        $ids = collect($optionIds)->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $groups = $product->optionGroups;
        if ($groups->isEmpty()) {
            return collect();
        }

        $options = ProductOption::query()
            ->with('group')
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->whereIn('product_option_group_id', $groups->pluck('id'))
            ->get()
            ->keyBy('id');

        if ($ids->count() !== $options->count()) {
            throw ValidationException::withMessages(['option_ids' => 'Pilihan opsi tidak valid.']);
        }

        foreach ($groups as $group) {
            $picked = $options->filter(fn (ProductOption $option) => (int) $option->product_option_group_id === (int) $group->id);
            $count = $picked->count();
            $min = $group->is_required ? max(1, (int) $group->min_select) : (int) $group->min_select;
            $max = max($min, (int) $group->max_select);

            if ($count < $min) {
                throw ValidationException::withMessages([
                    'option_ids' => "Pilih {$group->name} terlebih dahulu.",
                ]);
            }

            if ($count > $max) {
                throw ValidationException::withMessages([
                    'option_ids' => "{$group->name}: maksimal {$max} pilihan.",
                ]);
            }
        }

        return $options->values();
    }

    public function updateItem(OrderItem $item, array $payload): Order
    {
        $order = $item->order;
        $this->assertMutable($order);

        $extra = (float) ($payload['quantity'] ?? $item->quantity) - (float) $item->quantity;
        if ($item->sent_at && $extra > 0) {
            $this->splitExtra($item, $extra);
            unset($payload['quantity']);
        }

        $item->fill([
            'quantity' => $payload['quantity'] ?? $item->quantity,
            'notes' => $payload['notes'] ?? $item->notes,
        ]);
        $item->total = ((float) $item->unit_price * (float) $item->quantity) - (float) $item->discount_amount;
        $item->save();

        return $this->recalculate($order->fresh(['items', 'discount']));
    }

    /**
     * Tambahan qty pada baris yang sudah terkirim jadi baris baru, supaya dapur hanya menerima tambahannya.
     */
    protected function splitExtra(OrderItem $item, float $extra): void
    {
        $line = $item->replicate();
        $line->fill([
            'quantity' => $extra,
            'discount_amount' => 0,
            'total' => (float) $item->unit_price * $extra,
            'status' => 'new',
            'sent_at' => $this->awaitsSend($item->order) ? null : now(),
            'printed_at' => null,
            'batch_id' => null,
            'confirmed_by' => null,
            'confirmed_at' => null,
        ])->save();

        foreach ($item->options as $option) {
            $line->options()->save($option->replicate());
        }
    }

    protected function awaitsSend(Order $order): bool
    {
        return in_array($order->status, [OrderStatus::Draft, OrderStatus::Held], true);
    }

    public function removeItem(OrderItem $item): Order
    {
        $order = $item->order;
        $this->assertMutable($order);
        $item->delete();

        return $this->recalculate($order->fresh(['items', 'discount']));
    }

    public function applyDiscount(Order $order, ?int $discountId, float $manual = 0): Order
    {
        $this->assertMutable($order);
        $order->discount_id = $discountId;
        $order->discount_amount = $discountId ? $order->discount_amount : max(0, $manual);
        $order->save();

        return $this->recalculate($order->fresh(['items', 'discount.items']));
    }

    public function applyPoints(Order $order, int $points): Order
    {
        $this->assertMutable($order);

        if (! $order->customer_id) {
            throw ValidationException::withMessages(['customer_id' => 'Pilih pelanggan untuk menukar poin.']);
        }

        $order->loadMissing('customer');

        if ($points > 0 && (int) $order->customer->points < $points) {
            throw ValidationException::withMessages(['points' => 'Poin pelanggan tidak mencukupi.']);
        }

        $value = $this->loyalty->redeemValue($points);
        $order->points_redeemed = $points;
        $order->points_value = $value;
        $order->save();

        return $this->recalculate($order->fresh(['items', 'discount']));
    }

    public function recalculate(Order $order): Order
    {
        $order->loadMissing(['items', 'discount.items']);
        $subtotal = (float) $order->items->sum(fn ($item) => (float) $item->unit_price * (float) $item->quantity);
        $discount = (float) $order->discount_amount;

        if ($order->discount_id && $order->discount) {
            $discount = $this->discounts->calculate(
                $order->discount,
                $subtotal,
                $order->items->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                ])->all(),
            );
        }

        $taxable = max(0, $subtotal - $discount);
        $pointsValue = (float) $order->points_value;
        $grand = max(0, $taxable + (float) $order->service_charge - $pointsValue);

        $maxPrep = $order->items->loadMissing('product')->max(fn ($item) => $item->product?->prep_minutes ?? 10);

        $order->update([
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_amount' => 0,
            'grand_total' => $grand,
            'estimated_ready_at' => now()->addMinutes((int) $maxPrep),
        ]);

        return $order->fresh(['items.product', 'customer', 'table', 'payments', 'discount']);
    }

    public function hold(Order $order, string $name): Order
    {
        $this->assertMutable($order);

        $name = trim($name);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Nama wajib diisi untuk hold.']);
        }

        $order->notes = $name;
        $order->save();

        $order = $this->transition($order, OrderStatus::Held, 'Order ditahan: '.$name);
        $this->sendToStations($order);

        return $order->fresh(['items', 'histories', 'payments']);
    }

    protected function sendToStations(Order $order): void
    {
        // Masuk dapur/bar = pesanan web dianggap sudah dikonfirmasi kasir.
        if ($order->channel === OrderChannel::Web && $order->confirmed_at === null) {
            $order->forceFill(['confirmed_at' => now()])->save();
        }
        $order->items()->whereNull('sent_at')->update(['sent_at' => now()]);

        $orderId = $order->id;
        dispatch(function () use ($orderId) {
            $fresh = Order::query()->find($orderId);
            if ($fresh) {
                app(PrinterRoutingService::class)->dispatchNetworkTickets($fresh);
            }
        })->afterResponse();
    }

    /**
     * Kasir mengonfirmasi pesanan web: tetap di hold (dibayar nanti), item dikirim ke dapur/bar.
     */
    public function confirmWebOrder(Order $order): Order
    {
        if (! $order->awaitingConfirmation()) {
            throw ValidationException::withMessages(['order' => 'Pesanan ini sudah dikonfirmasi atau ditutup.']);
        }

        $this->recordHistory($order, $order->status?->value, $order->status?->value, 'Pesanan web dikonfirmasi kasir');
        $this->sendToStations($order);

        return $order->fresh(['items', 'histories', 'payments', 'table']);
    }

    public function submit(Order $order, array $data = []): Order
    {
        $this->assertMutable($order);

        if ($order->items()->count() === 0) {
            throw ValidationException::withMessages(['items' => 'Order belum memiliki item.']);
        }

        if (! empty($data['order_type'])) {
            $order->order_type = $data['order_type'];
            // Pesanan web tetap tercatat sebagai web walau tipe order diubah kasir.
            if ($order->channel !== OrderChannel::Web) {
                $order->channel = $this->channelFromType($data['order_type']);
            }
        }

        if (! empty($data['table_id'])) {
            $order = $this->assignTable($order, (int) $data['table_id']);
        }

        $order->save();
        $order = $order->fresh(['items', 'discount']);

        $this->recalculate($order);

        $order = $this->transition($order, OrderStatus::New, 'Order dikirim ke dapur');
        $this->sendToStations($order);

        return $order->fresh(['items', 'histories', 'payments']);
    }

    public function transition(Order $order, OrderStatus $status, ?string $notes = null): Order
    {
        $from = $order->status?->value;

        $order->status = $status;
        if ($status === OrderStatus::Held) {
            $order->held_at = now();
        }
        if ($status === OrderStatus::Cancelled) {
            $order->cancelled_at = now();
            $order->cancel_reason = $notes;
        }
        $order->save();

        $this->recordHistory($order, $from, $status->value, $notes);

        return $order->fresh(['items', 'histories', 'payments']);
    }

    public function checkout(Order $order, array $payment): Order
    {
        return DB::transaction(function () use ($order, $payment) {
            $order = $order->fresh(['items.product', 'discount', 'customer']);
            $this->assertMutable($order);

            if ($order->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Tidak bisa checkout order kosong.']);
            }

            $this->recalculate($order);

            if (in_array($order->status, [OrderStatus::Draft, OrderStatus::Held], true)) {
                $order = $this->submit($order, $payment);
            }

            $amount = (float) ($payment['amount'] ?? $order->grand_total);
            $tendered = (float) ($payment['tendered'] ?? $amount);
            $method = PaymentMethod::from($payment['method'] ?? 'cash');

            $paymentRow = Payment::query()->create([
                'order_id' => $order->id,
                'user_id' => Auth::id(),
                'method' => $method,
                'amount' => min($amount, (float) $order->grand_total),
                'tendered' => $tendered,
                'change_amount' => max(0, $tendered - (float) $order->grand_total),
                'reference' => $payment['reference'] ?? null,
                'status' => 'paid',
            ]);

            if (filled($payment['arrival_source'] ?? null)) {
                $order->arrival_source = $payment['arrival_source'];
                $order->arrival_source_note = $payment['arrival_source'] === 'dll'
                    ? trim((string) ($payment['arrival_source_note'] ?? ''))
                    : null;
            }

            $paid = $order->paidTotal();
            $order->payment_status = $paid + 0.009 >= (float) $order->grand_total
                ? PaymentStatus::Paid
                : ($paid > 0 ? PaymentStatus::Partial : PaymentStatus::Unpaid);
            $order->save();
            // Semua item bisa saja sudah disajikan selama order ditahan.
            $order = $this->syncOrderFromItems($order->fresh(['items']));

            if ($method === PaymentMethod::Qris) {
                app(BankAccountService::class)->credit(
                    (int) $order->outlet_id,
                    (float) $paymentRow->amount,
                    BankMovementType::Qris,
                    $paymentRow,
                    'Pembayaran QRIS '.$order->order_number,
                    now('Asia/Jakarta')->toDateString(),
                );
            }

            return $order->fresh(['items', 'payments', 'customer', 'table']);
        });
    }

    public function complete(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order = $order->fresh(['items.product', 'customer']);

            foreach ($order->items as $item) {
                if ($item->bundle_id) {
                    $item->loadMissing('bundle.items.product');
                    $picks = collect($item->bundle_picks ?? [])->map(fn ($id) => (int) $id);
                    foreach ($item->bundle?->items ?? [] as $bundleItem) {
                        if (filled($bundleItem->choice_group) && ! $picks->contains((int) $bundleItem->product_id)) {
                            continue;
                        }
                        if ($bundleItem->product?->is_stockable) {
                            $this->inventory->decrease(
                                $order->outlet_id,
                                $bundleItem->product_id,
                                (float) $bundleItem->quantity * (float) $item->quantity,
                                StockMovementType::Sale,
                                'Bundle '.$order->order_number,
                                $order,
                                $order->order_number,
                            );
                        }
                    }

                    continue;
                }

                if ($item->product?->is_stockable) {
                    $batchId = $this->inventory->consumeBatches(
                        $order->outlet_id,
                        $item->product_id,
                        (float) $item->quantity,
                    );

                    if ($batchId) {
                        $item->update(['batch_id' => $batchId]);
                    }

                    $this->inventory->decrease(
                        $order->outlet_id,
                        $item->product_id,
                        (float) $item->quantity,
                        StockMovementType::Sale,
                        'Penjualan '.$order->order_number,
                        $order,
                        $order->order_number,
                        $batchId,
                    );
                }
            }

            if ($order->points_redeemed > 0 && $order->customer) {
                $this->loyalty->redeem($order->customer, (int) $order->points_redeemed, $order, 'Tukar poin '.$order->order_number);
            }

            if ($order->customer) {
                $order->customer->increment('total_transaction', (float) $order->grand_total);
                $order->customer->update(['last_transaction_at' => now()]);
                $this->loyalty->earnFromOrder($order);
                $order->customer->refreshMembership();
            }

            $order->completed_at = now();
            $order->save();
            $this->transition($order, OrderStatus::Completed, 'Order selesai');

            if ($order->table_id) {
                $this->tables->release((int) $order->table_id);
            }

            $this->audit->log('completed', 'orders', $order, null, ['total' => $order->grand_total]);

            return $order->fresh(['items', 'payments', 'customer']);
        });
    }

    public function cancel(Order $order, string $reason): Order
    {
        return DB::transaction(function () use ($order, $reason) {
            if ($order->status === OrderStatus::Completed) {
                throw ValidationException::withMessages(['status' => 'Order selesai tidak dapat dibatalkan.']);
            }

            $this->transition($order, OrderStatus::Cancelled, $reason);

            foreach ($order->payments()->where('method', PaymentMethod::Qris->value)->get() as $payment) {
                app(BankAccountService::class)->forget($payment, BankMovementType::Qris);
            }

            if ($order->table_id) {
                $this->tables->release((int) $order->table_id);
            }

            $this->audit->log('cancelled', 'orders', $order, ['status' => $order->status?->value], ['reason' => $reason]);

            return $order->fresh();
        });
    }

    public function assignTable(Order $order, int $tableId): Order
    {
        $this->assertMutable($order);

        if ($order->table_id && $order->table_id !== $tableId) {
            $this->tables->release((int) $order->table_id);
        }

        $this->tables->occupy($tableId, $order);
        $order->update(['table_id' => $tableId, 'order_type' => OrderType::DineIn]);

        return $order->fresh(['table']);
    }

    public function assignCustomer(Order $order, ?int $customerId): Order
    {
        $this->assertMutable($order);
        $order->update(['customer_id' => $customerId]);

        return $order->fresh(['items.product', 'customer', 'table', 'discount']);
    }

    public function updateItemStatus(OrderItem $item, string $status): Order
    {
        if (! in_array($status, ['new', 'preparing', 'ready', 'served'], true)) {
            throw ValidationException::withMessages(['status' => 'Status item tidak valid.']);
        }

        $item->update([
            'status' => $status,
            'confirmed_by' => Auth::id(),
            'confirmed_at' => now(),
        ]);

        $this->audit->log('checked', 'orders', $item->order, ['item' => $item->id], [
            'item' => $item->name,
            'status' => $status,
        ]);

        return $this->syncOrderFromItems($item->order->fresh(['items']));
    }

    public function syncOrderFromItems(Order $order): Order
    {
        if (in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled, OrderStatus::Draft, OrderStatus::Held], true)) {
            return $order;
        }

        $statuses = $order->items->pluck('status');

        if ($statuses->isEmpty()) {
            return $order;
        }

        if ($statuses->every(fn ($status) => $status === 'served')) {
            $order = $order->fresh(['items.product', 'customer', 'payments']);
            if ($order->payment_status === PaymentStatus::Paid) {
                return $this->complete($order);
            }

            return $this->transition($order, OrderStatus::Ready, 'Semua item dikonfirmasi checker');
        }

        if ($statuses->contains('preparing') || $statuses->contains('ready') || $statuses->contains('served')) {
            if (in_array($order->status, [OrderStatus::New], true)) {
                return $this->transition($order, OrderStatus::Preparing, 'Checker memproses item');
            }
        }

        return $order->fresh(['items.product', 'customer', 'table']);
    }

    protected function channelFromType(mixed $type): OrderChannel
    {
        $value = $type instanceof OrderType ? $type->value : (string) $type;

        return match ($value) {
            'pickup' => OrderChannel::Pickup,
            'online' => OrderChannel::Online,
            default => OrderChannel::Pos,
        };
    }

    protected function recordHistory(Order $order, ?string $from, string $to, ?string $notes): void
    {
        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'user_id' => Auth::id(),
            'from_status' => $from,
            'to_status' => $to,
            'notes' => $notes,
        ]);
    }

    protected function assertMutable(Order $order): void
    {
        if (in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)) {
            throw ValidationException::withMessages([
                'status' => 'Order ini sudah ditutup dan tidak dapat diubah.',
            ]);
        }
    }
}
