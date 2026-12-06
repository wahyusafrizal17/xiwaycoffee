@extends('layouts.site')

@section('title', 'XIWAY COFFEE | Specialty Coffee & Cafe di Cimahi')
@section('canonical', url('/'))

@php
    $mapsUrl = 'https://www.google.com/maps/search/?api=1&query='.urlencode($site['maps_query']);
    $heroImage = $site['hero_image'] ?? '/images/menu/xiway-menu-board.jpg';
    $categories = $groups->keys()->values()->all();
    $favorites = $groups->flatten(1)->filter(fn ($item) => $item->star)->sortByDesc(fn ($item) => $item->image ? 1 : 0)->take(8)->values();
    $menuCount = $groups->flatten(1)->count();
    $initial = fn (string $name) => mb_strtoupper(mb_substr(trim($name), 0, 1));
@endphp

@push('head')
@php
    $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'CafeOrCoffeeShop',
        'name' => 'XIWAY COFFEE',
        'description' => 'Coffee shop di Cimahi Utara yang menyajikan Specialty Arabika Gayo, coffee, food, dan ruang nyaman untuk WFH, meeting, dan hangout.',
        'url' => url('/'),
        'image' => url($site['og_image']),
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => 'Jl. Nusa Sari Raya No.6A',
            'addressLocality' => 'Cimahi',
            'addressRegion' => 'Jawa Barat',
            'postalCode' => '40525',
            'addressCountry' => 'ID',
        ],
        'sameAs' => array_values(array_filter([$site['instagram'], $site['tiktok'] ?? null])),
        'servesCuisine' => 'Coffee',
        'priceRange' => '$$',
    ];
    if (! empty($site['phone'])) {
        $jsonLd['telephone'] = $site['phone'];
    }
    if (! empty($site['hours'])) {
        $jsonLd['openingHours'] = $site['hours'];
    }
@endphp
<script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT) !!}</script>
@endpush

@section('content')
<div x-data="xiwayLanding({ wa: @js($whatsapp) })" @keydown.escape.window="navOpen = false">

{{-- Navigasi --}}
<header class="xw-nav" :class="scrolled && 'is-scrolled'" @scroll.window.passive="scrolled = window.scrollY > 12">
    <div class="xw-shell xw-nav-row">
        <a href="#top" class="xw-brand" aria-label="XIWAY COFFEE">
            <img src="{{ asset('images/logo/xiway-wordmark.png') }}" alt="XIWAY COFFEE" width="875" height="342">
        </a>
        <nav class="xw-links" aria-label="Navigasi utama">
            <a href="#menu">Menu</a>
            <a href="#ruang">Ruang &amp; VIP</a>
            <a href="#lokasi">Lokasi</a>
            <a href="#kontak">Kontak</a>
        </nav>
        <div class="xw-nav-cta">
            <a href="#vip" class="xw-btn xw-btn-dark xw-btn-sm">Reservasi</a>
            <button type="button" class="xw-burger" @click="navOpen = !navOpen" :aria-expanded="navOpen.toString()" aria-label="Buka menu navigasi">
                <span></span><span></span>
            </button>
        </div>
    </div>
    <div class="xw-drawer" x-show="navOpen" x-transition.opacity x-cloak @click.outside="navOpen = false">
        <a href="#menu" @click="navOpen = false">Menu</a>
        <a href="#ruang" @click="navOpen = false">Ruang &amp; VIP</a>
        <a href="#lokasi" @click="navOpen = false">Lokasi</a>
        <a href="#kontak" @click="navOpen = false">Kontak</a>
    </div>
</header>

