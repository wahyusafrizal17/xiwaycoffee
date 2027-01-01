@extends('layouts.app')
@section('title', 'Laba Rugi')
@section('breadcrumb', 'Keuangan')
@section('content')
    @php
        $s = $summary;
        $p = $s['previous'];
        $pct = fn ($v) => number_format($v, 1, ',', '.').'%';
        $change = function ($now, $before) {
            if (abs($before) < 1) {
                return null;
            }

            return ($now - $before) / abs($before) * 100;
        };
        $netChange = $p ? $change($s['net'], $p['net']) : null;
    @endphp

    <form method="GET" action="{{ route('reports.laba-rugi') }}" class="mb-5 flex flex-wrap items-end gap-3">
        <div>
            <label class="label">Bulan</label>
            <input class="input !h-10 !rounded-xl" type="month" name="month" value="{{ $filters['month'] }}" required>
        </div>
        @if ($canSwitchOutlet)
            <div>
                <label class="label">Outlet</label>
                <select class="input !h-10 !min-w-[180px] !rounded-xl" name="outlet_id">
                    @foreach ($outlets as $outlet)
                        <option value="{{ $outlet->id }}" @selected((int) $outletId === $outlet->id)>{{ $outlet->name }}</option>
                    @endforeach
                </select>
            </div>
        @else
            <input type="hidden" name="outlet_id" value="{{ $outletId }}">
        @endif
        <button type="submit" class="btn-primary !h-10 !rounded-xl !px-5 text-[13px]">Terapkan</button>
    </form>

    {{-- Ringkasan utama --}}
    <section class="mb-5 overflow-hidden rounded-2xl bg-[#161414] text-white shadow-[0_18px_40px_-24px_rgba(0,0,0,.55)]">
        <div class="grid lg:grid-cols-[1.2fr_1fr]">
            <div class="p-6 sm:p-8">
                <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">Laba bersih · {{ $s['label'] }}</p>
                <p class="mt-3 text-[2.6rem] font-semibold leading-none tracking-tight tabular-nums sm:text-[3.25rem] {{ $s['net'] < 0 ? 'text-[#ff8a8a]' : 'text-[#7ee2a8]' }}">{{ money($s['net']) }}</p>
                <div class="mt-4 flex flex-wrap items-center gap-2 text-[12px]">
                    <span class="rounded-full px-2.5 py-1 font-semibold {{ $s['net'] < 0 ? 'bg-[#ff8a8a]/15 text-[#ff8a8a]' : 'bg-[#7ee2a8]/15 text-[#7ee2a8]' }}">{{ $s['status'] }} · margin {{ $pct($s['net_margin']) }}</span>
                    @if ($netChange !== null)
                        <span class="rounded-full bg-white/10 px-2.5 py-1 font-medium text-white/70">{{ $netChange >= 0 ? '▲' : '▼' }} {{ $pct(abs($netChange)) }} dari {{ $p['label'] }}</span>
                    @endif
                </div>
                <p class="mt-5 text-[12px] text-white/40">Omzet cafe − HPP resep − biaya operasional.</p>
            </div>
            <div class="grid grid-cols-2 border-t border-white/10 lg:border-l lg:border-t-0">
                <div class="border-b border-r border-white/10 p-6">
                    <p class="text-[12px] text-white/60">Omzet cafe</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums">{{ money($s['omzet']) }}</p>
                </div>
                <div class="border-b border-white/10 p-6">
                    <p class="text-[12px] text-white/60">Laba kotor</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums">{{ money($s['gross_profit']) }}</p>
                    <p class="mt-0.5 text-[11px] text-white/40">Margin {{ $pct($s['gross_margin']) }}</p>
                </div>
                <div class="border-r border-white/10 p-6">
                    <p class="text-[12px] text-white/60">Total biaya operasional</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums">{{ money($s['operational']) }}</p>
                </div>
                <div class="p-6">
                    <p class="text-[12px] text-white/60">Order lunas</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums">{{ qty($s['orders']) }}</p>
                    <p class="mt-0.5 text-[11px] text-white/40">Rata-rata {{ money($s['aov']) }} · {{ qty($s['cups']) }} cup</p>
                </div>
            </div>
        </div>
    </section>

    {{-- Laba rugi bulan lalu (kiri) vs bulan ini (kanan), dengan susunan baris yang sama --}}
    @php
        $both = array_filter([$p, $s]);
        $hppNames = collect($both)
            ->flatMap(fn ($month) => collect($month['categories'])->where('hpp', '>', 0)->pluck('name'))
            ->unique()
            ->sortBy(fn ($name) => collect($s['categories'])->search(fn ($row) => $row['name'] === $name) === false ? PHP_INT_MAX : collect($s['categories'])->search(fn ($row) => $row['name'] === $name))
            ->values()
            ->all();
        $layout = [
            'service' => collect($both)->contains(fn ($month) => $month['service'] != 0),
            'other' => collect($both)->contains(fn ($month) => $month['other'] != 0),
            'hpp' => $hppNames,
        ];
    @endphp
    <div class="mb-5 grid items-start gap-5 xl:grid-cols-2">
        @if ($p)
            @include('reports._laba-rugi-statement', ['s' => $p, 'current' => false, 'compare' => null, 'layout' => $layout])
        @endif
        @include('reports._laba-rugi-statement', ['s' => $s, 'current' => true, 'compare' => $p, 'layout' => $layout])
    </div>

    {{-- Per kategori --}}
    <div class="mb-5 overflow-hidden rounded-2xl border border-[#ebe4dc] bg-white">
        <div class="px-6 pt-6">
            <h2 class="font-serif text-xl font-semibold text-heading">Laba per kategori</h2>
            <p class="mt-1 text-[12px] text-muted">Penjualan setelah diskon. Untuk makanan titipan, laba cafe hanya komisinya.</p>
        </div>
        <div class="table-wrap mt-4">
            <table class="w-full text-[13px]">
                <thead class="text-[11px] uppercase tracking-[0.08em] text-muted">
                    <tr class="border-b border-[#f0ebe4]">
                        <th class="px-6 py-3 text-left font-semibold">Kategori</th>
                        <th class="py-3 pl-3 text-right font-semibold">Qty</th>
                        <th class="py-3 pl-3 text-right font-semibold">Penjualan</th>
                        <th class="py-3 pl-3 text-right font-semibold">HPP</th>
                        <th class="py-3 pl-3 text-right font-semibold">Laba cafe</th>
                        <th class="py-3 pl-3 pr-6 text-right font-semibold">Margin</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($s['categories'] as $row)
                        <tr class="border-b border-[#f6f2ee] last:border-0">
                            <td class="px-6 py-3 font-medium text-heading">
                                {{ $row['name'] }}
                                @if ($row['consignment'])
                                    <span class="ml-1 rounded-full bg-[#fff3e8] px-2 py-0.5 text-[10px] font-semibold text-[#c2410c]">titipan</span>
                                @endif
                            </td>
                            <td class="py-3 pl-3 text-right tabular-nums">{{ qty($row['qty']) }}</td>
                            <td class="py-3 pl-3 text-right tabular-nums">{{ money($row['sales']) }}</td>
                            <td class="py-3 pl-3 text-right tabular-nums text-muted">{{ money($row['hpp']) }}</td>
                            <td class="py-3 pl-3 text-right font-semibold tabular-nums {{ $row['profit'] < 0 ? 'text-brand' : 'text-heading' }}">{{ money($row['profit']) }}</td>
                            <td class="py-3 pl-3 pr-6 text-right tabular-nums text-muted">{{ $pct($row['margin']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-14 text-center text-sm text-muted">Belum ada penjualan di bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
