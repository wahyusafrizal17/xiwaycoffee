@extends('layouts.app')
@section('title', 'Dashboard')
@section('breadcrumb', 'Dashboard')
@section('content')
    @php
        $showFinance = auth()->user()->hasPermission('reports.view');
        $showFoodShare = $showFinance || auth()->user()->hasPermission('reports.food');
        $periodLabel = $range['label'] ?? $metrics['label'] ?? '';
        $filterPeriod = $period;
        $tabs = ['cafe' => 'Cafe', 'food' => 'Makanan'];
        $isCafe = $tab === 'cafe';
        $margin = $metrics['ops_sales'] > 0 ? (int) round($metrics['net'] / $metrics['ops_sales'] * 100) : null;
        $opsMonthly = $metrics['ops_label'] !== $periodLabel;
        $mixTotal = max(0.01, $metrics['drinks'] + $metrics['food_cafe']);
        $drinkShare = (int) round($metrics['drinks'] / $mixTotal * 100);
        $foodCups = $charts['top_food']->sum('qty');
    @endphp

    <form
        method="GET"
        action="{{ route('dashboard') }}"
        class="mb-5 flex flex-wrap items-end gap-3"
        x-data="dashboardFilter(@js([
            'period' => $filterPeriod,
            'date' => $range['date'] ?? now()->toDateString(),
            'month' => $range['month'] ?? now()->format('Y-m'),
            'year' => $range['year'] ?? now()->format('Y'),
            'from' => $range['from'] ?? now()->startOfMonth()->toDateString(),
            'to' => $range['to'] ?? now()->toDateString(),
            'outlet_id' => $outletId,
        ]))"
    >
        @if ($outletId)
            <input type="hidden" name="outlet_id" :value="outlet_id">
        @endif
        @if ($tab !== 'cafe')
            <input type="hidden" name="tab" value="{{ $tab }}">
        @endif

        <div>
            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">Filter</label>
            <div class="relative min-w-[160px]">
                <button type="button" class="input flex !h-10 w-full items-center justify-between gap-2 !rounded-xl !pr-3 text-left text-[13px] font-medium" @click="open = !open" @click.outside="open = false">
                    <span x-text="typeLabel"></span>
                    <svg class="h-4 w-4 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 9l6 6 6-6"/></svg>
                </button>
                <div class="absolute left-0 z-20 mt-1 w-full overflow-hidden rounded-xl bg-[#3a3a3a] py-1 text-[13px] text-white shadow-lg" x-show="open" x-cloak>
                    <template x-for="opt in options" :key="opt.value">
                        <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-white/10" @click="period = opt.value; open = false">
                            <span class="w-4 text-center" x-text="period === opt.value ? '✓' : ''"></span>
                            <span x-text="opt.label"></span>
                        </button>
                    </template>
                </div>
                <input type="hidden" name="period" :value="period">
            </div>
        </div>

        <div class="min-w-[200px] flex-1 sm:flex-none">
            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">&nbsp;</label>
            <div class="relative" x-show="period === 'day'">
                <input class="input !h-10 !rounded-xl !pr-10 text-[13px]" type="date" name="date" x-model="date" :disabled="period !== 'day'">
                <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-heading">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3M5 11h14M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </span>
            </div>
            <div class="relative" x-show="period === 'month'" x-cloak>
                <input class="input !h-10 !rounded-xl !pr-10 text-[13px]" type="month" name="month" x-model="month" :disabled="period !== 'month'">
                <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-heading">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3M5 11h14M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </span>
            </div>
            <div class="relative" x-show="period === 'year'" x-cloak>
                <input class="input !h-10 !rounded-xl !pr-10 text-[13px]" type="number" name="year" min="2020" max="2100" x-model="year" :disabled="period !== 'year'">
                <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-heading">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3M5 11h14M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </span>
            </div>
            <div class="flex flex-wrap gap-2" x-show="period === 'range'" x-cloak>
                <input class="input !h-10 !min-w-[140px] !rounded-xl text-[13px]" type="date" name="from" x-model="from" :disabled="period !== 'range'">
                <input class="input !h-10 !min-w-[140px] !rounded-xl text-[13px]" type="date" name="to" x-model="to" :disabled="period !== 'range'">
            </div>
        </div>

        <div>
            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">&nbsp;</label>
            <button type="submit" class="btn-primary !h-10 !rounded-xl !px-5 text-[13px]">Terapkan</button>
        </div>

        @unless ($foodOnly)
        <div class="ml-auto inline-flex !h-10 items-center gap-1 rounded-xl bg-brand-soft p-1">
            @foreach ($tabs as $key => $name)
                <a
                    href="{{ route('dashboard', array_merge(request()->except('tab'), $key === 'cafe' ? [] : ['tab' => $key])) }}"
                    class="rounded-lg px-4 py-1.5 text-[13px] font-medium {{ $tab === $key ? 'bg-brand text-white' : 'text-muted' }}"
                    @if ($tab === $key) aria-current="page" @endif
                >{{ $name }}</a>
            @endforeach
        </div>
        @endunless
    </form>


    @php
        $sections = array_filter([
            'ringkasan' => 'Ringkasan',
            'bep' => $bep ? 'Analisa BEP' : null,
            'penjualan' => 'Penjualan',
            'operasional' => $isCafe && $showFinance ? 'Operasional & bagi hasil' : null,
            'pembayaran' => $isCafe ? 'Pembayaran & pelanggan' : null,
        ]);
    @endphp
    <nav class="dash-nav" aria-label="Bagian dashboard">
        @foreach ($sections as $id => $name)
            <a href="#{{ $id }}">{{ $name }}</a>
        @endforeach
    </nav>

    <div id="ringkasan" class="scroll-mt-24">
    {{-- Ringkasan utama --}}
    <section class="relative z-10 rounded-2xl bg-[#161414] text-white shadow-[0_18px_40px_-24px_rgba(0,0,0,.55)]">
        <div class="grid lg:grid-cols-[1.35fr_1fr]">
            <div class="p-6 sm:p-8">
                <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">
                    @if ($isCafe)
                        {{ $showFinance ? 'Omzet cafe' : 'Pendapatan minuman' }}
                    @else
                        Pendapatan makanan
                    @endif
                    · {{ $periodLabel }}
                </p>
                <p class="mt-3 font-sans text-[2.6rem] font-semibold leading-none tracking-tight tabular-nums sm:text-[3.25rem]">
                    {{ money($isCafe ? ($showFinance ? $metrics['sales'] : $metrics['drinks']) : $metrics['food_sales']) }}
                </p>

                @if ($isCafe && $showFinance)
                    <div class="mt-7">
                        <div class="flex h-2 gap-0.5 overflow-hidden rounded-full bg-white/10">
                            <div class="h-full rounded-full bg-brand" style="width: {{ $drinkShare }}%"></div>
                            <div class="h-full flex-1 rounded-full bg-[#f4c27a]"></div>
                        </div>
                        <div class="mt-4 grid grid-cols-2 gap-4 text-[13px]">
                            <div>
                                <p class="flex items-center gap-2 text-white/60"><span class="h-2 w-2 rounded-full bg-brand"></span>Pendapatan minuman</p>
                                <p class="mt-1 text-lg font-semibold tabular-nums">{{ money($metrics['drinks']) }}</p>
                            </div>
                            <div>
                                <p class="flex items-center gap-2 text-white/60"><span class="h-2 w-2 rounded-full bg-[#f4c27a]"></span>Komisi makanan</p>
                                <p class="mt-1 text-lg font-semibold tabular-nums">{{ money($metrics['food_cafe']) }}</p>
                            </div>
                        </div>
                        <p class="mt-3 text-[12px] text-white/40">Omzet cafe = semua pendapatan − setoran makanan.</p>
                    </div>
                @else
                    <p class="mt-4 text-[13px] text-white/50">Setelah diskon pada periode ini</p>
                @endif
            </div>

            <div class="grid border-t border-white/10 lg:border-l lg:border-t-0">
                @if ($isCafe && $showFinance)
                    <div class="p-6 sm:p-8">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">Omzet bersih · {{ $metrics['ops_label'] }}</p>
                        <p class="mt-3 text-[2rem] font-semibold leading-none tracking-tight tabular-nums {{ $metrics['net'] < 0 ? 'text-[#ff8a8a]' : 'text-[#7ee2a8]' }}">{{ money($metrics['net']) }}</p>
                        @if ($margin !== null)
                            <span class="mt-3 inline-flex rounded-full px-2.5 py-1 text-[12px] font-semibold {{ $metrics['net'] < 0 ? 'bg-[#ff8a8a]/15 text-[#ff8a8a]' : 'bg-[#7ee2a8]/15 text-[#7ee2a8]' }}">Margin {{ $margin }}%</span>
                        @endif
                        <div class="group relative mt-3 inline-block sm:ml-2">
                            <button type="button" class="text-[12px] text-white/55 underline decoration-dotted underline-offset-4">Biaya tetap vs variabel</button>
                            <div class="invisible absolute left-0 top-full z-30 mt-2 w-80 max-w-[80vw] rounded-xl bg-white p-4 text-[12px] text-heading opacity-0 shadow-[0_18px_40px_-12px_rgba(0,0,0,.45)] transition group-focus-within:visible group-focus-within:opacity-100 group-hover:visible group-hover:opacity-100">
                                <div class="flex justify-between gap-3"><span>Biaya tetap</span><b class="tabular-nums">{{ money($metrics['ops_fixed']) }}</b></div>
                                <p class="mt-0.5 text-muted">Gaji, sewa, dan BOP rutin. Dihitung penuh sebulan walau bulan baru berjalan.</p>
                                <div class="mt-3 flex justify-between gap-3"><span>Biaya variabel</span><b class="tabular-nums">{{ money($metrics['ops_variable']) }}</b></div>
                                <p class="mt-0.5 text-muted">Ikut naik-turun penjualan, misalnya bahan baku dan packaging.</p>
                                @if ($bep && $bep['is_current'] && $bep['elapsed'] < $bep['days_in_month'])
                                    <p class="mt-3 rounded-lg bg-[#fef3c7] px-3 py-2 text-[#92400e]">Baru {{ $bep['elapsed'] }} dari {{ $bep['days_in_month'] }} hari: omzet baru sebagian, biaya tetap sudah penuh, jadi margin awal bulan terlihat lebih buruk. Pantau kartu BEP cup.</p>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 border-t border-white/10">
                    <div class="p-6 sm:px-8">
                        <p class="text-[13px] text-white/60">Total operasional</p>
                        <p class="mt-1 text-xl font-semibold tabular-nums">{{ money($metrics['operational']) }}</p>
                        <p class="mt-1 text-[12px] text-white/40">BOP + gaji + sewa · {{ $metrics['ops_label'] }}</p>
                        @if ($opsMonthly)
                            <p class="mt-1 text-[12px] text-white/40">Omzet cafe {{ $metrics['ops_label'] }} {{ money($metrics['ops_sales']) }}</p>
                        @endif
                    </div>
                    <a href="{{ route('bank.index') }}" class="border-l border-white/10 p-6 transition hover:bg-white/5 sm:px-8 lg:rounded-br-2xl">
                        <p class="text-[13px] text-white/60">Saldo rekening</p>
                        <p class="mt-1 text-xl font-semibold tabular-nums {{ $metrics['bank_balance'] < 0 ? 'text-[#ff8a8a]' : 'text-[#7ee2a8]' }}">{{ money($metrics['bank_balance']) }}</p>
                        <p class="mt-1 text-[12px] text-white/40">Saldo saat ini · lihat rekening</p>
                    </a>
                    </div>
                @elseif ($isCafe && $todayTarget)
                    @php $tt = $todayTarget; @endphp
                    <div class="p-6 sm:p-8">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">{{ $tt['from_bep'] ? 'Target BEP' : 'Target' }} hari ini · {{ $tt['target'] }} cup</p>
                        @if ($tt['reached'])
                            <p class="mt-3 text-[2rem] font-semibold leading-none tabular-nums text-[#7ee2a8]">Tercapai</p>
                        @else
                            <p class="mt-3 text-[2rem] font-semibold leading-none tabular-nums">{{ qty($tt['remaining']) }} <span class="text-[15px] font-medium text-white/60">cup lagi</span></p>
                        @endif
                        <div class="mt-4 h-2 overflow-hidden rounded-full bg-white/10">
                            <div class="h-full rounded-full {{ $tt['reached'] ? 'bg-[#7ee2a8]' : 'bg-brand' }}" style="width: {{ $tt['percent'] }}%"></div>
                        </div>
                        <p class="mt-3 text-[12px] text-white/50">Terjual {{ qty($tt['cups']) }} dari {{ qty($tt['target']) }} cup ({{ $tt['percent'] }}%)@if ($tt['per_hour']) · sekitar {{ $tt['per_hour'] }} cup/jam sampai {{ $tt['closing'] }}@endif</p>
                        <button type="button" class="mt-4 rounded-full bg-white/10 px-3.5 py-1.5 text-[12px] font-semibold text-white hover:bg-white/15" @click="$dispatch('open-target')">Lihat target</button>
                    </div>
                @elseif ($showFoodShare)
                    <div class="p-6 sm:p-8">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">Pendapatan cafe dari makanan</p>
                        <p class="mt-3 text-[2rem] font-semibold leading-none tracking-tight tabular-nums text-[#f4c27a]">{{ money($metrics['food_cafe']) }}</p>
                        <p class="mt-3 text-[12px] text-white/50">Komisi cafe</p>
                    </div>
                @else
                    <div class="p-6 sm:p-8">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">Makanan terjual</p>
                        <p class="mt-3 text-[2rem] font-semibold leading-none tabular-nums">{{ qty($foodCups) }}</p>
                        <p class="mt-3 text-[12px] text-white/50">Porsi pada periode ini</p>
                    </div>
                @endif
            </div>
        </div>
    </section>

    </div>

    @if ($todayTarget)
        @php $tt = $todayTarget; @endphp
        <div x-data="{ open: true }" x-show="open" x-cloak x-transition.opacity @open-target.window="open = true" @keydown.escape.window="open = false"
             class="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4" @click.self="open = false" role="dialog" aria-modal="true" aria-label="Target hari ini">
            <div class="w-full max-w-sm overflow-hidden rounded-3xl bg-white text-center shadow-2xl">
                <div class="bg-[#161414] px-6 pb-6 pt-7 text-white">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">{{ $tt['from_bep'] ? 'Target BEP hari ini' : 'Target hari ini' }}</p>
                    <p class="mt-1 text-[12px] text-white/50">{{ $tt['date_label'] }}</p>
                    @if ($tt['reached'])
                        <p class="mt-4 text-[2.6rem] font-bold leading-none text-[#7ee2a8]">Tercapai!</p>
                        <p class="mt-2 text-[13px] text-white/70">{{ qty($tt['cups']) }} cup terjual dari target {{ qty($tt['target']) }} cup.</p>
                    @else
                        <p class="mt-4 text-[3.4rem] font-bold leading-none tabular-nums">{{ qty($tt['remaining']) }}</p>
                        <p class="mt-1 text-[15px] font-medium text-white/80">cup lagi untuk capai target</p>
                    @endif
                </div>
                <div class="px-6 py-5">
                    <div class="flex justify-between text-[12px] text-muted">
                        <span>Terjual <b class="text-heading">{{ qty($tt['cups']) }}</b> cup</span>
                        <span>Target <b class="text-heading">{{ qty($tt['target']) }}</b> cup</span>
                    </div>
                    <div class="mt-2 h-3 overflow-hidden rounded-full bg-[#f3eee8]">
                        <div class="h-full rounded-full {{ $tt['reached'] ? 'bg-[#16a34a]' : 'bg-brand' }}" style="width: {{ $tt['percent'] }}%"></div>
                    </div>
                    @if ($tt['from_bep'])
                        <p class="mt-3 text-[12px] text-muted">Minimal {{ qty($tt['target']) }} cup per hari supaya cafe tidak rugi.</p>
                    @endif
                    @if (! $tt['reached'])
                        <p class="mt-4 rounded-xl bg-[#faf7f3] px-4 py-3 text-[13px] text-heading">
                            @if ($tt['per_hour'])
                                Sisa {{ str_replace('.', ',', (string) $tt['hours_left']) }} jam sampai tutup {{ $tt['closing'] }}, sekitar <b>{{ $tt['per_hour'] }} cup per jam</b>.
                            @else
                                Jam operasional hari ini sudah selesai.
                            @endif
                        </p>
                    @endif
                    <button type="button" class="mt-4 w-full rounded-2xl bg-brand py-3 text-[15px] font-bold text-white hover:bg-brand-dark" @click="open = false">{{ $tt['reached'] ? 'Mantap, lanjutkan!' : 'Siap, kejar target!' }}</button>
                </div>
            </div>
        </div>
    @endif

    @if ($bep)
        @include('dashboard.partials.bep')
    @endif

    {{-- Penjualan --}}
    <div id="penjualan" class="dash-section"><h2>Penjualan</h2></div>
    @if ($isCafe)
        <div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <div class="dash-card p-5">
                <div class="flex items-start justify-between gap-3">
                    <p class="dash-label">Order lunas</p>
                    <span class="dash-icon bg-[#eef2ff] text-[#4f46e5]"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 3h10a1 1 0 011 1v17l-3-2-3 2-3-2-3 2V4a1 1 0 011-1zm2 5h6m-6 4h6m-6 4h3"/></svg></span>
                </div>
                <p class="dash-value text-heading">{{ qty($metrics['orders']) }}</p>
                <p class="dash-hint">{{ $periodLabel }}</p>
            </div>
            <div class="dash-card p-5">
                <div class="flex items-start justify-between gap-3">
                    <p class="dash-label">Rata-rata per order</p>
                    <span class="dash-icon bg-[#fdf2f8] text-[#be185d]"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12V4a1 1 0 011-1h8l9 9-9 9-9-9zm5-4h.01"/></svg></span>
                </div>
                <p class="dash-value text-heading">{{ money($metrics['aov']) }}</p>
                <p class="dash-hint">Pendapatan kotor ÷ order</p>
            </div>
            @if ($showFinance)
            <div class="dash-card p-5">
                <div class="flex items-start justify-between gap-3">
                    <p class="dash-label">Target minuman</p>
                    <span class="dash-icon bg-brand-soft text-brand"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 8h12l-1.5 11a2 2 0 01-2 1.7H8.5a2 2 0 01-2-1.7L5 8zm12 2h1.5a2.5 2.5 0 010 5H16.5M8 4c0 1 1 1 1 2M12 4c0 1 1 1 1 2"/></svg></span>
                </div>
                <p class="dash-value {{ $metrics['drink_target_percent'] >= 100 ? 'text-[#166534]' : 'text-heading' }}">{{ $metrics['drink_target_percent'] }}%</p>
                @php $bepCups = $bep['bep_for_period'] ?? null; @endphp
                <div class="relative mt-2">
                    <div class="dash-meter">
                        <div class="h-full rounded-full {{ $metrics['drink_target_percent'] >= 100 ? 'bg-[#16a34a]' : 'bg-brand' }}" style="width: {{ min(100, (int) $metrics['drink_target_percent']) }}%"></div>
                    </div>
                    @if ($bepCups && $metrics['drink_target'] > 0)
                        <span class="absolute -top-1 h-3.5 w-0.5 rounded bg-heading" style="left: {{ min(100, $bepCups / $metrics['drink_target'] * 100) }}%" title="BEP {{ qty($bepCups) }} cup"></span>
                    @endif
                </div>
                <p class="dash-hint">{{ qty($metrics['drink_cups']) }}/{{ qty($metrics['drink_target']) }} cup @if ($bepCups)· <span class="font-semibold text-heading">▏BEP {{ qty($bepCups) }}</span>@endif</p>
            </div>
            @else
            <div class="dash-card p-5">
                <div class="flex items-start justify-between gap-3">
                    <p class="dash-label">Cup terjual</p>
                    <span class="dash-icon bg-brand-soft text-brand"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 8h12l-1.5 11a2 2 0 01-2 1.7H8.5a2 2 0 01-2-1.7L5 8zm12 2h1.5a2.5 2.5 0 010 5H16.5M8 4c0 1 1 1 1 2M12 4c0 1 1 1 1 2"/></svg></span>
                </div>
                <p class="dash-value text-heading">{{ qty($metrics['drink_cups']) }}</p>
                <p class="dash-hint">Minuman pada periode ini</p>
            </div>
            @endif
            <div class="dash-card p-5">
                <div class="flex items-start justify-between gap-3">
                    <p class="dash-label">{{ $showFinance ? 'Omzet cafe rata-rata/hari' : 'Pendapatan minuman rata-rata/hari' }}</p>
                    <span class="dash-icon bg-[#ecfdf5] text-[#047857]"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3M5 11h14M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg></span>
                </div>
                <p class="dash-value text-heading">{{ money($showFinance ? $metrics['avg_sales'] : $metrics['avg_drinks']) }}</p>
                <p class="dash-hint">{{ $metrics['avg_days'] }} hari · {{ \Illuminate\Support\Carbon::parse($metrics['avg_from'])->locale('id')->translatedFormat('d M') }}–{{ \Illuminate\Support\Carbon::parse($metrics['avg_to'])->locale('id')->translatedFormat('d M Y') }}</p>
            </div>
            <div class="dash-card p-5">
                <div class="flex items-start justify-between gap-3">
                    <p class="dash-label">Pendapatan kotor</p>
                    <span class="dash-icon bg-[#fff7ed] text-[#c2410c]"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 7a2 2 0 012-2h12v4M3 7v10a2 2 0 002 2h14a1 1 0 001-1V10a1 1 0 00-1-1H5a2 2 0 01-2-2zm14 7h.01"/></svg></span>
                </div>
                <p class="dash-value text-heading">{{ money($metrics['gross']) }}</p>
                <p class="dash-hint">Semua order lunas, termasuk makanan</p>
            </div>
        </div>
    @elseif ($showFoodShare)
        <div class="mb-5 grid gap-4 sm:grid-cols-3">
            <div class="dash-card p-5">
                <div class="flex items-start justify-between gap-3">
                    <p class="dash-label">Setoran makanan</p>
                    <span class="dash-icon bg-[#fff7ed] text-[#c2410c]"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 7a2 2 0 012-2h12v4M3 7v10a2 2 0 002 2h14a1 1 0 001-1V10a1 1 0 00-1-1H5a2 2 0 01-2-2zm14 7h.01"/></svg></span>
                </div>
                <p class="dash-value text-heading">{{ money($metrics['food_setoran']) }}</p>
                <p class="dash-hint">Sudah disetor {{ money($metrics['food_setoran_paid']) }}</p>
            </div>
            <div class="dash-card p-5">
                <div class="flex items-start justify-between gap-3">
                    <p class="dash-label">Sisa setoran</p>
                    <span class="dash-icon bg-brand-soft text-brand"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 3h10a1 1 0 011 1v17l-3-2-3 2-3-2-3 2V4a1 1 0 011-1zm2 5h6m-6 4h6m-6 4h3"/></svg></span>
                </div>
                <p class="dash-value {{ $metrics['food_setoran_remaining'] > 0 ? 'text-brand' : 'text-heading' }}">{{ money($metrics['food_setoran_remaining']) }}</p>
                <p class="dash-hint">Belum disetor pada periode ini</p>
            </div>
            <div class="dash-card p-5">
                <div class="flex items-start justify-between gap-3">
                    <p class="dash-label">Makanan terjual</p>
                    <span class="dash-icon bg-[#ecfdf5] text-[#047857]"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 8h12l-1.5 11a2 2 0 01-2 1.7H8.5a2 2 0 01-2-1.7L5 8zm12 2h1.5a2.5 2.5 0 010 5H16.5M8 4c0 1 1 1 1 2M12 4c0 1 1 1 1 2"/></svg></span>
                </div>
                <p class="dash-value text-heading">{{ qty($foodCups) }}</p>
                <p class="dash-hint">Porsi pada periode ini</p>
            </div>
        </div>
    @endif

    <div class="mb-5 grid gap-5 {{ $isCafe ? 'xl:grid-cols-2' : '' }}">
        <div class="dash-card flex flex-col p-6">
            <div class="dash-head">
                <div>
                    <h3 class="dash-title">Tren penjualan {{ $isCafe ? 'minuman' : 'makanan' }}</h3>
                    <p class="dash-sub">14 hari terakhir · total <b class="font-semibold text-heading">{{ money($charts['sales_trend']->sum('total')) }}</b></p>
                </div>
                <span class="dash-icon bg-brand-soft text-brand"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 17l6-6 4 4 8-8m0 0h-5m5 0v5"/></svg></span>
            </div>
            <div class="relative mt-5 min-h-64 flex-1"><canvas id="salesTrend" role="img" aria-label="Tren penjualan 14 hari terakhir"></canvas></div>
        </div>

        @if ($isCafe)
            @php $hours = $charts['arrival_hours']; @endphp
            <div class="dash-card p-6">
                <div class="dash-head">
                    <div>
                        <h3 class="dash-title">Jam kedatangan</h3>
                        <p class="dash-sub">Rata-rata order lunas per jam per hari · {{ $hours['days'] }} hari</p>
                    </div>
                    <span class="dash-icon bg-[#eef2ff] text-[#4f46e5]"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 7v5l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></span>
                </div>
                @if ($hours['peak'])
                    <div class="mt-4 grid grid-cols-2 gap-3">
                        <div class="rounded-xl bg-brand-soft px-3.5 py-2.5">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-brand">Paling ramai</p>
                            <p class="mt-0.5 text-[15px] font-bold tabular-nums text-heading">{{ $hours['peak']['label'] }}–{{ sprintf('%02d.00', $hours['peak']['hour'] + 1) }}</p>
                            <p class="text-[11px] text-[#8a8178]">{{ number_format($hours['peak']['avg'], 1, ',', '.') }} order/hari</p>
                        </div>
                        @if ($hours['quiet'])
                            <div class="rounded-xl bg-[#f3eee8] px-3.5 py-2.5">
                                <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[#8a8178]">Paling sepi</p>
                                <p class="mt-0.5 text-[15px] font-bold tabular-nums text-heading">{{ $hours['quiet']['label'] }}–{{ sprintf('%02d.00', $hours['quiet']['hour'] + 1) }}</p>
                                <p class="text-[11px] text-[#8a8178]">{{ number_format($hours['quiet']['avg'], 1, ',', '.') }} order/hari</p>
                            </div>
                        @endif
                    </div>
                    <div class="mt-4 h-44"><canvas id="arrivalHours" role="img" aria-label="Rata-rata order per jam"></canvas></div>
                @else
                    <p class="py-12 text-center text-sm text-muted">Belum ada order di periode ini.</p>
                @endif
            </div>
        @endif
    </div>

    @php $rows = $isCafe ? $charts['top_drinks'] : $charts['top_food']; $topTotal = max(0.01, (float) $rows->max('total')); @endphp
    <div class="dash-card mb-5 overflow-hidden" x-data="{ all: false }">
        <div class="dash-head px-6 pt-6">
            <div>
                <h3 class="dash-title">{{ $isCafe ? 'Minuman terlaris' : 'Makanan terlaris' }}</h3>
                <p class="dash-sub">{{ $rows->count() }} produk terjual {{ strtolower($periodLabel) }}. Omzet setelah diskon.@if ($showFoodShare) Profit = omzet − HPP.@endif</p>
            </div>
            <span class="dash-icon bg-[#fffbeb] text-[#b45309]"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3z"/></svg></span>
        </div>
        <div class="table-wrap mt-4">
            <table class="w-full text-[13px]">
                <thead class="sticky top-0 z-10 bg-[#faf7f3] text-[11px] uppercase tracking-[0.08em] text-[#8a8178]">
                    <tr>
                        <th class="w-12 px-6 py-2.5 text-left font-semibold">#</th>
                        <th class="py-2.5 text-left font-semibold">Produk</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Qty</th>
                        <th class="py-2.5 pl-3 text-right font-semibold {{ $showFoodShare ? '' : 'pr-6' }}">Omzet</th>
                        @if ($showFoodShare)
                            <th class="py-2.5 pl-3 text-right font-semibold">Profit</th>
                            <th class="py-2.5 pl-3 pr-6 text-right font-semibold">Margin</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $i => $row)
                        @php $rowMargin = (float) $row->total > 0 ? (float) $row->profit / (float) $row->total * 100 : 0; @endphp
                        <tr class="border-t border-[#f3eee8] transition hover:bg-[#fcfaf8]" @if ($i >= 10) x-show="all" x-cloak @endif>
                            <td class="px-6 py-3">
                                <span class="inline-flex h-6 min-w-6 items-center justify-center rounded-full text-[11px] font-bold tabular-nums {{ $i < 3 ? 'bg-heading text-white' : 'bg-[#f3eee8] text-[#8a8178]' }}">{{ $i + 1 }}</span>
                            </td>
                            <td class="py-3">
                                <p class="font-semibold text-heading">{{ $row->name }}</p>
                                <div class="dash-meter mt-1.5 max-w-[240px]">
                                    <div class="h-full rounded-full bg-brand" style="width: {{ (int) round((float) $row->total / $topTotal * 100) }}%"></div>
                                </div>
                            </td>
                            <td class="py-3 pl-3 text-right tabular-nums">{{ number_format((float) $row->qty) }}</td>
                            <td class="py-3 pl-3 text-right font-semibold tabular-nums text-heading {{ $showFoodShare ? '' : 'pr-6' }}">{{ money($row->total) }}</td>
                            @if ($showFoodShare)
                                <td class="py-3 pl-3 text-right tabular-nums {{ (float) $row->profit >= 0 ? 'text-[#166534]' : 'text-brand' }}">{{ money($row->profit) }}</td>
                                <td class="py-3 pl-3 pr-6 text-right">
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums {{ $rowMargin >= 50 ? 'bg-[#eaf6ee] text-[#166534]' : ($rowMargin >= 0 ? 'bg-[#f3eee8] text-[#5f574f]' : 'bg-brand-soft text-brand') }}">{{ number_format($rowMargin, 0, ',', '.') }}%</span>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $showFoodShare ? 6 : 4 }}" class="py-14 text-center text-sm text-muted">Belum ada penjualan di periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->count() > 10)
            <button type="button" class="w-full border-t border-[#f3eee8] py-3 text-[13px] font-semibold text-brand hover:bg-[#fcfaf8]" @click="all = !all" x-text="all ? 'Tampilkan 10 teratas' : 'Tampilkan semua {{ $rows->count() }} produk'"></button>
        @endif
    </div>

    {{-- Operasional & bagi hasil --}}
    @if ($isCafe && $showFinance)
        <div id="operasional" class="dash-section"><h2>Operasional &amp; bagi hasil</h2></div>
        <div class="mb-5 grid gap-5 xl:grid-cols-3">
            <div class="dash-card flex flex-col p-6 xl:col-span-2">
                <div class="dash-head">
                    <div>
                        <h3 class="dash-title">Operasional cafe</h3>
                        <p class="dash-sub">Rincian operasional {{ $metrics['ops_label'] }} per kategori, terbesar di atas.</p>
                    </div>
                    <span class="dash-icon bg-[#f3eee8] text-heading"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3l9 5-9 5-9-5 9-5zm-9 9l9 5 9-5M3 16l9 5 9-5"/></svg></span>
                </div>
                <div class="mb-5 mt-5 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    @forelse ($metrics['expense_groups'] as $group)
                        <div>
                            <div class="flex items-baseline justify-between gap-3 text-[13px]">
                                <p class="font-medium text-heading">{{ $group['label'] }}</p>
                                <p class="tabular-nums"><span class="mr-1.5 text-[11px] text-[#9b928a]">{{ $group['percent'] }}%</span><span class="font-semibold text-heading">{{ money($group['amount']) }}</span></p>
                            </div>
                            <div class="dash-meter mt-1.5">
                                <div class="h-full rounded-full bg-heading" style="width: {{ $group['percent'] }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="py-10 text-center text-sm text-muted sm:col-span-2">Belum ada biaya di periode ini.</p>
                    @endforelse
                </div>
                <div class="mt-auto grid gap-3 border-t border-[#f0ebe4] pt-4 text-[13px] sm:grid-cols-3">
                    <div><p class="dash-label">Biaya tetap</p><p class="mt-0.5 font-semibold tabular-nums text-heading">{{ money($metrics['ops_fixed']) }}</p></div>
                    <div><p class="dash-label">Biaya variabel</p><p class="mt-0.5 font-semibold tabular-nums text-heading">{{ money($metrics['ops_variable']) }}</p></div>
                    <div class="sm:text-right"><p class="dash-label">Total operasional</p><p class="mt-0.5 text-lg font-bold tabular-nums text-heading">{{ money($metrics['operational']) }}</p></div>
                </div>
            </div>

            <div class="dash-card p-6">
                <div class="dash-head">
                    <div>
                        <h3 class="dash-title">Bagi hasil</h3>
                        <p class="dash-sub">Dari omzet cafe − charge − BOP <b class="font-semibold text-heading">{{ money($metrics['share_base']) }}</b>.</p>
                    </div>
                    <a href="{{ route('reports.profit', ['period' => $period]) }}" class="shrink-0 rounded-full bg-brand-soft px-3 py-1 text-[12px] font-semibold text-brand hover:bg-[#f8d0d4]">Detail</a>
                </div>
                <div class="mt-4 space-y-2.5">
                    @forelse ($metrics['shares'] as $share)
                        <div class="flex items-center justify-between gap-4 rounded-xl bg-[#faf7f3] px-4 py-3">
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-heading text-[13px] font-bold text-white">{{ mb_strtoupper(mb_substr($share['name'], 0, 1)) }}</span>
                                <div class="min-w-0">
                                    <p class="truncate font-semibold text-heading">{{ $share['name'] }}</p>
                                    <p class="text-[11px] text-[#8a8178]">{{ number_format($share['percent'], 1, ',', '.') }}% · modal {{ money($share['capital']) }}</p>
                                </div>
                            </div>
                            <p class="shrink-0 whitespace-nowrap text-[14px] font-bold tabular-nums {{ $share['amount'] < 0 ? 'text-brand' : 'text-heading' }}">{{ money($share['amount']) }}</p>
                        </div>
                    @empty
                        <p class="py-10 text-center text-sm text-muted">Belum ada data investor.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif

    {{-- Pembayaran & pelanggan --}}
    @if ($isCafe)
        <div id="pembayaran" class="dash-section"><h2>Pembayaran &amp; pelanggan</h2></div>
        <div class="mb-5 grid gap-5 xl:grid-cols-2">
            <div class="dash-card p-6">
                <div class="dash-head">
                    <div>
                        <h3 class="dash-title">Pembayaran</h3>
                        <p class="dash-sub">{{ $periodLabel }}</p>
                    </div>
                    <span class="dash-icon bg-[#eef2ff] text-[#4f46e5]"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 7a2 2 0 012-2h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7zm0 3h18M7 15h3"/></svg></span>
                </div>
                @php $payTotal = max(0.01, $metrics['payment_total']); @endphp
                <p class="mt-4 text-[1.6rem] font-bold tracking-tight tabular-nums text-heading">{{ money($metrics['payment_total']) }}</p>
                <div class="mt-3 flex h-2.5 gap-0.5 overflow-hidden rounded-full bg-[#f3eee8]">
                    <div class="h-full rounded-full bg-heading" style="width: {{ (int) round($metrics['cash'] / $payTotal * 100) }}%"></div>
                    <div class="h-full rounded-full bg-brand" style="width: {{ (int) round($metrics['qris'] / $payTotal * 100) }}%"></div>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <div class="rounded-xl bg-[#faf7f3] px-4 py-3">
                        <p class="flex items-center gap-2 text-[12px] text-[#8a8178]"><span class="h-2 w-2 rounded-full bg-heading"></span>Cash · {{ (int) round($metrics['cash'] / $payTotal * 100) }}%</p>
                        <p class="mt-1 text-[17px] font-bold tabular-nums text-heading">{{ money($metrics['cash']) }}</p>
                    </div>
                    <div class="rounded-xl bg-[#faf7f3] px-4 py-3">
                        <p class="flex items-center gap-2 text-[12px] text-[#8a8178]"><span class="h-2 w-2 rounded-full bg-brand"></span>QRIS · {{ (int) round($metrics['qris'] / $payTotal * 100) }}%</p>
                        <p class="mt-1 text-[17px] font-bold tabular-nums text-heading">{{ money($metrics['qris']) }}</p>
                    </div>
                </div>
                @if (! $metrics['payments_match'])
                    <div class="mt-4 rounded-xl border border-[#f5d0a9] bg-[#fff7ed] px-4 py-3 text-[13px] text-[#9a3412]">
                        Perlu rekonsiliasi. Total pembayaran {{ money($metrics['payment_total']) }}, pendapatan kotor {{ money($metrics['gross']) }}, selisih {{ money($metrics['payment_gap']) }}.
                    </div>
                @endif
            </div>

            <div class="dash-card p-6">
                <div class="dash-head">
                    <div>
                        <h3 class="dash-title">Sumber kedatangan</h3>
                        <p class="dash-sub">Order lunas {{ strtolower($periodLabel) }}, terbanyak di atas.</p>
                    </div>
                    <span class="dash-icon bg-[#ecfdf5] text-[#047857]"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 21s-7-6.2-7-11a7 7 0 1114 0c0 4.8-7 11-7 11zm0-8a3 3 0 100-6 3 3 0 000 6z"/></svg></span>
                </div>
                <div class="mt-5 space-y-4">
                    @forelse ($charts['arrival_sources'] as $row)
                        <div>
                            <div class="flex items-baseline justify-between gap-4 text-[13px]">
                                <p class="font-medium text-heading">{{ $row['label'] }}</p>
                                <p class="font-medium tabular-nums text-[#5f574f]">{{ $row['qty'] }} order · {{ $row['percent'] }}%</p>
                            </div>
                            <div class="dash-meter mt-1.5">
                                <div class="h-full rounded-full bg-brand" style="width: {{ $row['percent'] }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="py-10 text-center text-sm text-muted">Belum ada data sumber kedatangan.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