<main id="top">
    {{-- Hero --}}
    <section class="xw-hero">
        <div class="xw-shell xw-hero-grid">
            <div class="xw-hero-copy">
                <p class="xw-eyebrow">Specialty Arabika Gayo · {{ $site['city'] }}</p>
                <h1>Good coffee.<br><em>Better people.</em></h1>
                <p class="xw-lead">Kopi Arabika Gayo yang diseduh dengan teliti, makanan hangat dari dapur kami, dan ruang nyaman untuk kerja, meeting, atau sekadar nongkrong di {{ $site['area'] }}.</p>
                <div class="xw-cta-row">
                    <a href="#menu" class="xw-btn xw-btn-primary">Lihat menu</a>
                    <a href="{{ $mapsUrl }}" class="xw-btn xw-btn-ghost" target="_blank" rel="noopener noreferrer">Petunjuk arah</a>
                </div>
                <ul class="xw-hero-facts">
                    <li><b>{{ $menuCount }}+</b><span>pilihan menu</span></li>
                    <li><b>Gayo</b><span>biji Arabika</span></li>
                    <li><b>VIP</b><span>ruang privat</span></li>
                </ul>
            </div>
            <div class="xw-hero-media">
                <img src="{{ asset($heroImage) }}" alt="Minuman dan suasana XIWAY COFFEE" loading="eager" fetchpriority="high">
                @if (! empty($site['hours']))
                    <div class="xw-hero-badge">
                        <span class="xw-dot"></span>
                        <div><small>Jam buka</small><b>{{ $site['hours'] }}</b></div>
                    </div>
                @endif
            </div>
        </div>
    </section>

    {{-- Favorit --}}
    @if ($favorites->isNotEmpty())
        <section class="xw-section xw-favs" aria-labelledby="favorit-title">
            <div class="xw-shell">
                <div class="xw-head">
                    <div>
                        <p class="xw-eyebrow">Favorit pelanggan</p>
                        <h2 id="favorit-title">Yang paling sering dipesan</h2>
                    </div>
                    <a href="#menu" class="xw-link">Semua menu →</a>
                </div>
                <div class="xw-fav-track">
                    @foreach ($favorites as $item)
                        <article class="xw-fav">
                            <div class="xw-fav-img">
                                @if ($item->image)
                                    <img src="{{ $item->image }}" alt="{{ $item->name }}" loading="lazy" onerror="this.remove()">
                                @endif
                                <span aria-hidden="true">{{ $initial($item->name) }}</span>
                            </div>
                            <div>
                                <h3>{{ $item->name }}</h3>
                                <p class="xw-price">{{ money($item->price) }}</p>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- Menu --}}
    <section class="xw-section xw-menu" id="menu" aria-labelledby="menu-title">
        <div class="xw-shell">
            <div class="xw-head">
                <div>
                    <p class="xw-eyebrow">Menu</p>
                    <h2 id="menu-title">Apa yang sedang diseduh</h2>
                    <p class="xw-sub">Coffee, non-coffee, makanan, dan snack dari dapur XIWAY.</p>
                </div>
            </div>

            @if ($groups->isNotEmpty())
                <div class="xw-menu-bar">
                    <label class="xw-search">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke-width="1.8"/><path d="m20 20-3.5-3.5" stroke-width="1.8" stroke-linecap="round"/></svg>
                        <input type="search" x-model.debounce.150ms="query" placeholder="Cari menu, mis. latte, mie…" aria-label="Cari menu">
                    </label>
                    <div class="xw-tabs" role="tablist" aria-label="Kategori menu">
                        <button type="button" role="tab" :aria-selected="(tab === 'all').toString()" :class="tab === 'all' && 'is-on'" @click="tab = 'all'">Semua</button>
                        <button type="button" role="tab" :aria-selected="(tab === 'star').toString()" :class="tab === 'star' && 'is-on'" @click="tab = 'star'">★ Rekomendasi</button>
                        @foreach ($categories as $category)
                            <button type="button" role="tab" :aria-selected="(tab === @js($category)).toString()" :class="tab === @js($category) && 'is-on'" @click="tab = @js($category)">{{ $category }}</button>
                        @endforeach
                    </div>
                </div>

                @foreach ($groups as $category => $items)
                    <section class="xw-menu-group" x-show="groupVisible(@js($category), $el)" data-category="{{ $category }}">
                        <h3>{{ $category }} <span>{{ $items->count() }}</span></h3>
                        <ul class="xw-menu-grid">
                            @foreach ($items as $item)
                                <li class="xw-item" data-name="{{ mb_strtolower($item->name.' '.$item->description) }}" data-star="{{ $item->star ? 1 : 0 }}" x-show="itemVisible($el)">
                                    @if ($item->image)
                                        <img class="xw-item-img" src="{{ $item->image }}" alt="" loading="lazy" onerror="this.remove()">
                                    @endif
                                    <div class="xw-item-body">
                                        <div class="xw-item-top">
                                            <h4>{{ $item->name }}</h4>
                                            <span class="xw-price">{{ money($item->price) }}</span>
                                        </div>
                                        @if ($item->description)
                                            <p>{{ $item->description }}</p>
                                        @endif
                                        @if ($item->star)
                                            <span class="xw-tag">★ Rekomendasi</span>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
                <p class="xw-empty" x-show="noResults" x-cloak>Menu “<span x-text="query"></span>” belum ada. Coba kata lain atau tanya barista kami.</p>
            @else
                <p class="xw-sub">Menu segera tersedia. Singgah ke {{ $site['area'] }}.</p>
            @endif
        </div>
    </section>

    {{-- Ruang & VIP --}}
    <section class="xw-section xw-space" id="ruang" aria-labelledby="ruang-title">
        <div class="xw-shell">
            <div class="xw-head">
                <div>
                    <p class="xw-eyebrow">Ruang</p>
                    <h2 id="ruang-title">Nyaman untuk kerja, meeting, dan hangout</h2>
                </div>
            </div>
            <div class="xw-features">
                <article>
                    <span class="xw-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 7h13a3 3 0 0 1 0 6h-1M4 7v6a5 5 0 0 0 5 5h3a5 5 0 0 0 5-5V7"/><path d="M8 3v2M12 3v2"/></svg></span>
                    <h3>Specialty Arabika Gayo</h3>
                    <p>Biji Arabika pilihan dari dataran tinggi Gayo, Aceh, untuk kopi susu sampai signature Xiway.</p>
                </article>
                <article>
                    <span class="xw-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="5" width="18" height="12" rx="2"/><path d="M8 21h8M12 17v4"/></svg></span>
                    <h3>Nyaman untuk WFH</h3>
                    <p>Suasana tenang untuk kerja, belajar, atau ngobrol santai berlama-lama.</p>
                </article>
                <article>
                    <span class="xw-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M17 20v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M21 20v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/></svg></span>
                    <h3>Ruang VIP privat</h3>
                    <p>Untuk meeting atau gathering kecil. Bisa reservasi lebih dulu lewat WhatsApp.</p>
                </article>
            </div>

            <div class="xw-vip" id="vip">
                <div class="xw-vip-copy">
                    <p class="xw-eyebrow xw-eyebrow-light">Ruang VIP</p>
                    <h2>Reservasi ruang privat</h2>
                    <p>Isi form singkat ini. Pesan langsung terkirim ke WhatsApp admin dan kami konfirmasi secepatnya.</p>
                </div>
                <form class="xw-form" @submit.prevent="sendVip()">
                    <div class="xw-form-row">
                        <label><span>Nama</span><input type="text" x-model="vip.name" required maxlength="80" autocomplete="name" placeholder="Nama lengkap"></label>
                        <label><span>WhatsApp</span><input type="tel" x-model="vip.phone" required maxlength="20" autocomplete="tel" inputmode="tel" placeholder="08xxxxxxxxxx"></label>
                    </div>
                    <div class="xw-form-row">
                        <label><span>Tanggal</span><input type="date" x-model="vip.date" required></label>
                        <label><span>Jam</span><input type="time" x-model="vip.time" required></label>
                    </div>
                    <label><span>Catatan</span><textarea x-model="vip.notes" rows="3" maxlength="400" placeholder="Jumlah orang, keperluan, permintaan khusus…"></textarea></label>
                    <button type="submit" class="xw-btn xw-btn-primary xw-btn-block" :disabled="!wa">Kirim via WhatsApp</button>
                    <p class="xw-note" x-show="!wa" x-cloak>Nomor WhatsApp admin belum diatur. Hubungi kami lewat Instagram sementara.</p>
                    <p class="xw-note" x-show="notice" x-text="notice" x-cloak></p>
                </form>
            </div>
        </div>
    </section>

    {{-- Lokasi --}}
    <section class="xw-section" id="lokasi" aria-labelledby="lokasi-title">
        <div class="xw-shell xw-visit">
            <div class="xw-visit-copy">
                <p class="xw-eyebrow">Lokasi</p>
                <h2 id="lokasi-title">Temukan XIWAY di {{ $site['city'] }}</h2>
                <dl class="xw-info">
                    <div>
                        <dt>Alamat</dt>
                        <dd>
                            <address>
                                @foreach ($site['address_lines'] as $line)
                                    <span>{{ $line }}</span>
                                @endforeach
                            </address>
                        </dd>
                    </div>
                    @if (! empty($site['hours']))
                        <div><dt>Jam buka</dt><dd>{{ $site['hours'] }}</dd></div>
                    @endif
                    @if (! empty($site['phone']))
                        <div><dt>Telepon</dt><dd><a href="tel:{{ $site['phone'] }}">{{ $site['phone'] }}</a></dd></div>
                    @endif
                </dl>
                <div class="xw-cta-row">
                    <a href="{{ $mapsUrl }}" class="xw-btn xw-btn-dark" target="_blank" rel="noopener noreferrer">Buka Google Maps</a>
                    <a href="{{ $site['instagram'] }}" class="xw-btn xw-btn-ghost" target="_blank" rel="noopener noreferrer">Instagram</a>
                </div>
            </div>
            <div class="xw-map">
                <iframe
                    title="Peta XIWAY COFFEE {{ $site['city'] }}"
                    src="https://maps.google.com/maps?q={{ urlencode($site['maps_query']) }}&z=17&output=embed"
                    loading="lazy"
                    referrerpolicy="no-referrer-when-downgrade"
                    allowfullscreen
                ></iframe>
            </div>
        </div>
    </section>

    {{-- Kontak --}}
    <section class="xw-section xw-contact" id="kontak" aria-labelledby="kontak-title">
        <div class="xw-shell xw-contact-grid">
            <div>
                <p class="xw-eyebrow">Kontak</p>
                <h2 id="kontak-title">Chat admin XIWAY</h2>
                <p class="xw-sub">Tanya menu, jam buka, pesanan besar, atau kerja sama. Pesan langsung masuk ke WhatsApp kami.</p>
                <div class="xw-contact-links">
                    @if ($whatsapp)
                        <a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener noreferrer"><span>WhatsApp</span>Chat langsung →</a>
                    @endif
                    <a href="{{ $site['instagram'] }}" target="_blank" rel="noopener noreferrer"><span>Instagram</span>{{ $site['instagram_handle'] }} →</a>
                    @if (! empty($site['tiktok']))
                        <a href="{{ $site['tiktok'] }}" target="_blank" rel="noopener noreferrer"><span>TikTok</span>Lihat video →</a>
                    @endif
                </div>
            </div>
            <form class="xw-form xw-form-card" @submit.prevent="sendContact()">
                <label><span>Nama</span><input type="text" x-model="contact.name" required maxlength="80" autocomplete="name" placeholder="Nama kamu"></label>
                <label><span>Pesan</span><textarea x-model="contact.message" rows="4" required maxlength="500" placeholder="Tulis pertanyaan singkat…"></textarea></label>
                <button type="submit" class="xw-btn xw-btn-dark xw-btn-block" :disabled="!wa">Kirim via WhatsApp</button>
            </form>
        </div>
    </section>
