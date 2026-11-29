@extends('layouts.app')
@section('title', 'Dashboard')
@section('breadcrumb', 'Dashboard')
@section('content')
    @php
        $tt = $data['target'];
        $todayTarget = $tt;
        $today = $data['today'];
        $pay = $today['payments'];
        $payTotal = max(0.01, $pay['total']);
        $num = fn ($v, $d = 1) => number_format((float) $v, $d, ',', '.');
        $pacePercent = $tt['target'] > 0 ? min(100, round($data['month_pace'] / $tt['target'] * 100)) : 0;
        $hours = $data['hours'];
    @endphp

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-muted">Kasir</p>
            <h1 class="mt-1 font-serif text-[1.75rem] font-semibold leading-none text-heading">{{ $tt['date_label'] }}</h1>
        </div>
        <a href="{{ route('dashboard', ['tab' => 'food']) }}" class="rounded-full bg-white px-4 py-2 text-[13px] font-semibold text-muted ring-1 ring-[#ece5dd] hover:text-heading">Makanan</a>
    </div>

    {{-- Target hari ini --}}
    <section class="mb-5 grid overflow-hidden rounded-2xl bg-[#161414] text-white shadow-[0_18px_40px_-24px_rgba(0,0,0,.55)] lg:grid-cols-[1.3fr_1fr]">
        <div class="p-6 sm:p-8">
            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">{{ $tt['from_bep'] ? 'Target BEP hari ini' : 'Target hari ini' }} · {{ $tt['target'] }} cup</p>
            @if ($tt['reached'])
                <p class="mt-3 text-[2.6rem] font-bold leading-none text-[#7ee2a8]">Tercapai!</p>
            @else
                <p class="mt-3 text-[3rem] font-bold leading-none tabular-nums">{{ qty($tt['remaining']) }} <span class="text-[16px] font-medium text-white/60">cup lagi</span></p>
            @endif
            <div class="mt-5 h-2.5 overflow-hidden rounded-full bg-white/10">
                <div class="h-full rounded-full {{ $tt['reached'] ? 'bg-[#7ee2a8]' : 'bg-brand' }}" style="width: {{ $tt['percent'] }}%"></div>
            </div>
            <p class="mt-3 text-[13px] text-white/60">
                Terjual {{ qty($tt['cups']) }} dari {{ qty($tt['target']) }} cup ({{ $tt['percent'] }}%)
                @if ($tt['per_hour']) · sekitar <b class="text-white">{{ $tt['per_hour'] }} cup/jam</b> sampai {{ $tt['closing'] }}@endif
            </p>
            <button type="button" class="mt-5 rounded-full bg-white/10 px-4 py-2 text-[12px] font-semibold text-white hover:bg-white/15" @click="$dispatch('open-target')">Lihat target</button>
        </div>
        <div class="grid grid-cols-3 border-t border-white/10 lg:grid-cols-1 lg:border-l lg:border-t-0">
            @foreach ([['Order lunas hari ini', qty($today['orders'])], ['Cup hari ini', qty($today['cups'])], ['Pendapatan minuman hari ini', money($today['drinks'])]] as $i => [$label, $value])
                <div class="p-5 sm:px-8 {{ $i > 0 ? 'border-l border-white/10 lg:border-l-0 lg:border-t' : '' }}">
                    <p class="text-[12px] text-white/55">{{ $label }}</p>
                    <p class="mt-1 text-[1.4rem] font-bold leading-tight tabular-nums">{{ $value }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <div class="mb-5 grid gap-5 xl:grid-cols-3">
        {{-- Progres cup bulan ini --}}
        <div class="dash-card flex flex-col p-6">
            <h3 class="dash-title">Cup {{ $data['month_label'] }}</h3>
            <p class="dash-sub">{{ qty($data['month_cups']) }} cup dalam {{ $data['elapsed'] }} hari</p>
            <div class="mt-4 flex items-end justify-between gap-3">
                <p class="text-[2rem] font-bold leading-none tabular-nums text-heading">{{ $num($data['month_pace']) }} <span class="text-[13px] font-semibold text-muted">cup/hari</span></p>
                <p class="text-right text-[13px] text-muted">Target <b class="text-heading">{{ $tt['target'] }}</b> cup/hari</p>
            </div>
            <div class="mt-3 h-3 overflow-hidden rounded-full bg-[#f3eee8]">
                <div class="h-full rounded-full {{ $pacePercent >= 100 ? 'bg-[#16a34a]' : ($pacePercent >= 80 ? 'bg-[#d97706]' : 'bg-brand') }}" style="width: {{ $pacePercent }}%"></div>
            </div>
            <p class="mt-auto pt-4 text-[12px] {{ $pacePercent >= 100 ? 'font-semibold text-[#166534]' : 'text-muted' }}">
                @if ($pacePercent >= 100)
                    Rata-rata sudah memenuhi target.
                @else
                    Kurang {{ $num(max(0, $tt['target'] - $data['month_pace'])) }} cup/hari dari target.
                @endif
            </p>
        </div>

        {{-- Pembayaran hari ini --}}
        <div class="dash-card flex flex-col p-6">
            <h3 class="dash-title">Pembayaran hari ini</h3>
            <p class="dash-sub">Untuk cek kas saat tutup</p>
            <p class="mt-4 text-[1.6rem] font-bold tabular-nums text-heading">{{ money($pay['total']) }}</p>
            <div class="mt-3 flex h-2.5 gap-0.5 overflow-hidden rounded-full bg-[#f3eee8]">
                <div class="h-full rounded-full bg-heading" style="width: {{ (int) round($pay['cash'] / $payTotal * 100) }}%"></div>
                <div class="h-full rounded-full bg-brand" style="width: {{ (int) round($pay['qris'] / $payTotal * 100) }}%"></div>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-3 text-[13px]">
                <div class="rounded-xl bg-[#faf7f3] px-4 py-3">
                    <p class="flex items-center gap-2 text-[12px] text-muted"><span class="h-2 w-2 rounded-full bg-heading"></span>Cash</p>
                    <p class="mt-1 font-bold tabular-nums text-heading">{{ money($pay['cash']) }}</p>
                </div>
                <div class="rounded-xl bg-[#faf7f3] px-4 py-3">
                    <p class="flex items-center gap-2 text-[12px] text-muted"><span class="h-2 w-2 rounded-full bg-brand"></span>QRIS</p>
                    <p class="mt-1 font-bold tabular-nums text-heading">{{ money($pay['qris']) }}</p>
                </div>
            </div>
        </div>

        {{-- Jam ramai --}}
        <div class="dash-card flex flex-col p-6">
            <h3 class="dash-title">Jam ramai &amp; sepi</h3>
            <p class="dash-sub">Rata-rata 30 hari terakhir</p>
            @if ($hours['peak'])
                <div class="mt-4 space-y-3">
                    <div class="rounded-xl bg-brand-soft px-4 py-3">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-brand">Paling ramai</p>
                        <p class="mt-0.5 text-[17px] font-bold tabular-nums text-heading">{{ $hours['peak']['label'] }}–{{ sprintf('%02d.00', $hours['peak']['hour'] + 1) }} <span class="text-[12px] font-normal text-muted">· {{ $num($hours['peak']['avg']) }} order/hari</span></p>
                    </div>
                    @if ($hours['quiet'])
                        <div class="rounded-xl bg-[#f3eee8] px-4 py-3">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">Paling sepi</p>
                            <p class="mt-0.5 text-[17px] font-bold tabular-nums text-heading">{{ $hours['quiet']['label'] }}–{{ sprintf('%02d.00', $hours['quiet']['hour'] + 1) }} <span class="text-[12px] font-normal text-muted">· {{ $num($hours['quiet']['avg']) }} order/hari</span></p>
                        </div>
                    @endif
                </div>
                <p class="mt-auto pt-4 text-[12px] text-muted">Tawarkan menu andalan di jam sepi.</p>
            @else
                <p class="py-8 text-center text-sm text-muted">Belum ada data.</p>
            @endif
        </div>
    </div>

    {{-- Menu --}}
    <div class="mb-5 grid gap-5 xl:grid-cols-2">
        @foreach (['top' => 'Menu terlaris', 'bottom' => 'Menu paling sepi'] as $key => $title)
            <div class="dash-card p-6">
                <h3 class="dash-title">{{ $title }}</h3>
                <p class="dash-sub">{{ $data['month_label'] }}</p>
                <ol class="mt-4 space-y-2">
                    @foreach ($data[$key] as $i => $row)
                        <li class="flex items-center justify-between gap-3 rounded-xl bg-[#faf7f3] px-4 py-2.5 text-[13px]">
                            <span class="flex items-center gap-3">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full text-[11px] font-bold {{ $key === 'top' ? 'bg-heading text-white' : 'bg-[#e9e2da] text-[#5f574f]' }}">{{ $i + 1 }}</span>
                                <span class="font-semibold text-heading">{{ $row['name'] }}</span>
                            </span>
                            <b class="tabular-nums text-heading">{{ qty($row['qty']) }} <span class="text-[11px] font-normal text-muted">terjual</span></b>
                        </li>
                    @endforeach
                </ol>
            </div>
        @endforeach
    </div>

    @include('dashboard.partials.target-popup')
@endsection
