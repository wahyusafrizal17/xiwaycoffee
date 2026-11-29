@extends('layouts.app')
@section('title', 'Biaya Operasional')
@section('breadcrumb', 'Keuangan')
@section('content')
    @include('hpp.partials.tabs')
    @php
        $categories = collect(\App\Enums\ExpenseCategory::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()]);
        $fields = function (array $item = []) use ($categories) {
            return [
                'name' => $item['name'] ?? '',
                'amount' => isset($item['amount']) ? (float) $item['amount'] : '',
                'period' => $item['period'] ?? 'month',
                'lifetime' => ($item['lifetime'] ?? 0) ?: '',
                'category' => $item['category'] ?? 'lain',
                'notes' => $item['notes'] ?? '',
            ];
        };
    @endphp

    <div class="mb-5 grid gap-4 sm:grid-cols-3">
        <div class="dash-card p-5">
            <p class="dash-label">Total biaya per bulan</p>
            <p class="dash-value">{{ money($monthlyCosts) }}</p>
            <p class="dash-hint">Termasuk penyusutan barang sekali beli</p>
        </div>
        <div class="dash-card p-5">
            <p class="dash-label">Total biaya tunai per bulan</p>
            <p class="dash-value">{{ money($monthlyCash) }}</p>
            <p class="dash-hint">Uang yang benar-benar keluar tiap bulan</p>
        </div>
        <div class="dash-card p-5">
            <p class="dash-label">Biaya ops per gelas</p>
            <p class="dash-value">{{ money($opsPerCup) }}</p>
            <p class="dash-hint">÷ ({{ $cupsPerDay }} gelas × {{ $openDays }} hari) · <a href="{{ route('settings.index') }}" class="font-semibold text-brand hover:underline">ubah target</a></p>
        </div>
    </div>

    <div class="mb-4 rounded-xl bg-[#faf7f3] px-4 py-3 text-[12px] text-[#5f574f]">
        Bahan baku, cup, dan es tidak dimasukkan di sini karena sudah dihitung lewat HPP resep, supaya tidak terhitung dua kali.
    </div>

    <div class="dash-card mb-5 overflow-hidden" x-data="{ editing: null }">
        <div class="table-wrap">
            <table class="w-full text-[13px]">
                <thead class="bg-[#faf7f3] text-[11px] uppercase tracking-[0.08em] text-[#8a8178]">
                    <tr>
                        <th class="px-6 py-2.5 text-left font-semibold">Biaya</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Nominal</th>
                        <th class="py-2.5 pl-3 text-left font-semibold">Jenis</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Per bulan</th>
                        <th class="py-2.5 pl-3 pr-6 text-right font-semibold"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($costs as $index => $item)
                        <tr class="border-t border-[#f3eee8] align-top">
                            <td class="px-6 py-3">
                                <p class="font-semibold text-heading">{{ $item['name'] }}</p>
                                <p class="text-[11px] text-muted">{{ $categories[$item['category']] ?? $item['category'] }}@if ($item['notes']) · {{ $item['notes'] }}@endif</p>
                                <div x-show="editing === {{ $index }}" x-cloak class="mt-3">
                                    @include('hpp.partials.cost-form', ['index' => $index, 'values' => $fields(bop_plan_source()[$index] ?? []), 'categories' => $categories])
                                </div>
                            </td>
                            <td class="py-3 pl-3 text-right tabular-nums">{{ money($item['amount']) }}</td>
                            <td class="py-3 pl-3">{{ bop_period_label($item['period']) }}@if ($item['period'] === 'once') <span class="text-muted">· {{ $item['lifetime'] }} bln</span>@endif</td>
                            <td class="py-3 pl-3 text-right font-semibold tabular-nums text-heading">{{ money($item['monthly']) }}</td>
                            <td class="py-3 pl-3 pr-6 text-right">
                                <div class="flex justify-end gap-1.5">
                                    <button type="button" class="rounded-full bg-[#f3eee8] px-3 py-1 text-[12px] font-semibold text-heading" @click="editing = editing === {{ $index }} ? null : {{ $index }}">Ubah</button>
                                    <form method="POST" action="{{ route('hpp.costs.destroy') }}" onsubmit="return confirm('Hapus biaya {{ e($item['name']) }}?')">
                                        @csrf @method('DELETE')
                                        <input type="hidden" name="index" value="{{ $index }}">
                                        <button class="rounded-full bg-brand-soft px-3 py-1 text-[12px] font-semibold text-brand" type="submit">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-12 text-center text-muted">Belum ada biaya operasional.</td></tr>
                    @endforelse
                </tbody>
                <tfoot class="border-t-2 border-[#ece5dd] text-[13px] font-semibold text-heading">
                    <tr><td class="px-6 py-3" colspan="3">Total biaya operasional per bulan</td><td class="py-3 pl-3 text-right tabular-nums">{{ money($monthlyCosts) }}</td><td></td></tr>
                    <tr><td class="px-6 pb-4 text-muted" colspan="3">Total biaya tunai per bulan (tanpa penyusutan)</td><td class="pb-4 pl-3 text-right tabular-nums text-muted">{{ money($monthlyCash) }}</td><td></td></tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="dash-card p-6">
        <h3 class="dash-title">Tambah biaya</h3>
        <p class="dash-sub">Bulanan = nominal · Tahunan = nominal ÷ 12 · Sekali beli = nominal ÷ umur pakai (penyusutan).</p>
        <div class="mt-4">
            @include('hpp.partials.cost-form', ['index' => null, 'values' => $fields(), 'categories' => $categories])
        </div>
    </div>
@endsection
