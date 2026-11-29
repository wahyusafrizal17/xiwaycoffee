@extends('layouts.app')
@section('title', 'Dashboard')
@section('breadcrumb', 'Dashboard')
@section('content')
    @php
        $o = $overview;
        $p = $o['profit'];
        $b = $o['bep'];
        $cash = $o['cash'];
        $rp = fn ($v) => ($v < 0 ? '-' : '').money(abs($v));
        $num = fn ($v, $d = 1) => number_format((float) $v, $d, ',', '.');
        $statusStyle = [
            'rugi' => ['label' => 'RUGI', 'chip' => 'bg-brand text-white', 'text' => 'text-[#ff8a8a]'],
            'bep' => ['label' => 'BEP', 'chip' => 'bg-[#facc15] text-[#422006]', 'text' => 'text-[#fde68a]'],
            'untung' => ['label' => 'UNTUNG', 'chip' => 'bg-[#16a34a] text-white', 'text' => 'text-[#7ee2a8]'],
        ][$o['status']];
        $cupPercent = $b['reachable'] && $b['day'] > 0 ? min(100, round($b['pace_day'] / $b['day'] * 100)) : 0;
    @endphp

    <form method="GET" action="{{ route('dashboard') }}" class="mb-5 flex flex-wrap items-end gap-3">
        <input type="hidden" name="period" value="month">
        <div>
            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">Bulan</label>
            <input class="input !h-10 !rounded-xl text-[13px]" type="month" name="month" value="{{ \Illuminate\Support\Carbon::parse($o['from'])->format('Y-m') }}" required>
        </div>
        <button type="submit" class="btn-primary !h-10 !rounded-xl !px-5 text-[13px]">Terapkan</button>
        <div class="ml-auto flex items-center gap-2">
            <a href="{{ route('dashboard.detail', ['period' => 'month', 'month' => \Illuminate\Support\Carbon::parse($o['from'])->format('Y-m')]) }}" class="rounded-full bg-white px-4 py-2 text-[13px] font-semibold text-heading ring-1 ring-[#ece5dd] hover:ring-[#d9cfc4]">Laporan detail →</a>
            <a href="{{ route('dashboard', ['tab' => 'food']) }}" class="rounded-full bg-white px-4 py-2 text-[13px] font-semibold text-muted ring-1 ring-[#ece5dd] hover:text-heading">Makanan</a>
        </div>
    </form>

    {{-- 1. Status bulan ini --}}
    <section class="mb-5 rounded-2xl bg-[#161414] p-6 text-white shadow-[0_18px_40px_-24px_rgba(0,0,0,.55)] sm:p-8">
        <div class="flex flex-wrap items-center gap-4">
            <span class="rounded-xl px-4 py-2 text-[1.6rem] font-black leading-none tracking-wide {{ $statusStyle['chip'] }}">{{ $statusStyle['label'] }}</span>
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">Status {{ $o['month_label'] }}</p>
                <p class="mt-1 text-[13px] text-white/60">
                    @if ($o['is_current'])
                        Hari ke-{{ $o['elapsed'] }} dari {{ $o['days_in_month'] }} · biaya operasional dihitung {{ $o['elapsed'] }}/{{ $o['days_in_month'] }} bulan
                    @else
                        Bulan penuh · biaya operasional 1 bulan
                    @endif
                </p>
            </div>
        </div>
        <div class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
            <div>
                <p class="text-[12px] text-white/55">Omzet kafe</p>
                <p class="mt-1 text-[1.6rem] font-bold leading-tight tabular-nums">{{ money($p['omzet']) }}</p>
                <p class="mt-1 text-[11px] text-white/40">Minuman {{ money($p['drinks']) }} + komisi makanan {{ money($p['commission']) }}</p>
            </div>
            <div>
                <p class="text-[12px] text-white/55">Total biaya</p>
                <p class="mt-1 text-[1.6rem] font-bold leading-tight tabular-nums">{{ money($o['total_cost']) }}</p>
                <p class="mt-1 text-[11px] text-white/40">HPP {{ money($p['hpp']) }} + biaya ops {{ money($p['operational']) }}</p>
            </div>
            <div>
                <p class="text-[12px] text-white/55">Laba/rugi bersih {{ $o['is_current'] ? 's/d hari ini' : '' }}</p>
                <p class="mt-1 text-[1.6rem] font-bold leading-tight tabular-nums {{ $statusStyle['text'] }}">{{ $rp($o['net']) }}</p>
                <p class="mt-1 text-[11px] text-white/40">Omzet − total biaya</p>
            </div>
            <div>
                <p class="text-[12px] text-white/55">Proyeksi akhir bulan</p>
                <p class="mt-1 text-[1.6rem] font-bold leading-tight tabular-nums {{ ($o['projection'] ?? 0) < 0 ? 'text-[#ff8a8a]' : 'text-[#7ee2a8]' }}">{{ $o['projection'] === null ? '—' : $rp($o['projection']) }}</p>
                <p class="mt-1 text-[11px] text-white/40">{{ $o['is_current'] ? 'Pace omzet & HPP sekarang − biaya ops penuh' : 'Bulan sudah selesai' }}</p>
            </div>
        </div>
    </section>

    <div class="mb-5 grid gap-5 xl:grid-cols-3">
        {{-- 2. Progres BEP --}}
        <div class="dash-card flex flex-col p-6">
            <h3 class="dash-title">Progres BEP</h3>
            <p class="dash-sub">{{ qty($o['cups']) }} cup terjual · {{ qty($o['orders']) }} order lunas</p>
            @if (! $b['reachable'])
                <p class="mt-4 rounded-xl bg-brand-soft px-4 py-3 text-[13px] font-semibold text-brand">Harga jual di bawah HPP, BEP tidak bisa tercapai.</p>
            @else
                <div class="mt-4 flex items-end justify-between gap-3">
                    <p class="text-[2rem] font-bold leading-none tabular-nums text-heading">{{ $num($b['pace_day']) }} <span class="text-[13px] font-semibold text-muted">cup/hari</span></p>
                    <p class="text-right text-[13px] text-muted">BEP <b class="text-heading">{{ $num($b['day']) }}</b> cup/hari</p>
                </div>
                <div class="mt-3 h-3 overflow-hidden rounded-full bg-[#f3eee8]">
                    <div class="h-full rounded-full {{ $cupPercent >= 100 ? 'bg-[#16a34a]' : ($cupPercent >= 80 ? 'bg-[#d97706]' : 'bg-brand') }}" style="width: {{ $cupPercent }}%"></div>
                </div>
                <p class="mt-1.5 text-[11px] text-muted">{{ $cupPercent }}% dari BEP · {{ qty($b['month']) }} cup/bulan</p>
                <div class="mt-auto pt-4">
                    @if ($b['shortfall_per_day'] > 0)
                        <p class="rounded-xl bg-brand-soft px-4 py-3 text-[13px] font-semibold text-brand">Kurang {{ $num($b['shortfall_per_day']) }} cup/hari untuk BEP</p>
                    @else
                        <p class="rounded-xl bg-[#eaf6ee] px-4 py-3 text-[13px] font-semibold text-[#166534]">Rata-rata sudah di atas BEP</p>
                    @endif
                    <p class="mt-2 text-[11px] text-muted">Margin kontribusi {{ money($b['margin']) }}/cup (tertimbang) · {{ \App\Services\BepService::operatingDays() }} hari buka · BEP tunai tanpa penyusutan: {{ qty($b['cash_month']) }} cup/bulan</p>
                </div>
            @endif
        </div>

        {{-- 3. Kas --}}
        <div class="dash-card flex flex-col p-6">
            <h3 class="dash-title">Kas</h3>
            <p class="dash-sub">Posisi saat ini</p>
            <div class="mt-4 space-y-2.5 text-[13px]">
                <div class="flex justify-between gap-3"><span>Saldo rekening</span><b class="tabular-nums text-heading">{{ money($cash['balance']) }}</b></div>
                <div class="flex justify-between gap-3"><span>Setoran makanan belum disetor</span><span class="whitespace-nowrap tabular-nums">−{{ money($cash['setoran_outstanding']) }}</span></div>
                <div class="flex justify-between gap-3"><span>Kewajiban belum dibayar {{ $cash['month_label'] }}</span><span class="whitespace-nowrap tabular-nums">−{{ money($cash['unpaid']) }}</span></div>
                <div class="flex justify-between gap-3 border-t border-[#ece5dd] pt-2.5 text-[15px] font-bold">
                    <span>Saldo aman</span>
                    <span class="tabular-nums {{ $cash['safe'] < 0 ? 'text-brand' : 'text-[#166534]' }}">{{ $rp($cash['safe']) }}</span>
                </div>
            </div>
            <div class="mt-auto space-y-2 pt-4">
                @if ($cash['safe'] < 0)
                    <p class="rounded-xl bg-brand-soft px-4 py-2.5 text-[12px] font-semibold text-brand">Saldo tidak cukup untuk menutup kewajiban bulan ini.</p>
                @endif
                @if (abs($o['payment_gap']) >= 1)
                    <p class="rounded-xl border border-[#f5d0a9] bg-[#fff7ed] px-4 py-2.5 text-[12px] text-[#9a3412]">Selisih pembayaran vs pendapatan {{ $rp($o['payment_gap']) }} (bayar {{ money($o['payment_total']) }}, pendapatan {{ money($o['gross']) }}).</p>
                @endif
            </div>
        </div>

        {{-- 5. Bagi hasil / rugi --}}
        <div class="dash-card flex flex-col p-6">
            <div class="dash-head">
                <div>
                    <h3 class="dash-title">{{ $o['net'] < 0 ? 'Bagi rugi' : 'Bagi hasil' }}</h3>
                    <p class="dash-sub">Laba bersih {{ $o['is_current'] ? 's/d hari ini' : '' }} × porsi modal</p>
                </div>
                <span class="shrink-0 rounded-full px-3 py-1 text-[11px] font-semibold {{ $o['shares_payable'] ? 'bg-[#eaf6ee] text-[#166534]' : 'bg-[#f3eee8] text-[#5f574f]' }}">{{ $o['shares_payable'] ? 'Bisa dibagikan' : 'Belum bisa dibagikan' }}</span>
            </div>
            <div class="mt-4 space-y-2">
                @foreach ($o['shares'] as $share)
                    <div class="flex items-center justify-between gap-3 rounded-xl bg-[#faf7f3] px-4 py-2.5 text-[13px]">
                        <span><b class="text-heading">{{ $share['name'] }}</b> <span class="text-muted">· {{ $num($share['percent']) }}%</span></span>
                        <b class="tabular-nums {{ $share['amount'] < 0 ? 'text-brand' : 'text-heading' }}">{{ $rp($share['amount']) }}</b>
                    </div>
                @endforeach
            </div>
            <p class="mt-auto pt-4 text-[11px] text-muted">
                @if ($o['net'] < 0)
                    Tidak ada uang yang dibagikan; rugi mengurangi modal masing-masing partner.
                @elseif (! $o['shares_payable'])
                    Laba ada, tapi saldo aman belum positif. Tahan pembagian sampai kewajiban tertutup.
                @else
                    Laba dan saldo aman positif.
                @endif
            </p>
        </div>
    </div>

    {{-- 4. Menu --}}
    <div class="mb-5 grid gap-5 xl:grid-cols-2">
        @foreach (['top' => 'Menu terlaris', 'bottom' => 'Menu paling sepi'] as $key => $title)
            <div class="dash-card overflow-hidden">
                <div class="px-6 pt-6">
                    <h3 class="dash-title">{{ $title }}</h3>
                    <p class="dash-sub">{{ $o['month_label'] }} · laba kotor = omzet − HPP. Tanda merah: laba bersih per gelas minus (setelah biaya ops per gelas).</p>
                </div>
                <div class="table-wrap mt-3">
                    <table class="w-full text-[13px]">
                        <thead class="bg-[#faf7f3] text-[11px] uppercase tracking-[0.08em] text-[#8a8178]">
                            <tr>
                                <th class="px-6 py-2 text-left font-semibold">Menu</th>
                                <th class="py-2 pl-3 text-right font-semibold">Qty</th>
                                <th class="py-2 pl-3 text-right font-semibold">Omzet</th>
                                <th class="py-2 pl-3 text-right font-semibold">Laba kotor</th>
                                <th class="py-2 pl-3 pr-6 text-right font-semibold">Margin</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($o['menus'][$key] as $row)
                                <tr class="border-t border-[#f3eee8]">
                                    <td class="px-6 py-2.5">
                                        <span class="font-semibold text-heading">{{ $row['name'] }}</span>
                                        @if (($row['net_per_cup'] ?? 0) < 0)
                                            <span class="ml-1 rounded-full bg-brand-soft px-2 py-0.5 text-[10px] font-semibold text-brand" title="Laba bersih per gelas">{{ $rp($row['net_per_cup']) }}/gelas</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 pl-3 text-right tabular-nums">{{ qty($row['qty']) }}</td>
                                    <td class="py-2.5 pl-3 text-right tabular-nums">{{ money($row['omzet']) }}</td>
                                    <td class="py-2.5 pl-3 text-right tabular-nums">{{ $rp($row['gross_profit']) }}</td>
                                    <td class="py-2.5 pl-3 pr-6 text-right tabular-nums">{{ $row['margin'] === null ? '—' : $num($row['margin']).'%' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>
@endsection
