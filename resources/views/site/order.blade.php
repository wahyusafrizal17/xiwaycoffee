@extends('layouts.site')

@section('title', 'Pesan dari Meja | XIWAY COFFEE')
@section('canonical', route('self-order.show'))

@push('head')
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
<div class="xo" x-data="selfOrder({
    catalog: @js($catalog),
    submitUrl: @js($submitUrl),
    enabled: @js($enabled),
    table: @js($table?->code),
    tables: @js($tables),
})">
    <header class="xo-top">
        <div class="xo-shell xo-top-row">
            <a href="{{ route('home') }}" class="xo-logo" aria-label="XIWAY COFFEE">
                <img src="{{ asset('images/logo/xiway-wordmark.png') }}" alt="XIWAY COFFEE" width="875" height="342">
            </a>
            @if ($table)
                <span class="xo-table">Meja <b>{{ $table->code }}</b></span>
            @else
                <span class="xo-table" :class="!pickedTable && 'is-plain'" x-text="pickedTable ? 'Meja ' + pickedTable : 'Pilih meja'"></span>
            @endif
        </div>
        <div class="xo-shell">
            <label class="xw-search xo-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke-width="1.8"/><path d="m20 20-3.5-3.5" stroke-width="1.8" stroke-linecap="round"/></svg>
                <input type="search" x-model.debounce.150ms="query" placeholder="Cari menu…" aria-label="Cari menu">
            </label>
            <div class="xw-tabs xo-tabs" role="tablist" aria-label="Kategori">
                <button type="button" :class="tab === 'all' && 'is-on'" @click="tab = 'all'">Semua</button>
                <template x-for="group in catalog" :key="group.category">
                    <button type="button" :class="tab === group.category && 'is-on'" @click="tab = group.category" x-text="group.category"></button>
                </template>
            </div>
        </div>
    </header>

    <main class="xo-shell xo-main">
        @unless ($enabled)
            <div class="xo-alert">Pesan lewat web sedang ditutup. Silakan pesan langsung di kasir ya.</div>
        @endunless

        <div class="xo-intro">
            <h1>Mau pesan apa hari ini?</h1>
            <p>Pilih menu dan kirim pesanan — kasir yang konfirmasi dan mengantar ke meja{{ $table ? ' '.$table->code : 'mu' }}. Bayar di kasir.</p>
        </div>

        <template x-for="group in visibleGroups()" :key="group.category">
            <section class="xo-group">
                <h2 x-text="group.category"></h2>
                <ul class="xo-list">
                    <template x-for="item in group.items" :key="item.id">
                        <li class="xo-item">
                            <button type="button" class="xo-item-btn" @click="openItem(item)" :disabled="!enabled">
                                <template x-if="item.image">
                                    <img :src="item.image" alt="" loading="lazy" onerror="this.remove()">
                                </template>
                                <span class="xo-item-body">
                                    <span class="xo-item-name">
                                        <span x-text="item.name"></span>
                                        <span class="xo-star" x-show="item.star">★</span>
                                    </span>
                                    <span class="xo-item-desc" x-show="item.description" x-text="item.description"></span>
                                    <span class="xw-price" x-text="money(item.price)"></span>
                                </span>
                                <span class="xo-add" :class="countOf(item.id) && 'has'" aria-hidden="true">
                                    <span x-show="!countOf(item.id)">+</span>
                                    <span x-show="countOf(item.id)" x-text="countOf(item.id)" x-cloak></span>
                                </span>
                            </button>
                        </li>
                    </template>
                </ul>
            </section>
        </template>
        <p class="xw-empty" x-show="visibleGroups().length === 0" x-cloak>Menu “<span x-text="query"></span>” tidak ditemukan.</p>
    </main>

    {{-- Bar keranjang --}}
    <div class="xo-cartbar" x-show="cart.length" x-transition.opacity x-cloak>
        <button type="button" class="xo-cartbar-btn" @click="checkoutOpen = true">
            <span class="xo-cartbar-count" x-text="totalQty()"></span>
            <span>Lihat pesanan</span>
            <b x-text="money(subtotal())"></b>
        </button>
    </div>

    {{-- Sheet pilih menu --}}
    <div class="xo-sheet-wrap" x-show="current" x-transition.opacity x-cloak @click.self="current = null" @keydown.escape.window="current = null">
        <div class="xo-sheet" x-show="current" x-transition>
            <template x-if="current">
                <div>
                    <div class="xo-sheet-head">
                        <div>
                            <h3 x-text="current.name"></h3>
                            <p class="xw-price" x-text="money(current.price)"></p>
                        </div>
                        <button type="button" class="xo-close" @click="current = null" aria-label="Tutup">✕</button>
                    </div>
                    <template x-for="group in current.option_groups" :key="group.id">
                        <fieldset class="xo-options">
                            <legend>
                                <span x-text="group.name"></span>
                                <small x-text="group.min > 0 ? 'Wajib' + (group.max > 1 ? ', maks ' + group.max : '') : (group.max > 1 ? 'Opsional, maks ' + group.max : 'Opsional')"></small>
                            </legend>
                            <template x-for="option in group.options" :key="option.id">
                                <label class="xo-option">
                                    <input :type="group.max === 1 ? 'radio' : 'checkbox'" :name="'g' + group.id" :checked="picked.includes(option.id)" @change="toggleOption(group, option.id)">
                                    <span x-text="option.name"></span>
                                    <small x-show="option.price" x-text="'+' + money(option.price)"></small>
                                </label>
                            </template>
                        </fieldset>
                    </template>
                    <label class="xo-field">
                        <span>Catatan untuk menu ini</span>
                        <input type="text" x-model="lineNote" maxlength="120" placeholder="Mis. less sugar, tanpa es">
                    </label>
                    <p class="xo-error" x-show="sheetError" x-text="sheetError"></p>
                    <div class="xo-sheet-foot">
                        <div class="xo-qty">
                            <button type="button" @click="qty = Math.max(1, qty - 1)" aria-label="Kurangi">−</button>
                            <span x-text="qty"></span>
                            <button type="button" @click="qty = Math.min(20, qty + 1)" aria-label="Tambah">+</button>
                        </div>
                        <button type="button" class="xw-btn xw-btn-primary" @click="addCurrent()">Tambah · <span x-text="money(lineTotal())"></span></button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- Sheet checkout --}}
    <div class="xo-sheet-wrap" x-show="checkoutOpen" x-transition.opacity x-cloak @click.self="!sending && (checkoutOpen = false)">
        <form class="xo-sheet" x-show="checkoutOpen" x-transition @submit.prevent="submit()">
            <div class="xo-sheet-head">
                <div>
                    <h3>Pesananmu</h3>
                    <p class="xo-muted">{{ $table ? 'Diantar ke Meja '.$table->code : 'Diantar ke meja kamu' }}</p>
                </div>
                <button type="button" class="xo-close" @click="checkoutOpen = false" :disabled="sending" aria-label="Tutup">✕</button>
            </div>
            <ul class="xo-lines">
                <template x-for="(line, i) in cart" :key="i">
                    <li>
                        <div>
                            <b x-text="line.name"></b>
                            <small x-show="line.optionLabel" x-text="line.optionLabel"></small>
                            <small x-show="line.notes" x-text="'Catatan: ' + line.notes"></small>
                        </div>
                        <div class="xo-line-end">
                            <div class="xo-qty xo-qty-sm">
                                <button type="button" @click="changeQty(i, -1)" aria-label="Kurangi">−</button>
                                <span x-text="line.quantity"></span>
                                <button type="button" @click="changeQty(i, 1)" aria-label="Tambah">+</button>
                            </div>
                            <span class="xw-price" x-text="money(line.unit * line.quantity)"></span>
                        </div>
                    </li>
                </template>
            </ul>
            <div class="xo-sum"><span>Subtotal</span><b x-text="money(subtotal())"></b></div>
            <p class="xo-muted xo-small">Total akhir (termasuk charge bila ada) dihitung kasir. Bayar di kasir.</p>
            @unless ($table)
                <label class="xo-field"><span>Nomor meja <em>*</em></span>
                    <select x-model="pickedTable" required>
                        <option value="">Pilih nomor meja kamu</option>
                        <template x-for="code in tables" :key="code"><option :value="code" x-text="'Meja ' + code" :selected="code === pickedTable"></option></template>
                    </select>
                </label>
            @endunless
            <label class="xo-field"><span>Nama <em>*</em></span><input type="text" x-model="name" required maxlength="60" autocomplete="name" placeholder="Supaya kasir bisa memanggilmu"></label>
            <label class="xo-field"><span>No. HP / WhatsApp <em>*</em></span><input type="tel" x-model="phone" required maxlength="20" inputmode="tel" autocomplete="tel" placeholder="08xxxxxxxxxx"></label>
            <label class="xo-field"><span>Catatan pesanan <small>(opsional)</small></span><input type="text" x-model="note" maxlength="255" placeholder="Mis. minta sedotan kertas"></label>
            <p class="xo-error" x-show="error" x-text="error"></p>
            <button type="submit" class="xw-btn xw-btn-primary xw-btn-block" :disabled="sending || !cart.length || !enabled">
                <span x-text="sending ? 'Mengirim…' : 'Kirim pesanan'"></span>
            </button>
        </form>
    </div>
