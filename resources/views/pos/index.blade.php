@extends('layouts.pos')
@section('content')
<div class="flex h-full min-h-0" x-data="posApp()">
    <div class="pos-shell">
        <div class="pos-busy-overlay" x-show="busy && !payOpen" x-cloak x-transition.opacity.duration.150ms>
            <svg class="pos-busy-spinner" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
            </svg>
            <p class="text-sm font-medium text-heading" x-text="busyLabel || 'Memproses…'"></p>
        </div>
        <section class="pos-catalog" :class="busy && !payOpen && 'is-busy'">
            <div class="flex items-center justify-between gap-3 border-b border-[#f0ece7] px-3 py-2 text-xs" x-show="!online" x-cloak>
                <span class="font-medium text-[#d97706]">Mode offline — order akan dikirim saat koneksi kembali.</span>
            </div>
            <button type="button" class="pos-web-alert" x-show="webOrders.length" x-cloak @click="webOpen = true">
                <span class="pos-web-alert-dot" aria-hidden="true"></span>
                <span class="font-semibold">Pesanan web baru</span>
                <span class="flex min-w-0 flex-wrap gap-1.5">
                    <template x-for="web in webOrders.slice(0, 4)" :key="web.id">
                        <span class="rounded-md bg-white/20 px-2 py-0.5 text-xs font-bold" x-text="web.table ? 'Meja ' + web.table : (web.customer || web.order_number)"></span>
                    </template>
                    <span class="text-white/75" x-show="webOrders.length > 4" x-text="'+' + (webOrders.length - 4)"></span>
                </span>
                <span class="ml-auto rounded-full bg-white px-3 py-1 text-xs font-bold text-brand">Lihat</span>
            </button>
            @php
                $categoryCounts = $products->groupBy('category_id')->map->count();
            @endphp
            <div class="pos-toolbar">
                <label class="pos-search">
                    <svg class="pointer-events-none absolute left-4 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-[#8a90a0]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.3-4.3M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15z"/></svg>
                    <input type="search" placeholder="Cari menu…" x-model="search" x-ref="search" @keydown.escape="search = ''; $el.blur()" aria-label="Cari menu">
                    <kbd x-show="!search">/</kbd>
                </label>
                <div class="pos-chips">
                    <button type="button" class="pos-chip" :class="!category ? 'pos-chip-active' : 'pos-chip-idle'" @click="category = null">Semua <small>{{ $products->count() + $bundles->count() }}</small></button>
                    @if ($bundles->isNotEmpty())
                        <button type="button" class="pos-chip" :class="category === 'bundle' ? 'pos-chip-active' : 'pos-chip-idle'" @click="category = 'bundle'">Paket <small>{{ $bundles->count() }}</small></button>
                    @endif
                    @foreach ($categories as $category)
                        <button type="button" class="pos-chip" :class="category == {{ $category->id }} ? 'pos-chip-active' : 'pos-chip-idle'" @click="category = {{ $category->id }}">{{ $category->name }} <small>{{ $categoryCounts[$category->id] ?? 0 }}</small></button>
                    @endforeach
                </div>
            </div>
            <div class="pos-grid">
                @foreach ($bundles as $bundle)
                    @php [$normalMin, $normalMax] = $bundle->normalBounds(); @endphp
                    <article class="menu-card" x-show="(!category || category === 'bundle') && productMatch({{ Js::from(strtolower(trim(($bundle->campaign ? $bundle->campaign.' ' : '').$bundle->name))) }})" @click="beginBundle({{ $bundle->id }})">
                        <div class="menu-card-visual">
                            <img src="{{ $bundle->product?->imageUrl() ?? asset('images/menu/placeholder.svg') }}" alt="{{ $bundle->name }}" class="menu-card-photo" loading="lazy" onerror="this.onerror=null;this.src='{{ asset('images/menu/placeholder.svg') }}'">
                        </div>
                        <div class="menu-card-body">
                            <div class="menu-card-meta">
                                <span class="menu-card-badge">{{ $bundle->campaign ?: 'Paket' }}</span>
                            </div>
                            <h3 class="menu-card-name">{{ $bundle->name }}</h3>
                            @if ($normalMin > (float) $bundle->price)
                                <p class="text-[12px] text-muted line-through">{{ $normalMax > $normalMin ? money($normalMin).' – '.money($normalMax) : money($normalMin) }}</p>
                            @endif
                            <div class="menu-card-foot">
                                <p class="menu-card-price">{{ money($bundle->price) }}</p>
                                <span class="menu-card-add" aria-hidden="true"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-width="2.4" d="M12 5v14M5 12h14"/></svg></span>
                            </div>
                            @if ($bundle->requirement)
                                <p class="text-[11px] text-muted">{{ $bundle->requirement }}</p>
                            @endif
                        </div>
                    </article>
                @endforeach
                @foreach ($products as $product)
                    @php
                        $hasOptions = $product->optionGroups->contains(fn ($g) => $g->options->contains(fn ($o) => $o->is_active));
                        $monogram = collect(preg_split('/\s+/', trim($product->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
                    @endphp
                    <article
                        class="menu-card"
                        x-show="(!category || category == {{ $product->category_id }}) && productMatch('{{ strtolower($product->name) }}')"
                        @click="beginAdd({{ $product->id }}, null, null)"
                    >
                        <div class="menu-card-visual">
                            @if ($product->image)
                                <img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" class="menu-card-photo" loading="lazy" onerror="this.replaceWith(Object.assign(document.createElement('span'), { className: 'menu-card-mono', textContent: {{ Js::from($monogram) }} }))">
                            @else
                                <span class="menu-card-mono">{{ $monogram }}</span>
                            @endif
                        </div>
                        <div class="menu-card-body">
                            <div class="menu-card-meta">
                                <span class="menu-card-badge">{{ $product->is_recommended ? '★ ' : '' }}{{ $product->category?->name }}</span>
                                @if ($hasOptions)
                                    <span class="menu-card-opt">Opsi</span>
                                @endif
                            </div>
                            <h3 class="menu-card-name">{{ $product->name }}</h3>
                            <div class="menu-card-foot">
                                <p class="menu-card-price">{{ money($product->price) }}</p>
                                <span class="menu-card-add" aria-hidden="true"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-width="2.4" d="M12 5v14M5 12h14"/></svg></span>
                            </div>
                            @if ($product->variants->count())
                                <div class="mt-0.5 flex flex-wrap gap-1" @click.stop>
                                    @foreach ($product->variants as $variant)
                                        <button type="button" class="rounded-full border border-[#e6dfd7] bg-white px-2.5 py-1 text-[11px] font-semibold text-heading transition hover:border-heading active:scale-95" @click="beginAdd({{ $product->id }}, {{ $variant->id }}, null)">{{ $variant->name }}</button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        <button type="button" class="pos-cart-fab" @click="cartOpen = true" x-show="!cartOpen">
            <span class="inline-flex items-center gap-2">
                <span class="inline-flex h-7 min-w-7 items-center justify-center rounded-lg bg-white/15 px-1.5 text-[13px] font-bold" x-text="itemCount()"></span>
                Lihat pesanan
            </span>
            <span class="font-bold tabular-nums" x-text="formatMoney(order?.grand_total || 0)"></span>
        </button>

        <div class="pos-cart-backdrop" x-show="cartOpen" x-cloak x-transition.opacity.duration.150ms @click="cartOpen = false"></div>

        <aside
            class="order-panel pos-cart-sheet"
            :class="[cartOpen ? 'flex' : 'hidden lg:flex', (busy && !payOpen) ? 'pointer-events-none' : '']"
        >
            <div class="order-head">
                <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-[#e5e1da] lg:hidden"></div>
                <div class="mb-3 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-[17px] font-bold tracking-tight text-heading">Pesanan <span class="ml-1 rounded-md bg-[#f4f1ec] px-1.5 py-0.5 align-middle text-[12px] font-semibold text-muted" x-show="itemCount()" x-text="itemCount() + ' item'"></span></h2>
                        <p class="mt-0.5 truncate text-[12px] text-muted" x-text="order?.order_number ? order.order_number + (order?.notes ? ' · ' + order.notes : '') : 'Order baru'"></p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <span class="rounded-md bg-brand-soft px-2 py-1 text-[11px] font-semibold text-brand" x-show="order?.status === 'held'" x-cloak>Hold</span>
                        <span class="rounded-md bg-[#f4f1ec] px-2 py-1 text-[11px] font-medium text-muted" x-show="order?.estimated_ready_at && order?.status !== 'held'" x-text="etaLabel()" x-cloak></span>
                        <button type="button" class="pos-hold-btn !h-9 !rounded-xl !px-3 !text-[12px]" @click="openHeldList()" :disabled="busy" title="Order tertunda">
                            Hold
                            <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-md bg-brand px-1 text-[10px] font-bold text-white" x-show="heldCount() > 0" x-text="heldCount()" x-cloak></span>
                        </button>
                        <button type="button" class="flex h-9 w-9 items-center justify-center rounded-xl text-muted hover:bg-[#f4f1ec] lg:hidden" @click="cartOpen = false" aria-label="Tutup">✕</button>
                    </div>
                </div>
                <div class="order-seg">
                    <button type="button" :class="order_type === 'dine_in' && 'is-active'" @click="setOrderType('dine_in')">Makan di sini</button>
                    <button type="button" :class="order_type === 'pickup' && 'is-active'" @click="setOrderType('pickup')">Bawa pulang</button>
                    <button type="button" :class="order_type === 'online' && 'is-active'" @click="setOrderType('online')">Online</button>
                </div>
                <div class="mt-2.5" x-show="needsTable()" x-cloak>
                    <select class="order-select" x-model="table_id" aria-label="Nomor meja">
                        <option value="">Pilih nomor meja</option>
                        <template x-for="table in tables" :key="table.id">
                            <option :value="String(table.id)" x-text="'Meja ' + table.code"></option>
                        </template>
                    </select>
                </div>
            </div>

            <div class="flex-1 overflow-y-auto px-5 py-1">
                <template x-if="!order || !order.items?.length">
                    <div class="flex h-full min-h-40 flex-col items-center justify-center px-6 text-center">
                        <span class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-[#f4f1ec] text-[#8a90a0]"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M3 3h2l2.4 12.2a2 2 0 002 1.6h7.7a2 2 0 002-1.5L21 8H6"/><circle cx="10" cy="20" r="1.2"/><circle cx="17" cy="20" r="1.2"/></svg></span>
                        <p class="text-[15px] font-semibold text-heading">Belum ada item</p>
                        <p class="mt-1 text-[13px] text-muted">Ketuk menu di kiri, atau tekan <kbd class="rounded border border-[#e3ddd3] px-1.5 text-[11px] font-semibold">/</kbd> untuk cari.</p>
                    </div>
                </template>
                <template x-for="item in (order?.items || [])" :key="item.id">
                    <div class="order-item">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="line-clamp-2 text-[14.5px] font-semibold leading-snug text-heading" x-text="item.name"></p>
                                <p class="mt-0.5 text-[12.5px] tabular-nums text-muted" x-text="formatMoney(item.unit_price) + ' / item'"></p>
                                <span class="mt-1.5 inline-flex items-center gap-1 rounded-full bg-[#eaf6ee] px-2 py-0.5 text-[10px] font-semibold text-[#166534]" x-show="item.sent_at" x-cloak>
                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M5 13l4 4L19 7"/></svg>
                                    Terkirim ke dapur
                                </span>
                            </div>
                            <p class="shrink-0 text-[14.5px] font-bold tabular-nums text-heading" x-text="formatMoney(item.total)"></p>
                        </div>
                        <div class="mt-2.5 flex items-center gap-2">
                            <div class="order-qty">
                                <button type="button" @click="changeQty(item, -1)" aria-label="Kurangi">−</button>
                                <span x-text="Number(item.quantity)"></span>
                                <button type="button" @click="changeQty(item, 1)" aria-label="Tambah">+</button>
                            </div>
                            <input class="order-note" placeholder="Catatan" x-model="item.notes" @change="updateItem(item)">
                            <button type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-[#9aa0ad] transition hover:bg-[#fdecec] hover:text-[#b42318]" @click="removeItem(item.id)" title="Hapus" aria-label="Hapus item">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 002 2h8a2 2 0 002-2l1-12M9 7V4h6v3"/></svg>
                            </button>
                        </div>
                    </div>
                </template>
            </div>

            <div class="order-foot">
                <div class="order-row text-muted">
                    <span>Subtotal</span>
                    <span class="font-semibold tabular-nums text-heading" x-text="formatMoney(order?.subtotal || 0)"></span>
                </div>
                <div class="flex items-center gap-2">
                    <select class="order-select !h-10 !text-[13px]" x-model="discount_id" @change="applyDiscount()" aria-label="Diskon">
                        <option value="">Tanpa diskon</option>
                        @foreach ($discounts as $discount)
                            <option value="{{ $discount->id }}">{{ $discount->name }} · {{ $discount->valueLabel() }}</option>
                        @endforeach
                    </select>
                    <span class="shrink-0 text-[13.5px] font-semibold tabular-nums" :class="Number(order?.discount_amount || 0) > 0 ? 'text-[#15803d]' : 'text-muted'" x-text="discountLine()"></span>
                </div>
                <p class="text-[11.5px] text-[#c2410c]" x-show="discountHint()" x-text="discountHint()" x-cloak></p>
                <div class="order-row text-muted" x-show="Number(order?.tax_amount || 0) > 0" x-cloak>
                    <span>Charge</span>
                    <span class="font-semibold tabular-nums text-heading" x-text="formatMoney(order?.tax_amount || 0)"></span>
                </div>
                <p class="rounded-xl bg-brand-soft px-3 py-2 text-[12px] font-medium text-brand" x-show="notice" x-text="notice" x-cloak></p>
                <p class="text-center text-[12px] font-medium text-[#c2410c]" x-show="order?.items?.length && needsTable() && !table_id" x-cloak>Pilih nomor meja dulu untuk bayar.</p>
                <div class="grid grid-cols-[auto_1fr] gap-2 pt-1">
                    <button type="button" class="pos-hold-btn" @click="hold()" :disabled="!order?.items?.length || busy" title="Simpan sebagai hold">
                        <svg x-show="busy && busyLabel === 'Menyimpan hold…'" x-cloak class="h-3.5 w-3.5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                            <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                        </svg>
                        <svg x-show="!(busy && busyLabel === 'Menyimpan hold…')" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 9v6m4-6v6M12 21a9 9 0 110-18 9 9 0 010 18z"/></svg>
                        Hold
                    </button>
                    <button type="button" class="pos-pay-btn" @click="openPay()" :disabled="!canPay()">
                        <span class="text-[16px] font-bold">Bayar</span>
                        <span class="text-[19px] font-bold tabular-nums tracking-tight" x-text="formatMoney(order?.grand_total || 0)"></span>
                    </button>
                </div>
            </div>
        </aside>
    </div>

    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4" x-show="optionOpen" x-cloak x-transition.opacity.duration.150ms @click.self="!busy && (optionOpen = false)">
        <div class="pay-modal !max-w-[480px]" x-show="optionOpen" x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 translate-y-2 scale-[0.98]" x-transition:enter-end="opacity-100 translate-y-0 scale-100">
            <div class="pay-modal-hero">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-white/45">Pilih opsi</p>
                        <p class="mt-0.5 truncate text-[15px] font-semibold text-white" x-text="optionProduct?.name || ''"></p>
                    </div>
                    <p class="shrink-0 text-[18px] font-semibold text-white" x-text="formatMoney(optionPreviewTotal())"></p>
                </div>
            </div>
            <div class="max-h-[55vh] space-y-5 overflow-y-auto px-6 py-5">
                <template x-for="group in (optionProduct?.option_groups || [])" :key="group.id">
                    <div>
                        <div class="mb-2.5 flex items-center justify-between gap-2">
                            <p class="text-[12px] font-semibold text-heading" x-text="group.name"></p>
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide" :class="group.is_required ? 'bg-brand-soft text-brand' : 'bg-[#f3f0ec] text-muted'" x-text="group.is_required ? 'Wajib' : 'Opsional'"></span>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="opt in (group.options || []).filter(o => o.is_active)" :key="opt.id">
                                <button
                                    type="button"
                                    class="pos-opt-chip min-w-[calc(50%-0.25rem)]"
                                    :class="optionSelected.includes(Number(opt.id)) ? 'pos-opt-chip-active' : 'pos-opt-chip-idle'"
                                    @click="toggleOption(group, opt.id)"
                                >
                                    <span class="truncate" x-text="opt.name"></span>
                                    <span class="shrink-0 text-[11px] opacity-70" x-text="Number(opt.price_adjustment) > 0 ? ('+ ' + formatMoney(opt.price_adjustment)) : ''"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </template>

                <div class="flex items-center justify-between gap-3 rounded-xl border border-[#ebe7e2] bg-[#faf9f7] px-3 py-2.5">
                    <p class="text-[12px] font-semibold text-heading">Jumlah</p>
                    <div class="order-qty">
                        <button type="button" @click="optionQty = Math.max(1, Number(optionQty) - 1)">−</button>
                        <span x-text="optionQty"></span>
                        <button type="button" @click="optionQty = Number(optionQty) + 1">+</button>
                    </div>
                </div>
                <p class="text-xs font-medium text-brand" x-show="optionNotice" x-text="optionNotice"></p>
            </div>
            <div class="grid grid-cols-2 gap-2 border-t border-[#f0ece7] px-6 py-4">
                <button type="button" class="btn-ghost !rounded-xl" @click="optionOpen = false">Batal</button>
                <button type="button" class="btn-brand !rounded-xl" @click="confirmOptions()" :disabled="busy">Tambah ke order</button>
            </div>
        </div>
    </div>

    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4" x-show="bundleOpen" x-cloak x-transition.opacity.duration.150ms @click.self="!busy && (bundleOpen = false)">
        <div class="pay-modal !max-w-[480px]" x-show="bundleOpen">
            <div class="pay-modal-hero">
                <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-white/45" x-text="bundleDraft?.campaign || 'Paket'"></p>
                <p class="mt-0.5 text-[15px] font-semibold text-white" x-text="bundleDraft?.name || ''"></p>
            </div>
            <div class="max-h-[55vh] space-y-5 overflow-y-auto px-6 py-5">
                <template x-for="group in (bundleDraft?.groups || [])" :key="group.name">
                    <div>
                        <p class="mb-2.5 text-[12px] font-semibold text-heading" x-text="'Pilih ' + group.name"></p>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="opt in group.options" :key="opt.product_id">
                                <button type="button" class="pos-opt-chip" :class="Number(bundlePicks[group.name]) === Number(opt.product_id) ? 'pos-opt-chip-active' : 'pos-opt-chip-idle'" @click="bundlePicks[group.name] = Number(opt.product_id)">
                                    <span x-text="opt.name"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </template>
                <label class="flex items-start gap-2.5 rounded-xl border border-[#ebe7e2] bg-[#faf9f7] px-3 py-2.5 text-sm" x-show="bundleDraft?.requirement">
                    <input type="checkbox" class="mt-0.5 rounded border-line text-brand focus:ring-brand/20" x-model="bundleConfirmed">
                    <span x-text="bundleDraft?.requirement"></span>
                </label>
                <p class="text-xs font-medium text-brand" x-show="bundleNotice" x-text="bundleNotice"></p>
            </div>
            <div class="grid grid-cols-2 gap-2 border-t border-[#f0ece7] px-6 py-4">
                <button type="button" class="btn-ghost !rounded-xl" @click="bundleOpen = false">Batal</button>
                <button type="button" class="btn-brand !rounded-xl" @click="confirmBundle()" :disabled="busy">Tambah ke order</button>
            </div>
        </div>
    </div>

    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4" x-show="payOpen" x-cloak x-transition.opacity.duration.150ms @click.self="!busy && (payOpen = false)">
        <div class="pay-modal relative" x-show="payOpen" x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 translate-y-2 scale-[0.98]" x-transition:enter-end="opacity-100 translate-y-0 scale-100">
            <div class="pay-modal-hero">
                <div class="flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-white/45">Pembayaran</p>
                        <p class="mt-0.5 truncate text-[13px] text-white/70" x-text="order?.order_number || 'Draft'"></p>
                    </div>
                    <p class="shrink-0 text-[20px] font-semibold leading-none tracking-tight text-white" x-text="formatMoney(grandTotal())"></p>
                </div>
                <p class="mt-2 text-[12px] text-white/50" x-show="Number(order?.discount_amount || 0) > 0">
                    Diskon <span x-text="discountLine()"></span>
                </p>
            </div>
            <div class="px-6 py-5">
                <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-muted">Metode bayar</p>
                <div class="mt-2.5 grid grid-cols-2 gap-2">
                    <template x-for="m in paymentMethods" :key="m.id">
                        <button type="button" class="pay-method" :class="method === m.id ? 'pay-method-active' : ''" @click="!busy && setMethod(m.id)" :disabled="busy">
                            <span class="block text-[13px] font-semibold" x-text="m.label"></span>
                            <span class="mt-0.5 block text-[11px] opacity-60" x-text="m.hint"></span>
                        </button>
                    </template>
                </div>

                <div class="mt-5 space-y-3" x-show="method === 'cash'">
                    <div>
                        <label class="label">Uang diterima</label>
                        <input class="input !text-lg !font-semibold" type="text" inputmode="numeric" autocomplete="off" :value="formatRupiah(tendered)" @input="onTenderedInput($event)" placeholder="Rp 0" :disabled="busy">
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <template x-for="preset in cashPresets()" :key="preset">
                                <button type="button" class="rounded-full border border-[#e8e8e8] bg-[#fafafa] px-2.5 py-1 text-[11px] font-medium text-heading transition hover:border-heading hover:bg-white disabled:opacity-50" @click="tendered = preset" :disabled="busy" x-text="preset === grandTotal() ? 'Pas' : formatMoney(preset)"></button>
                            </template>
                        </div>
                    </div>
                    <div class="flex items-center justify-between rounded-2xl bg-[#f6f6f6] px-4 py-3.5">
                        <span class="text-[13px] text-muted">Kembalian</span>
                        <span class="text-[22px] font-semibold tracking-tight text-heading" x-text="formatMoney(changeDue())"></span>
                    </div>
                    <p class="text-xs font-medium text-brand" x-show="cashShort()">Uang diterima masih kurang dari total.</p>
                </div>

                <p class="mt-4 text-xs text-muted" x-show="method !== 'cash'">Nominal akan dicatat sesuai total order.</p>

                <div class="mt-5">
                    <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-muted">Sumber kedatangan</p>
                    <p class="mt-1 text-[12px] text-muted">Customer tahu cafe ini dari mana?</p>
                    <div class="mt-2.5 grid grid-cols-2 gap-2">
                        <template x-for="source in arrivalSources" :key="source.id">
                            <button type="button" class="pay-method" :class="arrivalSource === source.id ? 'pay-method-active' : ''" @click="!busy && (arrivalSource = source.id)" :disabled="busy">
                                <span class="block text-[13px] font-semibold" x-text="source.label"></span>
                            </button>
                        </template>
                    </div>
                    <div class="mt-3" x-show="arrivalSource === 'dll'" x-cloak>
                        <label class="label">Lainnya</label>
                        <input class="input" type="text" maxlength="80" x-model="arrivalNote" placeholder="Tulis sumbernya" :disabled="busy">
                    </div>
                </div>

                <p class="mt-3 text-xs font-medium text-brand" x-show="notice" x-text="notice"></p>

                <div class="mt-6 grid grid-cols-2 gap-2">
                    <button type="button" class="btn-ghost !rounded-xl" @click="payOpen = false" :disabled="busy">Batal</button>
                    <button type="button" class="btn-brand !rounded-xl inline-flex items-center justify-center gap-2" @click="checkout()" :disabled="!canCompletePay() || busy">
                        <svg x-show="busy" x-cloak class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                            <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                        </svg>
                        <span x-text="busy ? 'Memproses…' : 'Selesaikan'"></span>
                    </button>
                </div>
            </div>

            <div class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-3 rounded-2xl bg-white/80 backdrop-blur-[2px]" x-show="busy" x-cloak>
                <svg class="h-8 w-8 animate-spin text-brand" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                    <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                </svg>
                <p class="text-sm font-medium text-heading">Memproses pembayaran…</p>
            </div>
        </div>
    </div>

    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4" x-show="invoiceOpen" x-cloak x-transition.opacity.duration.150ms @click.self="!invoiceBusy && skipInvoice()">
        <div class="pay-modal" x-show="invoiceOpen" x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 translate-y-2 scale-[0.98]" x-transition:enter-end="opacity-100 translate-y-0 scale-100">
            <div class="pay-modal-hero">
                <div class="flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-white/45">Invoice WhatsApp</p>
                        <p class="mt-0.5 truncate text-[13px] text-white/70" x-text="invoiceOrder?.order_number || ''"></p>
                    </div>
                    <p class="shrink-0 text-[20px] font-semibold leading-none tracking-tight text-white" x-text="formatMoney(invoiceOrder?.grand_total || 0)"></p>
                </div>
            </div>
            <div class="px-6 py-5">
                <p class="text-[13px] text-heading">Kirim invoice ke WhatsApp customer?</p>
                <p class="mt-1 text-xs text-muted">Minta nomor WA customer, lalu kirim. Atau lewati jika tidak perlu.</p>
                <div class="mt-4">
                    <label class="label">Nomor WhatsApp</label>
                    <input class="input" type="tel" inputmode="tel" x-model="invoicePhone" placeholder="08xxxxxxxxxx atau 628…" @keydown.enter.prevent="sendInvoice()">
                </div>
                <p class="mt-3 text-xs font-medium text-brand" x-show="invoiceNotice" x-text="invoiceNotice"></p>
                <div class="mt-6 grid grid-cols-2 gap-2">
                    <button type="button" class="btn-ghost !rounded-xl" @click="skipInvoice()" :disabled="invoiceBusy">Lewati</button>
                    <button type="button" class="btn-brand !rounded-xl inline-flex items-center justify-center gap-2" @click="sendInvoice()" :disabled="invoiceBusy || !invoicePhone">
                        <svg x-show="invoiceBusy" x-cloak class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                            <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                        </svg>
                        <span x-text="invoiceBusy ? 'Mengirim…' : 'Kirim WA'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" x-show="openHeld" x-cloak x-transition.opacity.duration.150ms @click.self="!busy && (openHeld = false)">
        <div class="card relative w-full max-w-lg p-6" x-show="openHeld" x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 translate-y-2 scale-[0.98]" x-transition:enter-end="opacity-100 translate-y-0 scale-100">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-lg font-semibold">Order tertunda</h3>
                    <p class="mt-1 text-sm text-muted">Draft &amp; hold — pilih untuk dilanjutkan ke keranjang.</p>
                </div>
                <span class="rounded-full bg-brand-soft px-2.5 py-1 text-xs font-semibold text-brand" x-text="heldCount()"></span>
            </div>
            <div class="relative mt-4 max-h-80 space-y-2 overflow-y-auto">
                <template x-for="held in visibleHeld()" :key="held.id">
                    <button type="button" class="flex w-full items-center justify-between gap-3 rounded-xl border border-line px-4 py-3 text-left transition hover:border-brand hover:bg-brand-soft disabled:opacity-50" @click="recall(held.id)" :disabled="busy">
                        <span>
                            <span class="block text-sm font-semibold text-heading"><span class="mr-1.5 rounded-md bg-heading px-1.5 py-0.5 text-[11px] font-bold text-white" x-show="held.table" x-text="'Meja ' + held.table"></span><span x-text="held.customer || held.order_number"></span></span>
                            <span class="mt-0.5 block text-xs text-muted" x-text="heldMeta(held)"></span>
                            <span class="mt-0.5 block text-xs text-muted" x-text="held.held_label"></span>
                        </span>
                        <span class="text-right">
                            <span class="block text-sm font-semibold text-heading" x-text="formatMoney(held.grand_total)"></span>
                            <span class="mt-0.5 block text-xs font-medium text-brand">Lanjutkan</span>
                        </span>
                    </button>
                </template>
                <p class="py-8 text-center text-sm text-muted" x-show="heldCount() === 0">Tidak ada order tertunda.</p>
                <div class="absolute inset-0 flex flex-col items-center justify-center gap-2 rounded-xl bg-white/80 backdrop-blur-[1px]" x-show="busy && openHeld" x-cloak>
                    <svg class="h-7 w-7 animate-spin text-brand" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                        <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                    </svg>
                    <p class="text-xs font-medium text-heading" x-text="busyLabel || 'Memuat…'"></p>
                </div>
            </div>
            <div class="mt-4 flex justify-end">
                <button class="btn-ghost" @click="openHeld = false" :disabled="busy">Tutup</button>
            </div>
        </div>
    </div>
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" x-show="webOpen" x-cloak x-transition.opacity.duration.150ms @click.self="!webBusy && (webOpen = false)">
        <div class="card relative flex max-h-[88vh] w-full max-w-xl flex-col p-6">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-lg font-semibold">Pesanan web</h3>
                    <p class="mt-1 text-sm text-muted">Pesanan dari scan QR. Konfirmasi agar dikirim ke bar/dapur, lalu antar ke meja. Pembayaran tetap di kasir.</p>
                </div>
                <span class="rounded-full bg-brand-soft px-2.5 py-1 text-xs font-semibold text-brand" x-text="webOrders.length"></span>
            </div>
            <div class="mt-4 min-h-0 flex-1 space-y-3 overflow-y-auto">
                <template x-for="web in webOrders" :key="web.id">
                    <article class="rounded-xl border border-line p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-start gap-3">
                                <div class="flex h-14 min-w-14 shrink-0 flex-col items-center justify-center rounded-xl bg-heading px-2 text-white" :class="!web.table && '!bg-[#efebe6] !text-heading'">
                                    <span class="text-[9px] font-semibold uppercase tracking-[0.14em] opacity-70">Meja</span>
                                    <span class="text-lg font-bold leading-none" x-text="web.table || '—'"></span>
                                </div>
                                <div class="min-w-0">
                                <p class="text-sm font-semibold text-heading" x-text="web.customer || web.order_number"></p>
                                <p class="mt-0.5 text-xs text-muted" x-text="[web.table ? `Antar ke Meja ${web.table}` : 'Tanpa meja', web.order_number, web.held_label].filter(Boolean).join(' · ')"></p>
                                <p class="mt-0.5 text-xs text-muted" x-show="web.phone" x-text="'HP ' + web.phone"></p>
                                </div>
                            </div>
                            <span class="shrink-0 text-sm font-bold text-heading" x-text="formatMoney(web.grand_total)"></span>
                        </div>
                        <ul class="mt-3 space-y-1 border-t border-dashed border-line pt-3 text-sm">
                            <template x-for="(item, i) in web.items" :key="i">
                                <li>
                                    <div class="flex justify-between gap-3">
                                        <span class="text-heading"><b x-text="Number(item.quantity).toLocaleString('id-ID') + '×'"></b> <span x-text="item.name"></span></span>
                                        <span class="text-muted" x-text="formatMoney(item.total)"></span>
                                    </div>
                                    <p class="text-xs text-muted" x-show="item.notes" x-text="'Catatan: ' + item.notes"></p>
                                </li>
                            </template>
                        </ul>
                        <p class="mt-2 rounded-lg bg-[#faf6f0] px-3 py-2 text-xs text-heading" x-show="web.note" x-text="'Catatan pelanggan: ' + web.note"></p>
                        <div class="mt-3 grid grid-cols-[auto_auto_1fr] gap-2">
                            <button type="button" class="btn-ghost !h-10 !px-3 text-[#b42318]" @click="rejectWeb(web)" :disabled="webBusy">Tolak</button>
                            <button type="button" class="btn-ghost !h-10 !px-3" @click="webOpen = false; recall(web.id)" :disabled="webBusy || busy">Buka</button>
                            <button type="button" class="btn-primary !h-10" @click="confirmWeb(web)" :disabled="webBusy">Konfirmasi &amp; proses</button>
                        </div>
                    </article>
                </template>
                <p class="py-8 text-center text-sm text-muted" x-show="!webOrders.length">Tidak ada pesanan web yang menunggu.</p>
            </div>
            <div class="mt-4 flex justify-end">
                <button class="btn-ghost" @click="webOpen = false" :disabled="webBusy">Tutup</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
function posApp() {
    return {
        order: null, search: '', category: null, order_type: 'dine_in', table_id: '',
        discount_id: '', method: 'cash', tendered: 0, payOpen: false, openHeld: false, busy: false, busyLabel: '', notice: '',
        arrivalSource: '', arrivalNote: '',
        arrivalSources: @json(collect(config('pos.arrival_sources'))->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values()),
        cartOpen: false,
        optionOpen: false,
        bundleOpen: false,
        bundleDraft: null,
        bundlePicks: {},
        bundleConfirmed: false,
        bundleNotice: '',
        optionProduct: null,
        optionVariantId: null,
        optionBundleId: null,
        optionSelected: [],
        optionQty: 1,
        optionNotice: '',
        webOrders: [], webOpen: false, webBusy: false, webSeen: null,
        invoiceOpen: false, invoiceOrder: null, invoicePhone: '', invoiceBusy: false, invoiceNotice: '',
        paymentMethods: [
            { id: 'cash', label: 'Tunai', hint: 'Hitung kembalian' },
            { id: 'qris', label: 'QRIS', hint: 'Scan QR' },
        ],
        // Suara notifikasi ditanam langsung (base64) supaya tidak kena blokir 403 dari server untuk file .mp3.
        soundSrc: @js(is_file(public_path('sounds/web-order.mp3')) ? 'data:audio/mpeg;base64,'.base64_encode(file_get_contents(public_path('sounds/web-order.mp3'))) : ''),
        heldOrders: @json($heldOrders),
        tables: @json($tables),
        online: navigator.onLine,
        images: @json($productImages),
        placeholder: @json(asset('images/menu/placeholder.svg')),
        discountCatalog: @json($discountCatalog),
        productCatalog: @json($productCatalog),
        bundleCatalog: @json($bundles->map(fn ($bundle) => $bundle->toPosArray())->values()),
        init() {
            window.addEventListener('online', () => { this.online = true; this.flushQueue(); });
            window.addEventListener('offline', () => { this.online = false; });
            this.restoreDraft();
            // Shortcut kasir: "/" fokus ke pencarian menu.
            window.addEventListener('keydown', (e) => {
                if (e.key === '/' && !/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || '') && !this.payOpen) {
                    e.preventDefault();
                    this.$refs.search?.focus();
                }
            });
            this.loadHeld();
            this.pollWeb();
            this.startWebTicker();
            document.addEventListener('pointerdown', () => this.unlockSound(), { once: true });
            // Begitu tab POS dibuka lagi, langsung cek tanpa menunggu tick.
            document.addEventListener('visibilitychange', () => { if (!document.hidden) this.pingWeb(); });
        },
        startWebTicker() {
            // Timer di Web Worker: tidak diperlambat Chrome saat tab POS di belakang / tidak aktif.
            let tick = 0;
            const onTick = () => {
                tick++;
                if (tick % 2 === 0) this.pingWeb();                          // cek pesanan baru tiap 2 detik
                if (tick % 3 === 0 && this.pendingWeb().length) this.beep(); // bunyi ulang tiap 3 detik
            };
            try {
                const code = 'setInterval(() => postMessage(1), 1000);';
                const worker = new Worker(URL.createObjectURL(new Blob([code], { type: 'text/javascript' })));
                worker.onmessage = onTick;
            } catch (e) {
                setInterval(onTick, 1000);
            }
        },
        async pingWeb() {
            if (!this.online || this._pinging) return;
            this._pinging = true;
            try {
                const res = await fetch(this.appUrl('{{ route('pos.web-orders.ping', absolute: false) }}'), { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!res.ok) return;
                const ping = await res.json();
                const known = this.webOrders.length ? Math.max(...this.webOrders.map((web) => web.id)) : 0;
                if (ping.count !== this.webOrders.length || ping.last_id !== known) await this.pollWeb();
            } catch (e) {
            } finally {
                this._pinging = false;
            }
        },
        async pollWeb() {
            if (!this.online) return;
            try {
                const list = await this.request('{{ route('pos.web-orders', absolute: false) }}', { headers: await this.csrf() });
                const ids = list.map((web) => web.id);
                const fresh = this.webSeen === null ? [] : list.filter((web) => !this.webSeen.includes(web.id));
                this.webSeen = [...new Set([...(this.webSeen || []), ...ids])];
                this.webOrders = list;
                if (fresh.length) this.announceWeb(fresh);
            } catch (e) {}
        },
        pendingWeb() {
            // Pesanan yang sedang dibuka di keranjang tidak perlu terus dibunyikan.
            return this.webOrders.filter((web) => web.id !== this.order?.id);
        },
        announceWeb(fresh) {
            this.beep();
            const first = fresh[0];
            const tables = fresh.map((web) => web.table ? `Meja ${web.table}` : (web.customer || web.order_number));
            const title = fresh.length > 1 ? `Pesanan baru: ${tables.join(', ')}` : `${tables[0]} · pesanan baru`;
            const text = fresh.length > 1 ? `${fresh.length} pesanan dari web menunggu konfirmasi.` : `${first.customer || first.order_number} · ${this.formatMoney(first.grand_total)} · antar ke meja`;
            if (window.Swal) {
                Swal.fire({ toast: true, position: 'top-end', icon: 'info', title, text, showConfirmButton: true, confirmButtonText: 'Lihat', confirmButtonColor: '#1a2f5a', timer: 15000, timerProgressBar: true })
                    .then((result) => { if (result.isConfirmed) this.webOpen = true; });
            }
            if ('Notification' in window && Notification.permission === 'granted' && document.hidden) {
                new Notification(title, { body: text });
            }
        },
        soundGain: 3.2,
        audioCtx() {
            if (!this._audio) {
                const Ctx = window.AudioContext || window.webkitAudioContext;
                if (!Ctx) return null;
                this._audio = new Ctx();
            }
            return this._audio;
        },
        async loadSoundBuffer() {
            if (this._soundBuffer || !this.soundSrc) return this._soundBuffer;
            const ctx = this.audioCtx();
            if (!ctx) return null;
            const bytes = Uint8Array.from(atob(this.soundSrc.split(',')[1]), (c) => c.charCodeAt(0));
            this._soundBuffer = await ctx.decodeAudioData(bytes.buffer);
            return this._soundBuffer;
        },
        async beep() {
            // Suara notifikasi pesanan web, dikeraskan lewat Web Audio (gain + limiter supaya tidak pecah).
            if (!this.soundSrc) return this.fallbackBeep();
            try {
                const ctx = this.audioCtx();
                if (ctx.state === 'suspended') await ctx.resume();
                const buffer = await this.loadSoundBuffer();
                const source = ctx.createBufferSource();
                source.buffer = buffer;
                const gain = ctx.createGain();
                gain.gain.value = this.soundGain;
                const limiter = ctx.createDynamicsCompressor();
                limiter.threshold.value = -4;
                limiter.knee.value = 0;
                limiter.ratio.value = 20;
                limiter.attack.value = 0.002;
                limiter.release.value = 0.1;
                source.connect(gain).connect(limiter).connect(ctx.destination);
                source.start();
            } catch (e) {
                const sound = this._sound || (this._sound = new Audio(this.soundSrc));
                sound.volume = 1;
                sound.currentTime = 0;
                sound.play().catch(() => this.fallbackBeep());
            }
        },
        unlockSound() {
            // Browser baru mengizinkan suara setelah ada klik di halaman.
            const ctx = this.audioCtx();
            if (ctx?.state === 'suspended') ctx.resume();
            this.loadSoundBuffer().catch(() => {});
        },
        fallbackBeep() {
            try {
                const ctx = this.audioCtx();
                [0, 0.22, 0.44].forEach((at, i) => {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.frequency.value = i === 2 ? 1320 : 880;
                    gain.gain.setValueAtTime(0.0001, ctx.currentTime + at);
                    gain.gain.exponentialRampToValueAtTime(0.35, ctx.currentTime + at + 0.02);
                    gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + at + 0.18);
                    osc.connect(gain).connect(ctx.destination);
                    osc.start(ctx.currentTime + at);
                    osc.stop(ctx.currentTime + at + 0.2);
                });
            } catch (e) {}
        },
        async confirmWeb(web) {
            this.webBusy = true;
            try {
                await this.request(`/pos/${web.id}/confirm-web`, { method: 'POST', headers: await this.csrf() });
                this.webOrders = this.webOrders.filter((item) => item.id !== web.id);
                this.notice = `${web.table ? 'Meja ' + web.table : (web.customer || web.order_number)} dikonfirmasi & dikirim ke bar/dapur — antar ke meja. Bayar lewat daftar Hold.`;
                if (!this.webOrders.length) this.webOpen = false;
                await this.loadHeld();
            } catch (e) {
                this.notice = e.message || 'Gagal konfirmasi pesanan web.';
            } finally {
                this.webBusy = false;
            }
        },
        async rejectWeb(web) {
            let reason = '';
            if (window.Swal) {
                const result = await Swal.fire({ title: 'Tolak pesanan?', text: `${web.customer || web.order_number} akan dibatalkan.`, input: 'text', inputPlaceholder: 'Alasan (opsional), mis. menu habis', showCancelButton: true, confirmButtonText: 'Tolak', cancelButtonText: 'Batal', confirmButtonColor: '#b42318' });
                if (!result.isConfirmed) return;
                reason = result.value || '';
            } else if (!confirm('Tolak pesanan ini?')) {
                return;
            }
            this.webBusy = true;
            try {
                await this.request(`/pos/${web.id}/reject-web`, { method: 'POST', headers: await this.csrf(), body: JSON.stringify({ reason }) });
                this.webOrders = this.webOrders.filter((item) => item.id !== web.id);
                await this.loadHeld();
            } catch (e) {
                this.notice = e.message || 'Gagal menolak pesanan.';
            } finally {
                this.webBusy = false;
            }
        },
        itemCount() {
            return (this.order?.items || []).reduce((n, i) => n + Number(i.quantity || 0), 0);
        },
        visibleHeld() {
            return (this.heldOrders || []).filter((held) => held.id !== this.order?.id);
        },
        heldCount() {
            return this.visibleHeld().length;
        },
        heldMeta(held) {
            const status = held.status === 'draft' ? 'Draft' : 'Hold';
            const parts = [
                held.awaiting ? 'Web · Menunggu konfirmasi' : (held.web ? 'Web' : null),
                status,
                held.order_type_label || held.order_type,
                held.table ? `Meja ${held.table}` : null,
                `${held.items_count || 0} item`,
            ].filter(Boolean);
            return parts.join(' · ');
        },
        async openHeldList() {
            await this.runBusy('Memuat hold…', async () => {
                await this.loadHeld();
            });
            this.openHeld = true;
        },
        async loadHeld() {
            try {
                this.heldOrders = await this.request('{{ route('pos.held', absolute: false) }}', { headers: await this.csrf() });
            } catch (e) {}
        },
        async runBusy(label, fn) {
            const nested = this.busy;
            if (! nested) {
                this.busy = true;
                this.busyLabel = label || 'Memproses…';
            } else if (label) {
                this.busyLabel = label;
            }
            try {
                return await fn();
            } finally {
                if (! nested) {
                    this.busy = false;
                    this.busyLabel = '';
                }
            }
        },
        channel() {
            return this.order_type === 'pickup' ? 'pickup' : (this.order_type === 'online' ? 'online' : 'pos');
        },
        etaLabel() {
            if (!this.order?.estimated_ready_at) return '';
            const date = new Date(this.order.estimated_ready_at);
            return 'ETA ' + date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        },
        productMatch(name) { return !this.search || name.includes(this.search.toLowerCase()); },
        itemImage(item) { return item.image_url || this.images[item.product_id] || this.placeholder; },
        formatMoney(v) { return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(v || 0); },
        selectedDiscount() {
            return (this.discountCatalog || []).find((d) => String(d.id) === String(this.discount_id)) || null;
        },
        discountLine() {
            const amount = Number(this.order?.discount_amount || 0);
            return amount > 0 ? '- ' + this.formatMoney(amount) : this.formatMoney(0);
        },
        discountHint() {
            const promo = this.selectedDiscount();
            if (!promo || !this.order) return '';
            const amount = Number(this.order.discount_amount || 0);
            const subtotal = Number(this.order.subtotal || 0);
            if (promo.minimum > 0 && subtotal < promo.minimum) {
                return 'Belum dapat diskon. Min. transaksi ' + this.formatMoney(promo.minimum);
            }
            if (amount > 0 && promo.maximum !== null && amount >= promo.maximum) {
                return promo.value_label + ' · dipotong maks ' + this.formatMoney(promo.maximum);
            }
            return amount > 0 ? 'Potongan ' + promo.value_label : '';
        },
        parseRupiah(value) {
            return Number(String(value ?? '').replace(/[^\d]/g, '')) || 0;
        },
        formatRupiah(value) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(this.parseRupiah(value));
        },
        onTenderedInput(event) {
            this.tendered = this.parseRupiah(event.target.value);
            event.target.value = this.formatRupiah(this.tendered);
        },
        grandTotal() { return Number(this.order?.grand_total || 0); },
        tenderedAmount() { return Number(this.tendered || 0); },
        changeDue() { return Math.max(0, this.tenderedAmount() - this.grandTotal()); },
        cashShort() { return this.method === 'cash' && this.tenderedAmount() < this.grandTotal(); },
        canPay() {
            if (!this.order?.items?.length || this.busy) return false;
            if (this.needsTable() && !this.table_id) return false;
            return true;
        },
        needsTable() {
            return this.order_type === 'dine_in' || this.order_type === 'pickup';
        },
        setOrderType(type) {
            this.order_type = type;
            if (!this.needsTable()) this.table_id = '';
        },
        canCompletePay() {
            if (!this.canPay()) return false;
            if (!this.arrivalSource) return false;
            if (this.arrivalSource === 'dll' && !String(this.arrivalNote || '').trim()) return false;
            if (this.method === 'cash') return this.tenderedAmount() >= this.grandTotal();
            return true;
        },
        cashPresets() {
            const total = this.grandTotal();
            const steps = [50000, 100000, 150000, 200000, 300000, 500000];
            return [total, ...steps.filter((amount) => amount > total).slice(0, 3)];
        },
        openPay() {
            if (!this.canPay()) {
                this.notice = this.needsTable() && !this.table_id
                    ? 'Pilih nomor meja dulu.'
                    : 'Tambah item dulu.';
                return;
            }
            this.notice = '';
            this.method = 'cash';
            this.tendered = this.grandTotal();
            this.arrivalSource = '';
            this.arrivalNote = '';
            this.payOpen = true;
        },
        setMethod(id) {
            this.method = id;
            this.notice = '';
            if (id !== 'cash') this.tendered = this.grandTotal();
        },
        persistDraft() {
            const payload = {
                order_type: this.order_type, table_id: this.table_id,
                items: (this.order?.items || []).map((item) => ({
                    product_id: item.product_id, product_variant_id: item.product_variant_id, bundle_id: item.bundle_id,
                    quantity: item.quantity, notes: item.notes,
                })),
            };
            localStorage.setItem('pos_offline_draft', JSON.stringify(payload));
        },
        restoreDraft() {
            const raw = localStorage.getItem('pos_offline_draft');
            if (!raw || this.order) return;
            try {
                const draft = JSON.parse(raw);
                this.order_type = draft.order_type || this.order_type;
                this.table_id = draft.table_id || '';
            } catch (e) {}
        },
        queue(action) {
            const items = JSON.parse(localStorage.getItem('pos_offline_queue') || '[]');
            items.push(action);
            localStorage.setItem('pos_offline_queue', JSON.stringify(items));
        },
        async flushQueue() {
            const items = JSON.parse(localStorage.getItem('pos_offline_queue') || '[]');
            if (!items.length) return;
            localStorage.removeItem('pos_offline_queue');
            for (const action of items) {
                if (action.type === 'add') {
                    await this.addProduct(action.product_id, action.variant_id, action.bundle_id, true, action.option_ids || [], action.quantity || 1, action.bundle_picks || []);
                }
            }
        },
        async csrf() { return { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' }; },
        appUrl(url) {
            if (!url.startsWith('/') || url.startsWith('//')) return url;
            const fromLaravel = @json(rtrim((string) request()->getBasePath(), '/'));
            const path = window.location.pathname;
            const posAt = path.indexOf('/pos');
            const fromWindow = posAt > 0 ? path.slice(0, posAt) : '';
            return (fromLaravel || fromWindow) + url;
        },
        async request(url, options) {
            if (!this.online) throw new Error('offline');
            const res = await fetch(this.appUrl(url), options);
            if (!res.ok) {
                const data = await res.json().catch(() => ({}));
                throw new Error(data.message || Object.values(data.errors || {})[0]?.[0] || 'Request gagal');
            }
            return res.json();
        },
        async ensureOrder() {
            if (this.order) return this.order;
            this.order = await this.request('{{ route('pos.draft', absolute: false) }}', { method: 'POST', headers: await this.csrf(), body: JSON.stringify({
                order_type: this.order_type, table_id: this.table_id || null, channel: this.channel()
            })});
            return this.order;
        },
        beginAdd(productId, variantId, bundleId) {
            if (this.busy) return;
            if (bundleId) {
                return this.addProduct(productId, variantId, bundleId);
            }
            const product = this.productCatalog[productId] || this.productCatalog[String(productId)];
            const groups = (product?.option_groups || []).filter((g) => (g.options || []).some((o) => o.is_active));
            if (!groups.length) {
                return this.addProduct(productId, variantId, bundleId);
            }
            this.optionProduct = { ...product, option_groups: groups };
            this.optionVariantId = variantId;
            this.optionBundleId = null;
            this.optionSelected = [];
            this.optionQty = 1;
            this.optionNotice = '';
            this.optionOpen = true;
        },
        toggleOption(group, optionId) {
            const id = Number(optionId);
            const max = Number(group.max_select) || 1;
            if (max <= 1) {
                const groupIds = (group.options || []).map((o) => Number(o.id));
                this.optionSelected = this.optionSelected.filter((x) => !groupIds.includes(Number(x)));
                this.optionSelected.push(id);
                this.optionNotice = '';
                return;
            }
            if (this.optionSelected.includes(id)) {
                this.optionSelected = this.optionSelected.filter((x) => Number(x) !== id);
                return;
            }
            const groupIds = (group.options || []).map((o) => Number(o.id));
            const current = this.optionSelected.filter((x) => groupIds.includes(Number(x)));
            if (current.length >= max) {
                this.optionNotice = `${group.name}: maksimal ${max} pilihan.`;
                return;
            }
            this.optionNotice = '';
            this.optionSelected.push(id);
        },
        optionPreviewTotal() {
            if (!this.optionProduct) return 0;
            let unit = Number(this.optionProduct.price || 0);
            (this.optionProduct.option_groups || []).forEach((group) => {
                (group.options || []).forEach((opt) => {
                    if (this.optionSelected.includes(Number(opt.id))) {
                        unit += Number(opt.price_adjustment || 0);
                    }
                });
            });
            return unit * Math.max(1, Number(this.optionQty) || 1);
        },
        confirmOptions() {
            const groups = this.optionProduct?.option_groups || [];
            for (const group of groups) {
                const groupIds = (group.options || []).map((o) => Number(o.id));
                const count = this.optionSelected.filter((x) => groupIds.includes(Number(x))).length;
                const min = group.is_required ? Math.max(1, Number(group.min_select) || 1) : Number(group.min_select) || 0;
                if (count < min) {
                    this.optionNotice = `Pilih ${group.name} terlebih dahulu.`;
                    return;
                }
            }
            const productId = this.optionProduct.id;
            const variantId = this.optionVariantId;
            const optionIds = [...this.optionSelected];
            const quantity = Math.max(1, Number(this.optionQty) || 1);
            this.optionOpen = false;
            this.addProduct(productId, variantId, null, false, optionIds, quantity);
        },
        beginBundle(bundleId) {
            const bundle = (this.bundleCatalog || []).find((row) => Number(row.id) === Number(bundleId));
            if (!bundle || this.busy) return;
            const groups = bundle.groups || [];
            if (!groups.length && !bundle.requirement) {
                return this.addProduct(bundle.product_id, null, bundle.id);
            }
            this.bundleDraft = bundle;
            this.bundlePicks = {};
            groups.forEach((group) => {
                this.bundlePicks[group.name] = Number(group.options?.[0]?.product_id || 0);
            });
            this.bundleConfirmed = false;
            this.bundleNotice = '';
            this.bundleOpen = true;
        },
        confirmBundle() {
            const bundle = this.bundleDraft;
            if (!bundle) return;
            if (bundle.requirement && !this.bundleConfirmed) {
                this.bundleNotice = 'Konfirmasi syarat paket terlebih dahulu.';
                return;
            }
            const picks = [];
            for (const group of (bundle.groups || [])) {
                const picked = Number(this.bundlePicks[group.name] || 0);
                if (!(group.options || []).some((opt) => Number(opt.product_id) === picked)) {
                    this.bundleNotice = 'Pilih ' + group.name + '.';
                    return;
                }
                picks.push(picked);
            }
            this.bundleOpen = false;
            this.addProduct(bundle.product_id, null, bundle.id, false, [], 1, picks);
        },
        async addProduct(productId, variantId, bundleId, fromQueue = false, optionIds = [], quantity = 1, bundlePicks = []) {
            if (this.busy && !fromQueue) return;
            try {
                await this.runBusy('Menambah item…', async () => {
                    await this.ensureOrder();
                    this.order = await this.request(`/pos/${this.order.id}/items`, { method: 'POST', headers: await this.csrf(), body: JSON.stringify({
                        product_id: productId, product_variant_id: variantId, bundle_id: bundleId, quantity: quantity || 1, option_ids: optionIds || [], bundle_picks: bundlePicks || []
                    })});
                    this.persistDraft();
                });
            } catch (e) {
                if (!fromQueue) this.queue({ type: 'add', product_id: productId, variant_id: variantId, bundle_id: bundleId, option_ids: optionIds || [], quantity: quantity || 1, bundle_picks: bundlePicks || [] });
                this.notice = e.message || 'Gagal menambah item.';
            }
        },
        async changeQty(item, delta) {
            if (this.busy) return;
            const qty = Number(item.quantity) + delta;
            if (qty <= 0) return this.removeItem(item.id);
            item.quantity = qty;
            await this.updateItem(item);
        },
        async updateItem(item) {
            try {
                await this.runBusy('Memperbarui…', async () => {
                    this.order = await this.request(`/pos/${this.order.id}/items/${item.id}`, { method: 'PUT', headers: await this.csrf(), body: JSON.stringify({ quantity: item.quantity, notes: item.notes })});
                    this.persistDraft();
                });
            } catch (e) {
                this.notice = e.message || 'Gagal memperbarui item.';
            }
        },
        async removeItem(id) {
            if (this.busy) return;
            try {
                await this.runBusy('Menghapus…', async () => {
                    this.order = await this.request(`/pos/${this.order.id}/items/${id}`, { method: 'DELETE', headers: await this.csrf() });
                    this.persistDraft();
                });
            } catch (e) {
                this.notice = e.message || 'Gagal menghapus item.';
            }
        },
        async applyDiscount() {
            if (!this.order || this.busy) return;
            try {
                await this.runBusy('Menerapkan diskon…', async () => {
                    this.order = await this.request(`/pos/${this.order.id}/discount`, { method: 'POST', headers: await this.csrf(), body: JSON.stringify({ discount_id: this.discount_id || null })});
                });
            } catch (e) {
                this.notice = e.message || 'Gagal menerapkan diskon.';
            }
        },
        async askHoldName() {
            if (!window.Swal) {
                return String(window.prompt('Nama pelanggan untuk hold:') || '').trim();
            }
            const result = await Swal.fire({
                title: 'Hold order',
                input: 'text',
                inputLabel: 'Nama pelanggan',
                inputPlaceholder: 'Contoh: Budi',
                inputValue: this.order.notes || this.order.customer?.name || '',
                showCancelButton: true,
                confirmButtonText: 'Hold',
                confirmButtonColor: '#7a1f1f',
                inputValidator: (value) => !String(value || '').trim() && 'Nama wajib diisi',
            });
            return result.isConfirmed ? String(result.value || '').trim() : '';
        },
        async hold() {
            if (!this.order || this.busy) return false;
            // Order hold yang dilanjutkan sudah punya nama, jadi langsung hold lagi.
            const saved = this.order.status === 'held' ? String(this.order.notes || '').trim() : '';
            const name = saved || await this.askHoldName();
            if (!name) return false;
            try {
                await this.runBusy('Menyimpan hold…', async () => {
                    const held = await this.request(`/pos/${this.order.id}/hold`, {
                        method: 'POST',
                        headers: await this.csrf(),
                        body: JSON.stringify({ name }),
                    });
                    this.heldOrders = [held, ...this.heldOrders.filter((item) => item.id !== held.id)];
                    this.webOrders = this.webOrders.filter((web) => web.id !== held.id);
                    this.order = null;
                    this.discount_id = '';
                    localStorage.removeItem('pos_offline_draft');
                });
                return true;
            } catch (e) {
                this.notice = e.message || 'Gagal hold order.';
                return false;
            }
        },
        async recall(id) {
            if (this.busy) return;
            if (this.order && this.order.id !== id && this.order.items?.length) {
                const held = await this.hold();
                if (held === false) return;
            }
            try {
                await this.runBusy('Memuat order…', async () => {
                    this.order = await this.request(`/pos/${id}/recall`, { headers: await this.csrf() });
                    this.table_id = this.order.table_id || '';
                    this.order_type = this.order.order_type || this.order_type;
                    this.discount_id = this.order.discount_id || '';
                    this.heldOrders = this.heldOrders.filter((item) => item.id !== id);
                    this.openHeld = false;
                    this.cartOpen = true;
                });
            } catch (e) {
                this.notice = e.message || 'Gagal memuat order.';
            }
        },
        async checkout() {
            if (!this.canCompletePay()) {
                this.notice = !this.arrivalSource
                    ? 'Pilih sumber kedatangan dulu.'
                    : (this.arrivalSource === 'dll' && !String(this.arrivalNote || '').trim()
                        ? 'Isi sumber kedatangan lainnya.'
                        : (this.cashShort() ? 'Uang diterima masih kurang dari total.' : 'Tidak bisa menyelesaikan pembayaran.'));
                return;
            }
            this.notice = '';
            try {
                await this.runBusy('Memproses pembayaran…', async () => {
                    const paid = this.method === 'cash' ? this.tenderedAmount() : this.grandTotal();
                    const data = await this.request(`/pos/${this.order.id}/checkout`, { method: 'POST', headers: await this.csrf(), body: JSON.stringify({
                        method: this.method, amount: this.grandTotal(), tendered: paid,
                        order_type: this.order_type, table_id: this.table_id || null,
                        arrival_source: this.arrivalSource,
                        arrival_source_note: this.arrivalSource === 'dll' ? String(this.arrivalNote || '').trim() : null,
                    })});
                    this.payOpen = false;
                    if (data.order) {
                        this.webOrders = this.webOrders.filter((web) => web.id !== data.order.id);
                        if (data.print_jobs?.length && window.RasaQz?.printTickets) {
                            await window.RasaQz.printTickets(data);
                        }
                        this.invoiceOrder = data.order;
                        this.invoicePhone = data.order.customer?.phone || data.order.contact_phone || '';
                        this.invoiceNotice = data.kitchen_whatsapp_sent ? 'Pesanan dapur sudah dikirim via WhatsApp.' : '';
                        this.invoiceOpen = true;
                        this.order = null;
                        this.tendered = 0;
                        this.arrivalSource = '';
                        this.arrivalNote = '';
                        localStorage.removeItem('pos_offline_draft');
                    }
                });
            } catch (e) {
                this.notice = e.message || 'Pembayaran gagal.';
            }
        },
        skipInvoice() {
            this.invoiceOpen = false;
            this.invoiceOrder = null;
            this.invoicePhone = '';
            this.invoiceNotice = '';
            this.notice = 'Pembayaran berhasil.';
        },
        async sendInvoice() {
            if (!this.invoiceOrder || !this.invoicePhone) return;
            this.invoiceBusy = true;
            this.invoiceNotice = '';
            try {
                const data = await this.request(`/pos/${this.invoiceOrder.id}/invoice-whatsapp`, {
                    method: 'POST',
                    headers: await this.csrf(),
                    body: JSON.stringify({ phone: this.invoicePhone }),
                });
                this.invoiceOpen = false;
                this.invoiceOrder = null;
                this.invoicePhone = '';
                this.notice = 'Pembayaran berhasil. Invoice terkirim ke WhatsApp.';
                if (window.Swal) {
                    await Swal.fire({
                        icon: 'success',
                        title: 'Terkirim',
                        text: data?.notice || 'Invoice berhasil terkirim ke WhatsApp.',
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#7a1f1f',
                    });
                }
            } catch (e) {
                this.invoiceNotice = e.message || 'Gagal kirim WhatsApp.';
                if (window.Swal) {
                    await Swal.fire({
                        icon: 'error',
                        title: 'Gagal kirim',
                        text: e.message || 'Gagal kirim WhatsApp.',
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#7a1f1f',
                    });
                }
            } finally {
                this.invoiceBusy = false;
            }
        },
    }
}
</script>
@endpush
