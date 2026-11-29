@php
    $tabs = [
        'hpp.index' => 'Ringkasan HPP',
        'hpp.ingredients' => 'Bahan',
        'hpp.recipes' => 'Resep',
        'hpp.costs' => 'Biaya Operasional',
        'hpp.prices' => 'Harga Jual',
    ];
@endphp
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <div>
        <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-muted">Keuangan</p>
        <h1 class="mt-1 font-serif text-[1.75rem] font-semibold leading-none text-heading">HPP &amp; Biaya</h1>
    </div>
</div>
<nav class="mb-5 flex gap-1.5 overflow-x-auto" aria-label="Menu HPP">
    @foreach ($tabs as $route => $name)
        <a href="{{ route($route) }}" class="shrink-0 rounded-full px-4 py-2 text-[13px] font-semibold ring-1 transition {{ request()->routeIs($route) ? 'bg-heading text-white ring-heading' : 'bg-white text-[#5f574f] ring-[#ece5dd] hover:text-heading' }}">{{ $name }}</a>
    @endforeach
</nav>
@if ($errors->any())
    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-[13px] text-red-700">{{ $errors->first() }}</div>
@endif
