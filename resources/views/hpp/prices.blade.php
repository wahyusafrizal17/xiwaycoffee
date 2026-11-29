@extends('layouts.app')
@section('title', 'Harga Jual')
@section('breadcrumb', 'Keuangan')
@section('content')
    @include('hpp.partials.tabs')
    @php
        $rp = fn ($v) => ($v < 0 ? '-' : '').money(abs($v));
        $pct = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', '.').'%';
        $warn = \App\Services\HppService::FOOD_COST_WARNING;
        $scheduledCount = collect($rows)->whereNotNull('scheduled')->count();
    @endphp

    <form method="POST" action="{{ route('hpp.prices.schedule') }}" class="dash-card mb-5 overflow-hidden">
        @csrf
        <div class="flex flex-wrap items-end justify-between gap-4 px-6 pt-6">
            <div>
                <h3 class="dash-title">Pratinjau &amp; jadwal harga jual</h3>
                <p class="dash-sub">{{ $scheduledCount }} menu punya harga terjadwal. Isi kolom "Harga baru" untuk menjadwalkan; harga di kasir berganti otomatis pada tanggal berlaku. Transaksi lama tetap memakai harga dan HPP saat itu.</p>
            </div>
            <div class="flex items-end gap-2">
                <div>
                    <label class="label">Berlaku mulai</label>
                    <input class="input !h-10" type="date" name="effective_from" value="{{ old('effective_from', $defaultDate) }}" required>
                </div>
                <button class="btn-primary !h-10 !rounded-xl !px-5 text-[13px]" type="submit">Jadwalkan</button>
            </div>
        </div>
        <div class="table-wrap mt-4">
            <table class="w-full text-[13px]">
                <thead class="bg-[#faf7f3] text-[11px] uppercase tracking-[0.08em] text-[#8a8178]">
                    <tr>
                        <th class="px-6 py-2.5 text-left font-semibold">Menu</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">HPP</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Harga sekarang</th>
                        <th class="py-2.5 pl-3 text-left font-semibold">Harga baru</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Food cost</th>
                        <th class="py-2.5 pl-3 pr-6 text-right font-semibold">Laba bersih/gelas</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php [$now, $next, $scheduled] = [$row['now'], $row['next'], $row['scheduled']]; @endphp
                        <tr class="border-t border-[#f3eee8]">
                            <td class="px-6 py-2.5">
                                <p class="font-semibold text-heading">{{ $now['name'] }}</p>
                                <p class="text-[11px] text-muted">{{ $now['category'] }}</p>
                            </td>
                            <td class="py-2.5 pl-3 text-right tabular-nums">{{ money($now['hpp']) }}</td>
                            <td class="py-2.5 pl-3 text-right tabular-nums">{{ money($now['price']) }}</td>
                            <td class="py-2.5 pl-3">
                                <input class="input !h-9 w-28 text-right text-[13px]" type="number" min="1" step="500" name="prices[{{ $now['product']->id }}]" placeholder="—" aria-label="Harga baru {{ $now['name'] }}">
                                @if ($scheduled)
                                    <span class="mt-1 flex items-center gap-1 text-[11px] text-[#166534]">
                                        {{ money($scheduled->price) }} mulai {{ $scheduled->effective_from->locale('id')->translatedFormat('d M Y') }}
                                    </span>
                                @endif
                            </td>
                            <td class="py-2.5 pl-3 text-right tabular-nums">
                                <span class="{{ $now['food_cost'] > $warn ? 'text-[#c2410c]' : '' }}">{{ $pct($now['food_cost']) }}</span>
                                @if ($next)
                                    → <span class="font-semibold {{ $next['food_cost'] > $warn ? 'text-[#c2410c]' : 'text-heading' }}">{{ $pct($next['food_cost']) }}</span>
                                @endif
                            </td>
                            <td class="py-2.5 pl-3 pr-6 text-right tabular-nums">
                                <span class="{{ $now['net'] < 0 ? 'text-brand' : '' }}">{{ $rp($now['net']) }}</span>
                                @if ($next)
                                    → <span class="font-semibold {{ $next['net'] < 0 ? 'text-brand' : 'text-[#166534]' }}">{{ $rp($next['net']) }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="px-6 py-4 text-[11px] text-muted">Laba bersih = harga − HPP − biaya ops per gelas {{ money($opsPerCup) }}. Panah menunjukkan nilai setelah harga terjadwal berlaku.</p>
    </form>

    <div class="grid gap-5 xl:grid-cols-2">
        <div class="dash-card p-6">
            <h3 class="dash-title">Harga terjadwal</h3>
            <div class="mt-4 space-y-2 text-[13px]">
                @forelse (collect($rows)->pluck('scheduled')->filter() as $price)
                    <div class="flex items-center justify-between gap-3 border-t border-[#f3eee8] pt-2">
                        <span><b class="text-heading">{{ $price->product?->name }}</b> · {{ money($price->price) }} mulai {{ $price->effective_from->locale('id')->translatedFormat('d M Y') }}</span>
                        <form method="POST" action="{{ route('hpp.prices.cancel', $price) }}">
                            @csrf @method('DELETE')
                            <button class="rounded-full bg-brand-soft px-3 py-1 text-[12px] font-semibold text-brand" type="submit">Batalkan</button>
                        </form>
                    </div>
                @empty
                    <p class="text-muted">Tidak ada harga terjadwal.</p>
                @endforelse
            </div>
        </div>
        <div class="dash-card p-6">
            <h3 class="dash-title">Riwayat harga yang sudah berlaku</h3>
            <div class="mt-4 space-y-2 text-[13px]">
                @forelse ($history as $price)
                    <div class="flex flex-wrap justify-between gap-2 border-t border-[#f3eee8] pt-2">
                        <span><b class="text-heading">{{ $price->product?->name }}</b> · {{ money($price->old_price) }} → {{ money($price->price) }}</span>
                        <span class="text-muted">{{ $price->effective_from->locale('id')->translatedFormat('d M Y') }}</span>
                    </div>
                @empty
                    <p class="text-muted">Belum ada perubahan harga.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
