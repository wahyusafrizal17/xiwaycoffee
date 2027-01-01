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
                        Hari ke-{{ $o['elapsed'] }} dari {{ $o['days_in_month'] }} · biaya operasional dari catatan BOP sejauh ini
                    @else
                        Bulan penuh · biaya operasional dari catatan BOP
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
                <p class="mt-1 text-[11px] text-white/40">HPP {{ money($p['hpp']) }} + BOP tercatat {{ money($p['operational']) }}</p>
            </div>
            <div>
                <p class="text-[12px] text-white/55">Laba/rugi bersih {{ $o['is_current'] ? 's/d hari ini' : '' }}</p>
                <p class="mt-1 text-[1.6rem] font-bold leading-tight tabular-nums {{ $statusStyle['text'] }}">{{ $rp($o['net']) }}</p>
                <p class="mt-1 text-[11px] text-white/40">Omzet − total biaya</p>
            </div>
            <div>
                <p class="text-[12px] text-white/55">Proyeksi akhir bulan</p>
                <p class="mt-1 text-[1.6rem] font-bold leading-tight tabular-nums {{ ($o['projection'] ?? 0) < 0 ? 'text-[#ff8a8a]' : 'text-[#7ee2a8]' }}">{{ $o['projection'] === null ? '—' : $rp($o['projection']) }}</p>
                <p class="mt-1 text-[11px] text-white/40">{{ $o['is_current'] ? 'Pace omzet & HPP − BOP (catatan, minimal anggaran '.money($p['operational_month']).')' : 'Bulan sudah selesai' }}</p>
            </div>
        </div>
    </section>

    <div class="mb-5 grid gap-5 xl:grid-cols-2">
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
                <div class="flex justify-between gap-3"><span>Saldo rekening + kas kecil</span><b class="tabular-nums text-heading">{{ money($cash['balance']) }}</b></div>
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
    </div>

    {{-- 4. Menu terlaris & jam ramai --}}
    <div class="mb-5 grid gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <div class="dash-card overflow-hidden">
            <div class="px-6 pt-6">
                <h3 class="dash-title">Menu terlaris · 10 teratas</h3>
                <p class="dash-sub">{{ $o['month_label'] }} · laba kotor = omzet − HPP. Tanda merah: laba bersih per gelas minus (setelah biaya ops per gelas).</p>
            </div>
            <div class="table-wrap mt-3">
                <table class="w-full text-[13px]">
                    <thead class="bg-[#faf7f3] text-[11px] uppercase tracking-[0.08em] text-[#8a8178]">
                        <tr>
                            <th class="w-10 py-2 pl-6 text-left font-semibold">#</th>
                            <th class="py-2 pl-2 text-left font-semibold">Menu</th>
                            <th class="py-2 pl-3 text-right font-semibold">Qty</th>
                            <th class="py-2 pl-3 text-right font-semibold">Omzet</th>
                            <th class="py-2 pl-3 text-right font-semibold">Laba kotor</th>
                            <th class="py-2 pl-3 pr-6 text-right font-semibold">Margin</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($o['menus']['top'] as $i => $row)
                            <tr class="border-t border-[#f3eee8]">
                                <td class="py-2.5 pl-6 tabular-nums">
                                    <span class="inline-flex h-6 w-6 items-center justify-center rounded-full text-[11px] font-bold {{ $i < 3 ? 'bg-heading text-white' : 'bg-[#f3eee8] text-muted' }}">{{ $i + 1 }}</span>
                                </td>
                                <td class="py-2.5 pl-2">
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
                        @empty
                            <tr><td colspan="6" class="px-6 py-8 text-center text-sm text-muted">Belum ada penjualan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @php
            $hours = $o['hours'];
            $hourRows = collect($hours['rows']);
            $maxAvg = max(0.1, (float) $hourRows->max('avg'));
            $top3 = $hourRows->filter(fn ($r) => $r['avg'] > 0)->sortByDesc('avg')->take(3)->pluck('hour')->all();
            $until = fn ($h) => sprintf('%02d.00', $h + 1);
        @endphp
        <div class="dash-card flex flex-col p-6">
            <h3 class="dash-title">Jam ramai</h3>
            <p class="dash-sub">{{ $o['month_label'] }} · rata-rata order lunas per hari ({{ $hours['days'] }} hari), menurut jam order masuk.</p>
            @if ($hours['peak'])
                <div class="mt-4 grid grid-cols-2 gap-2">
                    <div class="rounded-xl bg-heading px-4 py-3 text-white">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-white/60">Paling ramai</p>
                        <p class="mt-0.5 text-[17px] font-bold tabular-nums">{{ $hours['peak']['label'] }}–{{ $until($hours['peak']['hour']) }}</p>
                        <p class="text-[12px] text-white/70">{{ $num($hours['peak']['avg']) }} order/hari</p>
                    </div>
                    @if ($hours['quiet'])
                        <div class="rounded-xl bg-[#f3eee8] px-4 py-3">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">Paling sepi</p>
                            <p class="mt-0.5 text-[17px] font-bold tabular-nums text-heading">{{ $hours['quiet']['label'] }}–{{ $until($hours['quiet']['hour']) }}</p>
                            <p class="text-[12px] text-muted">{{ $num($hours['quiet']['avg']) }} order/hari</p>
                        </div>
                    @endif
                </div>
                <ul class="mt-4 space-y-1.5">
                    @foreach ($hourRows as $row)
                        @php $hot = in_array($row['hour'], $top3, true); @endphp
                        <li class="grid grid-cols-[88px_minmax(0,1fr)_44px] items-center gap-2 text-[12px]">
                            <span class="tabular-nums {{ $hot ? 'font-semibold text-heading' : 'text-muted' }}">{{ $row['label'] }}–{{ $until($row['hour']) }}</span>
                            <span class="h-2.5 overflow-hidden rounded-full bg-[#f3eee8]">
                                <span class="block h-full rounded-full {{ $hot ? 'bg-heading' : 'bg-[#cdbfae]' }}" style="width: {{ round($row['avg'] / $maxAvg * 100, 1) }}%"></span>
                            </span>
                            <span class="text-right tabular-nums {{ $hot ? 'font-semibold text-heading' : 'text-muted' }}">{{ $num($row['avg']) }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-auto pt-4 text-[12px] text-muted">Siapkan stok &amp; tenaga sebelum jam ramai; tawarkan promo di jam sepi.</p>
            @else
                <p class="py-8 text-center text-sm text-muted">Belum ada data.</p>
            @endif
        </div>
    </div>
@endsection
