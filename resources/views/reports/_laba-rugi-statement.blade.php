@php
    $pct = fn ($v) => number_format($v, 1, ',', '.').'%';
    $share = fn ($v) => $s['omzet'] > 0 ? $v / $s['omzet'] * 100 : 0;
    // Susunan baris sama untuk bulan lalu & bulan ini, supaya tiap baris sejajar.
    $layout = $layout ?? [
        'service' => $s['service'] != 0,
        'other' => $s['other'] != 0,
        'hpp' => collect($s['categories'])->where('hpp', '>', 0)->pluck('name')->all(),
    ];
    $hppBy = collect($s['categories'])->keyBy('name');
@endphp
        <div class="rounded-2xl border bg-white p-6 {{ $current ? 'border-heading/25 shadow-[0_14px_34px_-22px_rgba(0,0,0,.35)]' : 'border-[#ebe4dc]' }}">
            <div class="flex items-end justify-between gap-3">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.12em] {{ $current ? 'text-heading' : 'text-muted' }}">{{ $current ? 'Bulan ini' : 'Bulan lalu' }}</p>
                    <h2 class="mt-0.5 font-serif text-xl font-semibold text-heading">Laba rugi {{ $s['label'] }}</h2>
                    <p class="mt-1 text-[12px] text-muted">Order lunas yang tidak dibatalkan{{ $current && $s['to'] < \Illuminate\Support\Carbon::parse($s['from'])->endOfMonth()->toDateString() ? ', s/d '.\Illuminate\Support\Carbon::parse($s['to'])->locale('id')->translatedFormat('j F') : '' }}.</p>
                </div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">% omzet</p>
            </div>

            @php
                $line = 'flex items-baseline justify-between gap-4 py-2 text-[13px]';
                $total = 'flex items-baseline justify-between gap-4 border-t border-[#ebe4dc] py-3 text-[14px] font-semibold text-heading';
                $section = 'mt-5 text-[11px] font-semibold uppercase tracking-[0.1em] text-muted';
            @endphp

            <p class="{{ $section }}">Pendapatan</p>
            <div class="{{ $line }}"><span>Penjualan minuman</span><span class="tabular-nums">{{ money($s['drinks']) }}</span></div>
            <div class="{{ $line }}"><span>Penjualan makanan titipan</span><span class="tabular-nums">{{ money($s['food_sales']) }}</span></div>
            @if ($layout['service'])
                <div class="{{ $line }} {{ $s['service'] == 0 ? 'text-muted' : '' }}"><span>Charge layanan</span><span class="tabular-nums">{{ money($s['service']) }}</span></div>
            @endif
            @if ($layout['other'])
                <div class="{{ $line }} {{ $s['other'] == 0 ? 'text-muted' : '' }}"><span>Penyesuaian (poin, pembulatan)</span><span class="tabular-nums">{{ money($s['other']) }}</span></div>
            @endif
            <div class="{{ $total }}"><span>Penjualan kotor</span><span class="tabular-nums">{{ money($s['gross']) }}</span></div>
            <div class="{{ $line }} text-muted"><span>Dikurangi setoran makanan ke vendor ({{ 100 - (int) config('pos.food_cafe_percent', 10) }}%)</span><span class="tabular-nums">−{{ money($s['setoran']) }}</span></div>
            @if ($layout['service'] || $layout['other'])
                <div class="{{ $line }} text-muted"><span>Dikurangi charge layanan &amp; penyesuaian (bukan omzet cafe)</span><span class="tabular-nums">−{{ money($s['service'] + $s['other']) }}</span></div>
            @endif
            <div class="{{ $total }} !border-heading"><span>Omzet cafe</span><span class="tabular-nums">{{ money($s['omzet']) }}</span></div>
            <p class="-mt-1 min-h-[2.1rem] text-[11px] text-muted">Termasuk komisi makanan {{ money($s['commission']) }}. Diskon yang sudah diberikan {{ money($s['discount']) }}.</p>

            <p class="{{ $section }}">HPP (harga pokok penjualan)</p>
            @forelse ($layout['hpp'] as $name)
                @php $hppValue = (float) ($hppBy[$name]['hpp'] ?? 0); @endphp
                <div class="{{ $line }} {{ $hppValue == 0 ? 'text-muted' : '' }}"><span>{{ $name }}</span><span class="tabular-nums">{{ money($hppValue) }}</span></div>
            @empty
                <p class="py-2 text-[13px] text-muted">Belum ada HPP. Isi cost produk agar terhitung.</p>
            @endforelse
            <div class="{{ $total }}"><span>Total HPP</span><span class="flex gap-4 tabular-nums"><span class="text-[12px] font-normal text-muted">{{ $pct($share($s['hpp'])) }}</span>{{ money($s['hpp']) }}</span></div>

            <div class="mt-1 flex items-baseline justify-between gap-4 rounded-xl bg-[#f7f3ee] px-4 py-3 text-[15px] font-semibold text-heading">
                <span>Laba kotor</span><span class="flex gap-4 tabular-nums"><span class="text-[12px] font-normal text-muted">{{ $pct($s['gross_margin']) }}</span>{{ money($s['gross_profit']) }}</span>
            </div>

            <p class="{{ $section }}">Biaya operasional</p>
            @forelse ($s['bop_rows'] as $row)
                <div class="{{ $line }} {{ $row['total'] == 0 ? 'text-muted' : '' }}"><span>{{ $row['label'] }}@if ($row['note']) <span class="text-[11px] text-muted">· {{ $row['note'] }}</span>@endif</span><span class="tabular-nums">{{ money($row['total']) }}</span></div>
            @empty
                <p class="py-2 text-[13px] text-muted">Belum ada catatan BOP bulan ini.</p>
            @endforelse
            <div class="{{ $total }}"><span>Total biaya operasional</span><span class="flex gap-4 tabular-nums"><span class="text-[12px] font-normal text-muted">{{ $pct($share($s['operational'])) }}</span>{{ money($s['operational']) }}</span></div>
            <p class="-mt-1 min-h-[2.1rem] text-[11px] text-muted">Dari catatan di halaman <a href="{{ route('reports.expenses', ['period' => 'month', 'month' => $s['month']]) }}" class="font-medium text-heading underline">BOP</a> {{ $s['label'] }}.@if ($s['bop_ingredients'] > 0) Bahan Baku {{ money($s['bop_ingredients']) }} tidak dihitung di sini karena sudah masuk lewat HPP.@endif</p>

            <div class="mt-4 flex items-baseline justify-between gap-4 rounded-xl px-4 py-4 text-[16px] font-bold {{ $s['net'] < 0 ? 'bg-brand-soft text-brand' : 'bg-[#eaf6ee] text-[#166534]' }}">
                <span>Laba bersih <span class="ml-1 text-[12px] font-semibold">{{ $s['status'] }}</span></span>
                <span class="flex gap-4 tabular-nums"><span class="text-[12px] font-medium">{{ $pct($s['net_margin']) }}</span>{{ money($s['net']) }}</span>
            </div>
            @if (! empty($compare))
                @php $diff = abs($compare['net']) >= 1 ? ($s['net'] - $compare['net']) / abs($compare['net']) * 100 : null; @endphp
                <p class="mt-2 text-right text-[12px] {{ $s['net'] >= $compare['net'] ? 'text-[#166534]' : 'text-brand' }}">
                    {{ $s['net'] >= $compare['net'] ? '▲' : '▼' }} {{ money(abs($s['net'] - $compare['net'])) }}@if ($diff !== null) ({{ $pct(abs($diff)) }})@endif dari {{ $compare['label'] }}
                </p>
            @endif
        </div>
