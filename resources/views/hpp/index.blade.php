@extends('layouts.app')
@section('title', 'Ringkasan HPP')
@section('breadcrumb', 'Keuangan')
@section('content')
    @include('hpp.partials.tabs')
    @php
        $rp = fn ($v) => ($v < 0 ? '-' : '').money(abs($v));
        $warn = \App\Services\HppService::FOOD_COST_WARNING;
    @endphp

    <div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="dash-card p-5">
            <p class="dash-label">Biaya operasional per bulan</p>
            <p class="dash-value">{{ money($monthlyCosts) }}</p>
            <p class="dash-hint">Termasuk penyusutan barang sekali beli</p>
        </div>
        <div class="dash-card p-5">
            <p class="dash-label">Biaya tunai per bulan</p>
            <p class="dash-value">{{ money($monthlyCash) }}</p>
            <p class="dash-hint">Tanpa penyusutan</p>
        </div>
        <div class="dash-card p-5">
            <p class="dash-label">Biaya ops per gelas</p>
            <p class="dash-value">{{ money($opsPerCup) }}</p>
            <p class="dash-hint">{{ money($monthlyCosts) }} ÷ ({{ $cupsPerDay }} gelas × {{ $openDays }} hari)</p>
        </div>
        <div class="dash-card p-5">
            <p class="dash-label">Target & hari buka</p>
            <p class="dash-value">{{ $cupsPerDay }} <span class="text-[14px] font-semibold text-muted">gelas/hari</span></p>
            <p class="dash-hint">{{ $openDays }} hari buka/bulan · <a href="{{ route('settings.index') }}" class="font-semibold text-brand hover:underline">ubah di Settings</a></p>
        </div>
    </div>

    <div class="dash-card overflow-hidden">
        <div class="px-6 pt-6">
            <h3 class="dash-title">Ringkasan HPP &amp; laba per gelas</h3>
            <p class="dash-sub">HPP dari resep. Food cost di atas {{ $warn }}% diberi tanda. Harga jual = harga yang berlaku sekarang di kasir.</p>
        </div>
        <div class="table-wrap mt-4">
            <table class="w-full text-[13px]">
                <thead class="bg-[#faf7f3] text-[11px] uppercase tracking-[0.08em] text-[#8a8178]">
                    <tr>
                        <th class="px-4 py-2.5 text-left font-semibold">No</th>
                        <th class="py-2.5 text-left font-semibold">Kategori</th>
                        <th class="py-2.5 text-left font-semibold">Menu</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">HPP</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Biaya ops/gelas</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Total biaya/gelas</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Harga jual</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Food cost</th>
                        <th class="py-2.5 pl-3 pr-6 text-right font-semibold">Laba bersih/gelas</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $i => $row)
                        <tr class="border-t border-[#f3eee8]">
                            <td class="px-4 py-2.5 tabular-nums text-muted">{{ $i + 1 }}</td>
                            <td class="py-2.5 text-muted">{{ $row['category'] }}</td>
                            <td class="py-2.5 font-semibold text-heading">
                                <a href="{{ route('hpp.recipes', ['product' => $row['product']->id]) }}" class="hover:underline">{{ $row['name'] }}</a>
                                @unless ($row['has_recipe'])
                                    <span class="ml-1 rounded-full bg-[#fef3c7] px-2 py-0.5 text-[10px] font-semibold text-[#92400e]">belum ada resep</span>
                                @endunless
                                @if ($row['product']->excluded_from_ops)
                                    <span class="ml-1 rounded-full bg-[#f3eee8] px-2 py-0.5 text-[10px] font-semibold text-[#5f574f]">bebas biaya ops</span>
                                @endif
                            </td>
                            <td class="py-2.5 pl-3 text-right tabular-nums">{{ money($row['hpp']) }}</td>
                            <td class="py-2.5 pl-3 text-right tabular-nums text-muted">{{ money($row['ops']) }}</td>
                            <td class="py-2.5 pl-3 text-right tabular-nums">{{ money($row['total']) }}</td>
                            <td class="py-2.5 pl-3 text-right font-semibold tabular-nums text-heading">{{ money($row['price']) }}</td>
                            <td class="py-2.5 pl-3 text-right tabular-nums {{ $row['food_cost'] !== null && $row['food_cost'] > $warn ? 'font-semibold text-[#c2410c]' : '' }}">
                                {{ $row['food_cost'] === null ? '—' : number_format($row['food_cost'], 1, ',', '.').'%' }}@if ($row['food_cost'] !== null && $row['food_cost'] > $warn) ⚠@endif
                            </td>
                            <td class="py-2.5 pl-3 pr-6 text-right font-semibold tabular-nums {{ ($row['net'] ?? 0) < 0 ? 'text-brand' : 'text-[#166534]' }}">{{ $row['net'] === null ? '—' : $rp($row['net']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
