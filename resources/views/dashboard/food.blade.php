@extends('layouts.app')
@section('title', $foodOnly ? 'Dashboard Makanan' : 'Dashboard')
@section('breadcrumb', 'Dashboard')
@section('content')
    @php
        $d = $data;
        $num = fn ($v, $dec = 1) => number_format((float) $v, $dec, ',', '.');
        $pct = (int) round($d['rate'] * 100);
        $month = \Illuminate\Support\Carbon::parse($d['from'])->format('Y-m');
    @endphp

    <form method="GET" action="{{ route('dashboard') }}" class="mb-5 flex flex-wrap items-end gap-3">
        <input type="hidden" name="tab" value="food">
        <div>
            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">Bulan</label>
            <input class="input !h-10 !rounded-xl text-[13px]" type="month" name="month" value="{{ $month }}" required>
        </div>
        <button type="submit" class="btn-primary !h-10 !rounded-xl !px-5 text-[13px]">Terapkan</button>
        @unless ($foodOnly)
            <div class="ml-auto inline-flex !h-10 items-center gap-1 rounded-xl bg-brand-soft p-1">
                <a href="{{ route('dashboard', ['month' => $month]) }}" class="rounded-lg px-4 py-1.5 text-[13px] font-medium text-muted">Cafe</a>
                <a href="{{ route('dashboard', ['tab' => 'food', 'month' => $month]) }}" class="rounded-lg bg-brand px-4 py-1.5 text-[13px] font-medium text-white" aria-current="page">Makanan</a>
            </div>
        @endunless
    </form>

    {{-- Ringkasan bulan --}}
    <section class="mb-5 grid overflow-hidden rounded-2xl bg-[#161414] text-white shadow-[0_18px_40px_-24px_rgba(0,0,0,.55)] {{ $showShare ? 'lg:grid-cols-[1.3fr_1fr]' : '' }}">
        <div class="p-6 sm:p-8">
            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">Pendapatan makanan · {{ $d['month_label'] }}</p>
            <p class="mt-3 text-[2.6rem] font-bold leading-none tracking-tight tabular-nums sm:text-[3.1rem]">{{ money($d['sales']) }}</p>
            <p class="mt-3 text-[13px] text-white/55">{{ qty($d['portions']) }} porsi · rata-rata {{ $num($d['pace']) }} porsi/hari · setelah diskon</p>
        </div>
        @if ($showShare)
            <div class="grid grid-cols-2 border-t border-white/10 lg:grid-cols-1 lg:border-l lg:border-t-0">
                <div class="p-5 sm:px-8">
                    <p class="text-[12px] text-white/55">Komisi cafe ({{ $pct }}%)</p>
                    <p class="mt-1 text-[1.5rem] font-bold tabular-nums text-[#f4c27a]">{{ money($d['commission']) }}</p>
                </div>
                <div class="border-l border-white/10 p-5 sm:px-8 lg:border-l-0 lg:border-t">
                    <p class="text-[12px] text-white/55">Bagian mitra ({{ 100 - $pct }}%)</p>
                    <p class="mt-1 text-[1.5rem] font-bold tabular-nums">{{ money($d['setoran']) }}</p>
                </div>
            </div>
        @endif
    </section>

    <div class="mb-5 grid gap-5 {{ $showShare ? 'xl:grid-cols-3' : 'xl:grid-cols-2' }}">
        @if ($showShare)
            {{-- Setoran ke mitra --}}
            <div class="dash-card flex flex-col p-6">
                <div class="dash-head">
                    <div>
                        <h3 class="dash-title">Setoran ke mitra</h3>
                        <p class="dash-sub">Total yang belum disetor, semua periode</p>
                    </div>
                    <a href="{{ route('reports.setoran') }}" class="shrink-0 rounded-full bg-brand-soft px-3 py-1 text-[12px] font-semibold text-brand hover:bg-[#f8d0d4]">{{ $canSettle ? 'Catat setoran' : 'Lihat' }}</a>
                </div>
                <p class="mt-4 text-[2rem] font-bold leading-none tabular-nums {{ $d['outstanding'] > 0 ? 'text-brand' : 'text-[#166534]' }}">{{ money($d['outstanding']) }}</p>
                <div class="mt-4 space-y-2 text-[13px]">
                    <div class="flex justify-between gap-3"><span class="text-muted">Bagian mitra {{ $d['month_label'] }}</span><span class="tabular-nums">{{ money($d['setoran']) }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-muted">Sudah disetor untuk {{ $d['month_label'] }}</span><span class="tabular-nums">−{{ money($d['paid']) }}</span></div>
                    @if (abs($d['carry']) >= 1)
                        <div class="flex justify-between gap-3">
                            <span class="text-muted">{{ $d['carry'] < 0 ? 'Kelebihan setor periode lain' : 'Tunggakan periode lain' }}</span>
                            <span class="tabular-nums">{{ $d['carry'] < 0 ? '−' : '+' }}{{ money(abs($d['carry'])) }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between gap-3 border-t border-[#ece5dd] pt-2 font-bold text-heading"><span>Total belum disetor</span><span class="tabular-nums">{{ money($d['outstanding']) }}</span></div>
                </div>
            </div>
        @endif

        {{-- Hari ini --}}
        <div class="dash-card flex flex-col p-6">
            <h3 class="dash-title">Hari ini</h3>
            <p class="dash-sub">{{ now('Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y') }}</p>
            <div class="mt-4 grid grid-cols-2 gap-3">
                <div class="rounded-xl bg-[#faf7f3] p-4">
                    <p class="text-[12px] text-muted">Porsi terjual</p>
                    <p class="mt-1 text-[1.6rem] font-bold tabular-nums text-heading">{{ qty($d['today_portions']) }}</p>
                </div>
                <div class="rounded-xl bg-[#faf7f3] p-4">
                    <p class="text-[12px] text-muted">Pendapatan</p>
                    <p class="mt-1 text-[1.6rem] font-bold tabular-nums text-heading">{{ money($d['today_sales']) }}</p>
                </div>
            </div>
            <p class="mt-auto pt-4 text-[12px] text-muted">Rata-rata {{ $d['month_label'] }}: {{ $num($d['pace']) }} porsi/hari.</p>
        </div>

        {{-- Tren --}}
        <div class="dash-card flex flex-col p-6">
            <h3 class="dash-title">Tren penjualan makanan</h3>
            <p class="dash-sub">14 hari sampai {{ \Illuminate\Support\Carbon::parse($d['to'])->locale('id')->translatedFormat('d M Y') }} · total {{ money($d['trend']->sum('total')) }}</p>
            <div class="relative mt-4 min-h-44 flex-1"><canvas id="foodTrend" role="img" aria-label="Tren penjualan makanan"></canvas></div>
        </div>
    </div>

    {{-- Menu --}}
    <div class="mb-5 grid gap-5 xl:grid-cols-2">
        @foreach (['top' => 'Makanan terlaris', 'bottom' => 'Makanan paling sepi'] as $key => $title)
            <div class="dash-card overflow-hidden">
                <div class="px-6 pt-6">
                    <h3 class="dash-title">{{ $title }}</h3>
                    <p class="dash-sub">{{ $d['month_label'] }}@if ($showShare) · bagian mitra {{ 100 - $pct }}% dari penjualan @endif</p>
                </div>
                <div class="table-wrap mt-3">
                    <table class="w-full text-[13px]">
                        <thead class="bg-[#faf7f3] text-[11px] uppercase tracking-[0.08em] text-[#8a8178]">
                            <tr>
                                <th class="px-6 py-2 text-left font-semibold">Menu</th>
                                <th class="py-2 pl-3 text-right font-semibold">Qty</th>
                                <th class="py-2 pl-3 text-right font-semibold {{ $showShare ? '' : 'pr-6' }}">Penjualan</th>
                                @if ($showShare)
                                    <th class="py-2 pl-3 pr-6 text-right font-semibold">Bagian mitra</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($d[$key] as $row)
                                <tr class="border-t border-[#f3eee8]">
                                    <td class="px-6 py-2.5 font-semibold text-heading">{{ $row['name'] }}</td>
                                    <td class="py-2.5 pl-3 text-right tabular-nums">{{ qty($row['qty']) }}</td>
                                    <td class="py-2.5 pl-3 text-right tabular-nums {{ $showShare ? '' : 'pr-6' }}">{{ money($row['sales']) }}</td>
                                    @if ($showShare)
                                        <td class="py-2.5 pl-3 pr-6 text-right tabular-nums">{{ money($row['setoran']) }}</td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-10 text-center text-muted">Belum ada menu makanan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const el = document.getElementById('foodTrend');
        if (!el || !window.Chart) return;
        const rupiah = (v) => 'Rp ' + Math.round(v).toLocaleString('id-ID');
        const compact = (v) => v >= 1e6 ? (v / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt' : v >= 1e3 ? Math.round(v / 1e3) + ' rb' : String(v);
        new window.Chart(el, {
            type: 'line',
            data: {
                labels: @json($d['trend']->pluck('d')->map(fn ($day) => \Illuminate\Support\Carbon::parse($day)->locale('id')->translatedFormat('d M'))),
                datasets: [{
                    data: @json($d['trend']->pluck('total')->map(fn ($v) => (float) $v)),
                    borderColor: '#e8192c',
                    backgroundColor: 'rgba(232,25,44,.08)',
                    fill: true,
                    tension: .35,
                    borderWidth: 2,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#e8192c',
                    pointRadius: 3,
                }],
            },
            options: {
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { backgroundColor: '#161414', padding: 10, cornerRadius: 10, displayColors: false, callbacks: { label: (item) => rupiah(item.parsed.y) } },
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false }, ticks: { color: '#8a8580', font: { size: 10 } } },
                    y: { beginAtZero: true, border: { display: false }, grid: { color: 'rgba(0,0,0,.05)' }, ticks: { color: '#8a8580', font: { size: 10 }, maxTicksLimit: 4, callback: (v) => compact(v) } },
                },
            },
        });
    });
</script>
@endpush
