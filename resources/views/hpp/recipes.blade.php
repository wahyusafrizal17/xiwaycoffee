@extends('layouts.app')
@section('title', 'Resep')
@section('breadcrumb', 'Keuangan')
@section('content')
    @include('hpp.partials.tabs')

    <div class="grid items-start gap-5 lg:grid-cols-[280px_1fr]">
        <div class="dash-card max-h-[75vh] overflow-y-auto p-3">
            @foreach ($menus->groupBy(fn ($m) => $m->category?->name) as $category => $items)
                <p class="px-3 pb-1 pt-3 text-[11px] font-semibold uppercase tracking-[0.1em] text-muted">{{ $category }}</p>
                @foreach ($items as $menu)
                    <a href="{{ route('hpp.recipes', ['product' => $menu->id]) }}" class="flex items-center justify-between gap-2 rounded-xl px-3 py-2 text-[13px] {{ $selected?->id === $menu->id ? 'bg-heading text-white' : 'text-heading hover:bg-[#faf7f3]' }}">
                        <span class="truncate">{{ $menu->name }}</span>
                        <span class="shrink-0 tabular-nums {{ $selected?->id === $menu->id ? 'text-white/70' : ($menu->boms->isEmpty() ? 'text-[#c2410c]' : 'text-muted') }}">{{ $menu->boms->isEmpty() ? 'belum' : money($menu->cost) }}</span>
                    </a>
                @endforeach
            @endforeach
        </div>

        @if ($selected)
            <form method="POST" action="{{ route('hpp.recipes.save', $selected) }}" class="dash-card p-6"
                  x-data="recipeEditor(@js($lines), @js($ingredients), {{ (float) $selected->price }}, {{ $opsPerCup }}, {{ $selected->excluded_from_ops ? 'true' : 'false' }})">
                @csrf @method('PUT')
                <div class="dash-head">
                    <div>
                        <h3 class="dash-title">Resep {{ $selected->name }}</h3>
                        <p class="dash-sub">{{ $selected->category?->name }} · harga jual sekarang {{ money($selected->price) }}. HPP = jumlah (takaran × harga per satuan).</p>
                    </div>
                </div>

                <div class="mt-5 space-y-2">
                    <div class="hidden grid-cols-[1fr_120px_110px_40px] gap-2 px-1 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted sm:grid">
                        <span>Bahan</span><span class="text-right">Takaran</span><span class="text-right">Biaya</span><span></span>
                    </div>
                    <template x-for="(line, index) in lines" :key="index">
                        <div class="grid grid-cols-[1fr_120px_110px_40px] items-center gap-2">
                            <select class="input !h-10 text-[13px]" :name="`lines[${index}][component_id]`" x-model="line.component_id" required>
                                <option value="">Pilih bahan</option>
                                <template x-for="item in ingredients" :key="item.id">
                                    <option :value="item.id" x-text="item.name" :selected="item.id === line.component_id"></option>
                                </template>
                            </select>
                            <div class="relative">
                                <input class="input !h-10 !pr-12 text-right text-[13px]" type="number" step="any" min="0.0001" :name="`lines[${index}][quantity]`" x-model.number="line.quantity" required>
                                <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-[11px] text-muted" x-text="unit(line)"></span>
                            </div>
                            <span class="text-right text-[13px] font-semibold tabular-nums text-heading" x-text="rupiah(cost(line))"></span>
                            <button type="button" class="flex h-9 w-9 items-center justify-center rounded-full text-muted hover:bg-brand-soft hover:text-brand" @click="lines.splice(index, 1)" aria-label="Hapus baris">✕</button>
                        </div>
                    </template>
                    <button type="button" class="mt-1 text-[13px] font-semibold text-brand" @click="lines.push({ component_id: '', quantity: 1 })">+ Tambah bahan</button>
                </div>

                <label class="mt-5 flex items-center gap-2 text-[13px] text-heading">
                    <input type="hidden" name="excluded_from_ops" value="0">
                    <input type="checkbox" name="excluded_from_ops" value="1" x-model="excluded">
                    Bebas biaya operasional (biaya ops per gelas = 0, contoh: Air Mineral)
                </label>

                <div class="mt-5 grid gap-3 rounded-2xl bg-[#faf7f3] p-4 text-[13px] sm:grid-cols-4">
                    <div><p class="text-muted">HPP</p><p class="mt-0.5 text-[17px] font-bold tabular-nums text-heading" x-text="rupiah(hpp())"></p></div>
                    <div><p class="text-muted">Biaya ops/gelas</p><p class="mt-0.5 text-[17px] font-bold tabular-nums text-heading" x-text="rupiah(excluded ? 0 : ops)"></p></div>
                    <div><p class="text-muted">Food cost</p><p class="mt-0.5 text-[17px] font-bold tabular-nums" :class="foodCost() > {{ \App\Services\HppService::FOOD_COST_WARNING }} ? 'text-[#c2410c]' : 'text-heading'" x-text="foodCost().toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '%'"></p></div>
                    <div><p class="text-muted">Laba bersih/gelas</p><p class="mt-0.5 text-[17px] font-bold tabular-nums" :class="net() < 0 ? 'text-brand' : 'text-[#166534]'" x-text="rupiah(net())"></p></div>
                </div>

                <div class="mt-5 flex justify-end">
                    <button class="btn-primary !h-11 !rounded-xl !px-6 text-[14px]" type="submit">Simpan resep</button>
                </div>
            </form>
        @endif
    </div>
@endsection

@push('scripts')
<script>
    function recipeEditor(lines, ingredients, price, ops, excluded) {
        const byId = Object.fromEntries(ingredients.map((item) => [item.id, item]));
        const units = { G: 'gr', POR: 'porsi' };

        return {
            lines: lines.length ? lines : [{ component_id: '', quantity: 1 }],
            ingredients,
            price,
            ops,
            excluded,
            unit(line) {
                const code = byId[line.component_id]?.unit || '';
                return units[code] || code.toLowerCase();
            },
            cost(line) {
                return (Number(line.quantity) || 0) * (byId[line.component_id]?.cost || 0);
            },
            hpp() {
                return this.lines.reduce((sum, line) => sum + this.cost(line), 0);
            },
            foodCost() {
                return this.price > 0 ? this.hpp() / this.price * 100 : 0;
            },
            net() {
                return this.price - this.hpp() - (this.excluded ? 0 : this.ops);
            },
            rupiah(value) {
                return (value < 0 ? '-' : '') + 'Rp ' + Math.round(Math.abs(value)).toLocaleString('id-ID');
            },
        };
    }
</script>
@endpush
