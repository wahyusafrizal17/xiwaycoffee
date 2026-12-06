@extends('layouts.app')
@section('title', 'QR Pesan Meja')
@section('breadcrumb', 'Front of house')
@section('content')
<style>
    .qr-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 16px; }
    .qr-card { position: relative; display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 20px 16px; border: 1px dashed #d6cec4; border-radius: 18px; background: #fff; text-align: center; break-inside: avoid; }
    .qr-card.is-off { opacity: .35; }
    .qr-card img.qr { width: 180px; height: 180px; image-rendering: pixelated; }
    .qr-card .logo { height: 34px; width: auto; }
    .qr-card .table { font-size: 22px; font-weight: 700; letter-spacing: -.01em; color: #14213f; }
    .qr-card .hint { font-size: 12px; line-height: 1.45; color: #6b6b6b; }
    .qr-pick { position: absolute; top: 12px; left: 12px; width: 18px; height: 18px; accent-color: #1a2f5a; }
    @media print {
        @page { margin: 10mm; }
        body * { visibility: hidden; }
        .qr-print, .qr-print * { visibility: visible; }
        .qr-print { position: absolute; inset: 0; }
        .qr-grid { grid-template-columns: repeat(3, 1fr); gap: 8mm; }
        .qr-card { border-color: #999; }
        .qr-card.is-off, .qr-pick { display: none !important; }
    }
</style>

@php
    $old = old('mode', 'range');
@endphp
<div class="space-y-5" x-data="{ picked: @js($tables->pluck('id')->push('general')->all()), manage: {{ $errors->any() ? 'true' : 'false' }}, mode: @js($old), editing: null }">
    <section class="card p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="stat-kicker">Pesan dari meja</p>
                <h1 class="mt-1 text-xl font-semibold tracking-tight text-heading">QR code per meja</h1>
                <p class="mt-1 max-w-2xl text-sm text-muted">Pelanggan scan, pilih menu, dan pesanan masuk ke POS sebagai <b>Hold · Menunggu konfirmasi</b>. Kasir konfirmasi, bar/dapur proses, lalu antar ke meja. Pembayaran tetap di kasir.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($canManage)
                    <button type="button" class="btn-ghost !py-2" @click="manage = !manage" x-text="manage ? 'Tutup kelola meja' : 'Kelola meja ({{ $allTables->count() }})'"></button>
                @endif
                <button type="button" class="btn-primary !py-2" onclick="window.print()" :disabled="!picked.length">
                    Cetak <span x-text="picked.length"></span> QR
                </button>
            </div>
        </div>
        @unless ($enabled)
            <p class="mt-4 rounded-xl bg-[#fdecec] px-4 py-3 text-sm font-medium text-[#9b1c1c]">Pesan lewat web sedang <b>nonaktif</b>. Pelanggan yang scan akan melihat menu, tapi tidak bisa mengirim pesanan. Aktifkan di Settings.</p>
        @endunless
        @if ($errors->any())
            <div class="mt-4 rounded-xl bg-[#fdecec] px-4 py-3 text-sm text-[#9b1c1c]">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif
    </section>

    @if ($canManage)
        <section class="card overflow-hidden" x-show="manage" x-cloak>
            <div class="grid gap-6 p-6 lg:grid-cols-[340px_minmax(0,1fr)]">
                <form method="POST" action="{{ route('tables.qr.add') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="mode" :value="mode">
                    <div>
                        <h2 class="text-base font-semibold text-heading">Tambah meja</h2>
                        <div class="mt-3 inline-flex rounded-full bg-[#f4f0eb] p-1 text-sm">
                            <button type="button" class="rounded-full px-4 py-1.5" :class="mode === 'range' ? 'bg-white font-semibold shadow-sm' : 'text-muted'" @click="mode = 'range'">Banyak sekaligus</button>
                            <button type="button" class="rounded-full px-4 py-1.5" :class="mode === 'single' ? 'bg-white font-semibold shadow-sm' : 'text-muted'" @click="mode = 'single'">Satu meja</button>
                        </div>
                    </div>

                    <div class="space-y-3" x-show="mode === 'range'">
                        <div>
                            <label class="label">Awalan kode (opsional)</label>
                            <input class="input" name="prefix" value="{{ old('prefix') }}" placeholder="mis. T- / VIP- / kosongkan">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="label">Dari nomor</label>
                                <input class="input" type="number" name="from" min="0" max="999" value="{{ old('from', 1) }}">
                            </div>
                            <div>
                                <label class="label">Sampai nomor</label>
                                <input class="input" type="number" name="to" min="0" max="999" value="{{ old('to', 10) }}">
                            </div>
                        </div>
                        <label class="inline-flex items-center gap-2 text-sm text-heading">
                            <input type="checkbox" name="pad" value="1" class="h-4 w-4" @checked(old('pad'))> Pakai 2 digit (01, 02, …)
                        </label>
                        <p class="text-xs text-muted">Contoh: awalan <b>T-</b>, 1–10, 2 digit → T-01 … T-10. Kode yang sudah ada dilewati.</p>
                    </div>

                    <div class="space-y-3" x-show="mode === 'single'" x-cloak>
                        <div>
                            <label class="label">Kode meja</label>
                            <input class="input" name="code" value="{{ old('code') }}" placeholder="mis. 21 / VIP-1 / Teras-2">
                        </div>
                        <div>
                            <label class="label">Nama (opsional)</label>
                            <input class="input" name="name" value="{{ old('name') }}" placeholder="Kosong = Meja {kode}">
                        </div>
                    </div>

                    <div>
                        <label class="label">Kapasitas kursi</label>
                        <input class="input" type="number" name="capacity" min="1" max="50" value="{{ old('capacity', 4) }}">
                    </div>
                    <button class="btn-primary w-full">Tambah</button>
                </form>

                <div class="min-w-0">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 class="text-base font-semibold text-heading">Daftar meja</h2>
                        <p class="text-xs text-muted">Hanya meja <b>aktif</b> yang punya QR dan muncul di POS.</p>
                    </div>
                    <div class="mt-3 max-h-[460px] divide-y divide-line overflow-y-auto rounded-xl border border-line">
                        @forelse ($allTables as $table)
                            <div class="flex flex-wrap items-center gap-3 px-4 py-2.5 {{ $table->is_active ? '' : 'bg-[#faf8f5]' }}">
                                <template x-if="editing !== {{ $table->id }}">
                                    <div class="flex min-w-0 flex-1 items-center gap-3">
                                        <span class="min-w-[64px] text-sm font-semibold {{ $table->is_active ? 'text-heading' : 'text-muted line-through' }}">{{ $table->code }}</span>
                                        <span class="truncate text-sm text-muted">{{ $table->name }}</span>
                                    </div>
                                </template>
                                <template x-if="editing === {{ $table->id }}">
                                    <form method="POST" action="{{ route('tables.qr.update', $table) }}" class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                                        @csrf @method('PUT')
                                        <input class="input !h-9 !w-28" name="code" value="{{ $table->code }}" required maxlength="20">
                                        <input class="input !h-9 min-w-0 flex-1" name="name" value="{{ $table->name }}" required maxlength="50">
                                        <button class="btn-primary !h-9 !py-0">Simpan</button>
                                        <button type="button" class="btn-ghost !h-9 !py-0" @click="editing = null">Batal</button>
                                    </form>
                                </template>
                                <div class="flex items-center gap-2" x-show="editing !== {{ $table->id }}">
                                    <form method="POST" action="{{ route('tables.qr.update', $table) }}">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="toggle" value="1">
                                        <button class="rounded-full px-3 py-1 text-xs font-semibold {{ $table->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-[#efebe6] text-muted' }}" title="Klik untuk {{ $table->is_active ? 'nonaktifkan' : 'aktifkan' }}">
                                            {{ $table->is_active ? 'Aktif' : 'Nonaktif' }}
                                        </button>
                                    </form>
                                    <button type="button" class="text-xs font-medium text-heading hover:text-brand" @click="editing = {{ $table->id }}">Ubah</button>
                                    <form method="POST" action="{{ route('tables.qr.destroy', $table) }}" onsubmit="return confirm('Hapus meja {{ $table->code }}? QR yang sudah tercetak untuk meja ini tidak berlaku lagi.')">
                                        @csrf @method('DELETE')
                                        <button class="text-xs font-medium text-[#b42318]">Hapus</button>
                                    </form>
                                </div>
                            </div>
                        @empty
                            <p class="px-4 py-8 text-center text-sm text-muted">Belum ada meja. Tambahkan di samping.</p>
                        @endforelse
                    </div>
                    <p class="mt-2 text-xs text-muted">Mengubah kode meja membuat QR lama meja itu tidak berlaku — cetak ulang QR-nya.</p>
                </div>
            </div>
        </section>
    @endif

    <section class="flex flex-wrap items-center justify-between gap-3 text-sm">
        <p class="text-muted">Centang kartu yang mau dicetak. <span class="font-medium text-heading" x-text="picked.length"></span> dipilih.</p>
        <div class="flex gap-3">
            <button type="button" class="font-medium text-brand" @click="picked = @js($tables->pluck('id')->push('general')->all())">Pilih semua</button>
            <button type="button" class="font-medium text-muted" @click="picked = []">Kosongkan</button>
        </div>
    </section>

    <div class="qr-print">
        <div class="qr-grid">
            @foreach ($tables as $table)
                <label class="qr-card" :class="!picked.includes({{ $table['id'] }}) && 'is-off'">
                    <input type="checkbox" class="qr-pick" value="{{ $table['id'] }}" x-model.number="picked">
                    <img class="logo" src="{{ asset('images/logo/xiway-wordmark.png') }}" alt="XIWAY COFFEE">
                    <img class="qr" src="{{ $table['qr'] }}" alt="QR meja {{ $table['code'] }}">
                    <span class="table">Meja {{ $table['code'] }}</span>
                    <span class="hint">Scan untuk pesan dari meja.<br>Bayar di kasir.</span>
                </label>
            @endforeach
            <label class="qr-card" :class="!picked.includes('general') && 'is-off'">
                <input type="checkbox" class="qr-pick" value="general" x-model="picked">
                <img class="logo" src="{{ asset('images/logo/xiway-wordmark.png') }}" alt="XIWAY COFFEE">
                <img class="qr" src="{{ $general['qr'] }}" alt="QR pesan umum">
                <span class="table">Pesan dari meja</span>
                <span class="hint">Scan, pilih nomor mejamu, lalu pesan.<br>Kasir antar ke meja. Bayar di kasir.</span>
            </label>
        </div>
        @if ($tables->isEmpty())
            <p class="mt-4 text-sm text-muted">Belum ada meja aktif. Tambahkan lewat “Kelola meja”.</p>
        @endif
    </div>
</div>
@endsection