<script>
    function dashboardFilter(initial = {}) {
        return {
            open: false,
            period: initial.period || 'day',
            date: initial.date,
            month: initial.month,
            year: initial.year,
            from: initial.from,
            to: initial.to,
            outlet_id: initial.outlet_id || '',
            options: [
                { value: 'day', label: 'Harian' },
                { value: 'month', label: 'Bulanan' },
                { value: 'year', label: 'Tahunan' },
                { value: 'range', label: 'Range tanggal' },
            ],
            get typeLabel() {
                return this.options.find((o) => o.value === this.period)?.label || 'Harian';
            },
        };
    }

    document.addEventListener('DOMContentLoaded', () => {
        const hoursEl = document.getElementById('arrivalHours');
        if (hoursEl && window.Chart) {
            const hours = @json($charts['arrival_hours']);
            const peak = hours.peak?.hour;
            const quiet = hours.quiet?.hour;
            new window.Chart(hoursEl, {
                type: 'bar',
                data: {
                    labels: hours.rows.map((row) => row.label),
                    datasets: [{
                        data: hours.rows.map((row) => row.avg),
                        backgroundColor: hours.rows.map((row) => row.hour === peak ? '#e8192c' : (row.hour === quiet ? '#cfc6bc' : '#f1a0a8')),
                        borderRadius: 4,
                        maxBarThickness: 36,
                    }],
                },
                options: {
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#161414',
                            padding: 12,
                            cornerRadius: 10,
                            displayColors: false,
                            callbacks: {
                                title: (items) => items[0].label + '–' + String(hours.rows[items[0].dataIndex].hour + 1).padStart(2, '0') + '.00',
                                label: (item) => item.parsed.y.toLocaleString('id-ID') + ' order/hari',
                            },
                        },
                    },
                    scales: {
                        x: { grid: { display: false }, border: { display: false }, ticks: { color: '#8a8580', font: { size: 11 } } },
                        y: { beginAtZero: true, border: { display: false }, grid: { color: 'rgba(0,0,0,.05)' }, ticks: { color: '#8a8580', font: { size: 11 }, maxTicksLimit: 5 } },
                    },
                },
            });
        }

        const el = document.getElementById('salesTrend');
        if (!el || !window.Chart) return;

        const rupiah = (v) => 'Rp ' + Math.round(v).toLocaleString('id-ID');
        const compact = (v) => v >= 1e6 ? (v / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt'
            : v >= 1e3 ? Math.round(v / 1e3) + ' rb' : String(v);
        const ctx = el.getContext('2d');
        const fill = ctx.createLinearGradient(0, 0, 0, el.parentElement.clientHeight || 288);
        fill.addColorStop(0, 'rgba(232,25,44,.16)');
        fill.addColorStop(1, 'rgba(232,25,44,0)');

        new window.Chart(el, {
            type: 'line',
            data: {
                labels: @json($charts['sales_trend']->pluck('d')->map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->locale('id')->translatedFormat('d M'))),
                datasets: [{
                    data: @json($charts['sales_trend']->pluck('total')->map(fn ($v) => (float) $v)),
                    backgroundColor: fill,
                    borderColor: '#e8192c',
                    fill: true,
                    tension: .35,
                    borderWidth: 2,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#e8192c',
                    pointBorderWidth: 2,
                    pointRadius: 3,
                    pointHoverRadius: 6,
                }],
            },
            options: {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#161414',
                        padding: 12,
                        cornerRadius: 10,
                        displayColors: false,
                        titleFont: { weight: '500' },
                        bodyFont: { size: 14, weight: '600' },
                        callbacks: { label: (item) => rupiah(item.parsed.y) },
                    },
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false }, ticks: { color: '#8a8580', font: { size: 11 } } },
                    y: {
                        beginAtZero: true,
                        border: { display: false },
                        grid: { color: 'rgba(0,0,0,.05)' },
                        ticks: { color: '#8a8580', font: { size: 11 }, maxTicksLimit: 5, callback: (v) => compact(v) },
                    },
                },
            },
        });
    });
</script>
@endpush