</div>

@push('scripts')
<script>
function selfOrder({ catalog, submitUrl, enabled, table, tables }) {
    const storeKey = 'xiway-cart-' + (table || 'umum');
    return {
        catalog, submitUrl, enabled, table, tables, pickedTable: '',
        tab: 'all', query: '',
        cart: [], current: null, picked: [], qty: 1, lineNote: '', sheetError: '',
        checkoutOpen: false, name: '', phone: '', note: '', error: '', sending: false,
        init() {
            try {
                const saved = JSON.parse(localStorage.getItem(storeKey) || '{}');
                this.cart = Array.isArray(saved.cart) ? saved.cart : [];
                this.name = saved.name || '';
                this.phone = saved.phone || '';
                if (!table && tables.includes(saved.table)) this.pickedTable = saved.table;
            } catch (e) {}
            this.$watch('pickedTable', () => this.persist());
            this.$watch('cart', () => this.persist());
            this.$watch('name', () => this.persist());
            this.$watch('phone', () => this.persist());
        },
        persist() {
            try { localStorage.setItem(storeKey, JSON.stringify({ cart: this.cart, name: this.name, phone: this.phone, table: this.pickedTable })); } catch (e) {}
        },
        money(v) { return 'Rp ' + Math.round(v || 0).toLocaleString('id-ID'); },
        visibleGroups() {
            const q = this.query.trim().toLowerCase();
            return this.catalog
                .filter((g) => this.tab === 'all' || this.tab === g.category)
                .map((g) => ({ ...g, items: g.items.filter((i) => !q || (i.name + ' ' + (i.description || '')).toLowerCase().includes(q)) }))
                .filter((g) => g.items.length);
        },
        countOf(id) { return this.cart.filter((l) => l.product_id === id).reduce((s, l) => s + l.quantity, 0); },
        totalQty() { return this.cart.reduce((s, l) => s + l.quantity, 0); },
        subtotal() { return this.cart.reduce((s, l) => s + l.unit * l.quantity, 0); },
        openItem(item) {
            this.current = item;
            this.qty = 1; this.lineNote = ''; this.sheetError = '';
            // Pilihan wajib dengan satu opsi: langsung dipilih.
            this.picked = item.option_groups.filter((g) => g.min > 0 && g.options.length === 1).map((g) => g.options[0].id);
        },
        toggleOption(group, id) {
            const ids = group.options.map((o) => o.id);
            if (group.max === 1) {
                this.picked = [...this.picked.filter((p) => !ids.includes(p)), id];
                return;
            }
            if (this.picked.includes(id)) {
                this.picked = this.picked.filter((p) => p !== id);
            } else if (this.picked.filter((p) => ids.includes(p)).length < group.max) {
                this.picked = [...this.picked, id];
            }
        },
        optionPrice() {
            return this.current.option_groups.flatMap((g) => g.options).filter((o) => this.picked.includes(o.id)).reduce((s, o) => s + o.price, 0);
        },
        lineTotal() { return (this.current.price + this.optionPrice()) * this.qty; },
        addCurrent() {
            for (const g of this.current.option_groups) {
                const n = g.options.filter((o) => this.picked.includes(o.id)).length;
                if (n < g.min) { this.sheetError = 'Pilih ' + g.name + ' dulu ya.'; return; }
            }
            const options = this.current.option_groups.flatMap((g) => g.options).filter((o) => this.picked.includes(o.id));
            const ids = options.map((o) => o.id).sort((a, b) => a - b);
            const notes = this.lineNote.trim();
            const same = this.cart.find((l) => l.product_id === this.current.id && l.notes === notes && JSON.stringify(l.option_ids) === JSON.stringify(ids));
            if (same) {
                same.quantity = Math.min(20, same.quantity + this.qty);
                this.cart = [...this.cart];
            } else {
                this.cart = [...this.cart, {
                    product_id: this.current.id,
                    name: this.current.name,
                    option_ids: ids,
                    optionLabel: options.map((o) => o.name).join(', '),
                    notes,
                    unit: this.current.price + options.reduce((s, o) => s + o.price, 0),
                    quantity: this.qty,
                }];
            }
            this.current = null;
        },
        changeQty(i, d) {
            const line = this.cart[i];
            line.quantity += d;
            if (line.quantity <= 0) this.cart.splice(i, 1);
            this.cart = [...this.cart];
            if (!this.cart.length) this.checkoutOpen = false;
        },
        async submit() {
            if (this.sending) return;
            this.error = '';
            if (!this.table && !this.pickedTable) { this.error = 'Pilih nomor meja dulu supaya pesanan bisa diantar.'; return; }
            if (!this.name.trim()) { this.error = 'Nama wajib diisi.'; return; }
            if (!/^(\+?62|0)8\d{7,12}$/.test(this.phone.replace(/[\s\-.]/g, ''))) { this.error = 'Nomor HP wajib diisi dengan benar, mis. 0812xxxxxxx.'; return; }
            this.sending = true;
            try {
                const res = await fetch(this.submitUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: JSON.stringify({
                        name: this.name.trim(),
                        phone: this.phone.trim(),
                        table: this.table ? null : this.pickedTable,
                        note: this.note.trim() || null,
                        items: this.cart.map((l) => ({ product_id: l.product_id, quantity: l.quantity, option_ids: l.option_ids, notes: l.notes || null })),
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const first = data.errors ? Object.values(data.errors)[0] : null;
                    this.error = (Array.isArray(first) ? first[0] : first) || data.message
                        || (res.status === 429 ? 'Terlalu banyak percobaan. Tunggu sebentar ya.' : res.status === 419 ? 'Halaman kedaluwarsa. Muat ulang halaman.' : 'Pesanan gagal dikirim. Coba lagi.');
                    return;
                }
                this.cart = [];
                this.note = '';
                this.persist();
                window.location.href = data.status_url;
            } catch (e) {
                this.error = 'Koneksi bermasalah. Coba lagi.';
            } finally {
                this.sending = false;
            }
        },
    };
}
</script>
@endpush
@endsection