</main>

<footer class="xw-foot">
    <div class="xw-shell xw-foot-row">
        <a href="#top" class="xw-brand xw-brand-light" aria-label="XIWAY COFFEE">
            <img src="{{ asset('images/logo/xiway-wordmark-light.png') }}" alt="XIWAY COFFEE" width="874" height="339" loading="lazy">
        </a>
        <p>{{ $site['tagline'] }} · {{ $site['address_full'] }}</p>
        <nav aria-label="Navigasi footer">
            <a href="#menu">Menu</a>
            <a href="#vip">VIP</a>
            <a href="#lokasi">Lokasi</a>
            <a href="{{ $site['instagram'] }}" target="_blank" rel="noopener noreferrer">Instagram</a>
        </nav>
        <small>© {{ date('Y') }} XIWAY COFFEE</small>
    </div>
</footer>

{{-- Aksi cepat di HP --}}
<nav class="xw-dock" aria-label="Aksi cepat">
    <a href="#menu">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6h16M4 12h16M4 18h10"/></svg>Menu
    </a>
    <a href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 21s-7-6.1-7-11a7 7 0 1 1 14 0c0 4.9-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>Arah
    </a>
    @if ($whatsapp)
        <a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener noreferrer" class="is-primary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 11.5a8.5 8.5 0 0 1-12.6 7.4L3 20.5l1.6-5.2A8.5 8.5 0 1 1 21 11.5z"/></svg>WhatsApp
        </a>
    @else
        <a href="#vip" class="is-primary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>Reservasi
        </a>
    @endif
