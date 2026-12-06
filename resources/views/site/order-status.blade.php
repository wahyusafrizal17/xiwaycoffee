@extends('layouts.site')

@section('title', 'Status Pesanan '.$order->order_number.' | XIWAY COFFEE')

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
@php
    $steps = ['waiting' => 'Dikirim', 'making' => 'Dikonfirmasi', 'ready' => 'Diantar', 'done' => 'Selesai'];
    $menuUrl = session('self_order_menu_url', route('self-order.show'));
@endphp
<div class="xo" x-data="orderStatus(@js($status))">
    <header class="xo-top">
        <div class="xo-shell xo-top-row">
            <a href="{{ route('home') }}" class="xo-logo" aria-label="XIWAY COFFEE">
                <img src="{{ asset('images/logo/xiway-wordmark.png') }}" alt="XIWAY COFFEE" width="875" height="342">
            </a>
            <span class="xo-table">{{ $order->table ? 'Meja '.$order->table->code : 'Ambil di kasir' }}</span>
        </div>
    </header>

    <main class="xo-shell xo-main xo-status">
        <div class="xo-status-card" :class="'is-' + status.key">
            <span class="xo-status-dot" aria-hidden="true"></span>
            <p class="xw-eyebrow">Pesanan {{ $order->order_number }}</p>
            <h1 x-text="status.label">{{ $status['label'] }}</h1>
            <p x-text="status.hint">{{ $status['hint'] }}</p>
            <ol class="xo-steps" x-show="status.key !== 'cancelled'">
                @foreach ($steps as $key => $label)
                    <li :class="stepDone(@js($key)) && 'is-done'">{{ $label }}</li>
                @endforeach
            </ol>
        </div>

        <section class="xo-receipt">
            <h2>Atas nama {{ $order->notes }}</h2>
            <ul class="xo-lines">
                @foreach ($order->items as $item)
                    <li>
                        <div>
                            <b>{{ qty($item->quantity) }}× {{ $item->name }}</b>
                            @if ($item->notes)<small>Catatan: {{ $item->notes }}</small>@endif
                        </div>
                        <span class="xw-price">{{ money($item->total) }}</span>
                    </li>
                @endforeach
            </ul>
            @if ((float) $order->tax_amount > 0)
                <div class="xo-sum xo-sum-sub"><span>Charge</span><span>{{ money($order->tax_amount) }}</span></div>
            @endif
            <div class="xo-sum"><span>Total</span><b>{{ money($order->grand_total) }}</b></div>
            <p class="xo-muted xo-small">Bayar di kasir dengan menyebut nama atau nomor pesanan. Simpan halaman ini untuk melihat status.</p>
        </section>

        <a href="{{ $menuUrl }}" class="xw-btn xw-btn-ghost xw-btn-block">Pesan lagi</a>
    </main>
</div>

@push('scripts')
<script>
function orderStatus(initial) {
    const order = ['waiting', 'making', 'ready', 'done'];
    return {
        status: initial,
        init() {
            if (['done', 'cancelled'].includes(this.status.key)) return;
            const tick = async () => {
                try {
                    const res = await fetch(window.location.href, { headers: { Accept: 'application/json' } });
                    if (res.ok) this.status = await res.json();
                } catch (e) {}
                if (!['done', 'cancelled'].includes(this.status.key)) setTimeout(tick, 8000);
            };
            setTimeout(tick, 8000);
        },
        stepDone(key) {
            return order.indexOf(key) <= order.indexOf(this.status.key);
        },
    };
}
</script>
@endpush
@endsection