</nav>
</div>

@push('scripts')
<script>
function xiwayLanding({ wa }) {
    return {
        navOpen: false,
        scrolled: window.scrollY > 12,
        tab: 'all',
        query: '',
        notice: '',
        wa: wa || '',
        vip: { name: '', phone: '', date: '', time: '', notes: '' },
        contact: { name: '', message: '' },
        matches(el) {
            const q = this.query.trim().toLowerCase();
            if (this.tab === 'star' && el.dataset.star !== '1') return false;
            return !q || el.dataset.name.includes(q);
        },
        itemVisible(el) {
            return this.matches(el);
        },
        groupVisible(category, el) {
            if (this.tab !== 'all' && this.tab !== 'star' && this.tab !== category) return false;
            return [...el.querySelectorAll('.xw-item')].some((item) => this.matches(item));
        },
        get noResults() {
            // dibaca ulang tiap query/tab berubah
            this.query; this.tab;
            return [...document.querySelectorAll('.xw-menu-group')].every((group) => !this.groupVisible(group.dataset.category, group));
        },
        openWa(text) {
            if (!this.wa) {
                this.notice = 'WhatsApp admin belum tersedia.';
                return;
            }
            window.open('https://wa.me/' + this.wa + '?text=' + encodeURIComponent(text), '_blank', 'noopener');
        },
        sendVip() {
            const v = this.vip;
            const lines = [
                'Halo XIWAY Coffee, saya ingin reservasi ruang VIP.',
                '',
                'Nama: ' + v.name.trim(),
                'WhatsApp: ' + v.phone.trim(),
                'Tanggal: ' + v.date,
                'Jam: ' + v.time,
            ];
            if (v.notes.trim()) lines.push('Catatan: ' + v.notes.trim());
            this.openWa(lines.join('\n'));
        },
        sendContact() {
            const c = this.contact;
            this.openWa([
                'Halo admin XIWAY Coffee,',
                '',
                'Nama: ' + c.name.trim(),
                'Pesan: ' + c.message.trim(),
            ].join('\n'));
        },
    };
}
</script>
@endpush
@endsection
