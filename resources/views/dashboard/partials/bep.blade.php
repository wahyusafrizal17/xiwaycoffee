@php
    $b = $bep['bep'];
    $avg = $bep['averages'];
    $m = $bep['month'];
    $cf = $bep['cashflow'];
    $num = fn ($v, $d = 1) => number_format((float) $v, $d, ',', '.');
    $card = 'dash-card p-6';
    $statusStyle = [
        'green' => ['bar' => 'bg-[#16a34a]', 'box' => 'bg-[#eaf6ee] text-[#166534]'],
        'yellow' => ['bar' => 'bg-[#d97706]', 'box' => 'bg-[#fef3c7] text-[#92400e]'],
        'red' => ['bar' => 'bg-brand', 'box' => 'bg-brand-soft text-brand'],
    ];
    $steps = [
        ['label' => 'Saldo rekening', 'from' => 0, 'to' => $cf['balance'], 'value' => $cf['balance'], 'kind' => 'total'],
        ['label' => 'Setoran makanan belum disetor', 'from' => $cf['balance'] - $cf['setoran_outstanding'], 'to' => $cf['balance'], 'value' => -$cf['setoran_outstanding'], 'kind' => 'minus'],
        ['label' => 'Saldo milik cafe', 'from' => 0, 'to' => $cf['own'], 'value' => $cf['own'], 'kind' => 'total'],
        ['label' => 'Sisa operasional belum dibayar', 'from' => $cf['own'] - $cf['unpaid'], 'to' => $cf['own'], 'value' => -$cf['unpaid'], 'kind' => 'minus'],
        ['label' => 'Saldo aman', 'from' => 0, 'to' => $cf['safe'], 'value' => $cf['safe'], 'kind' => $cf['safe'] < 0 ? 'bad' : 'good'],
    ];
@endphp

<section class="mb-5">
    <div id="bep" class="dash-section"><h2>Analisa BEP (Break Even Point)</h2></div>
    <p class="-mt-1 mb-4 text-[12px] text-[#8a8178]">
            Progres BEP untuk {{ $bep['month_label'] }}.
            @if ($avg['since'])
                Rata-rata dari semua data sejak {{ \Illuminate\Support\Carbon::parse($avg['since'])->locale('id')->translatedFormat('d M Y') }}.
            @endif
    </p>

    <div class="grid gap-5 xl:grid-cols-2">
        {{-- BEP cup --}}
        <div class="{{ $card }} flex flex-col">
            <div class="dash-head">
                <div>
                    <h3 class="dash-title">BEP cup</h3>
                    <p class="dash-sub">Hari ke-{{ $bep['elapsed'] }} dari {{ $bep['days_in_month'] }} · {{ $bep['month_label'] }}</p>
                </div>
            </div>

            @if (! $b['reachable'])
                <div class="mt-4 rounded-xl bg-brand-soft px-4 py-3 text-[13px] font-medium text-brand">
                    Harga jual di bawah HPP, BEP tidak bisa tercapai. Harga rata-rata {{ money($avg['price_per_cup']) }}/cup, HPP {{ money($avg['hpp_per_cup']) }}/cup.
                </div>
            @else
                @php $style = $statusStyle[$b['status']]; @endphp
                <div class="mt-4 flex flex-wrap items-end justify-between gap-3">
                    <p class="text-[2.4rem] font-bold leading-none tracking-tight tabular-nums text-heading">
                        {{ qty($b['month']) }} <span class="text-[15px] font-semibold text-muted">cup/bulan</span>
                    </p>
                    <p class="text-right text-[13px] text-muted">≈ <b class="text-heading">{{ $num($b['day']) }}</b> cup/hari<br>BEP omzet {{ money($b['omzet']) }}</p>
                </div>

                <div class="relative mt-6">
                    <div class="h-3 overflow-hidden rounded-full bg-[#f3eee8]">
                        <div class="h-full rounded-full {{ $style['bar'] }}" style="width: {{ $b['progress'] }}%"></div>
                    </div>
                    @if ($bep['is_current'] && $b['status'] !== 'green')
                        <div class="absolute -top-1.5 h-6 w-0.5 rounded bg-heading" style="left: {{ $b['expected_percent'] }}%" title="Seharusnya hari ini"></div>
                        <p class="absolute top-6 whitespace-nowrap text-[11px] text-heading {{ $b['expected_percent'] > 60 ? '-translate-x-full' : '' }}" style="left: {{ $b['expected_percent'] }}%">seharusnya hari ini {{ qty($b['expected']) }}</p>
                    @endif
                </div>
                <div class="mt-9 flex justify-between text-[12px] tabular-nums text-muted">
                    <span><b class="text-heading">{{ qty($m['cups']) }}</b> cup terjual</span>
                    <span>BEP {{ qty($b['month']) }} cup</span>
                </div>

                <div class="mt-4 rounded-xl px-4 py-3 text-[13px] font-semibold {{ $style['box'] }}">
                    @if ($b['status'] === 'green')
                        Sudah BEP, untung {{ money($b['profit']) }}
                    @elseif ($b['status'] === 'yellow')
                        On track, kurang {{ qty($b['remaining_cups']) }} cup
                    @elseif ($b['needed_per_day'] !== null)
                        Di bawah BEP, perlu rata-rata {{ $num($b['needed_per_day']) }} cup/hari di sisa {{ $b['remaining_days'] }} hari
                    @else
                        Di bawah BEP, kurang {{ qty($b['remaining_cups']) }} cup di bulan ini
                    @endif
                </div>

                <div class="mt-4 grid grid-cols-3 gap-3 text-[12px]">
                    <div class="rounded-xl bg-[#faf7f3] p-3">
                        <p class="text-muted">Sisa cup dibutuhkan</p>
                        <p class="mt-1 text-[17px] font-bold tabular-nums text-heading">{{ qty($b['remaining_cups']) }}</p>
                    </div>
                    <div class="rounded-xl bg-[#faf7f3] p-3">
                        <p class="text-muted">Perlu per hari</p>
                        <p class="mt-1 text-[17px] font-bold tabular-nums text-heading">{{ $b['needed_per_day'] === null ? '—' : $num($b['needed_per_day']) }}</p>
                    </div>
                    <div class="rounded-xl bg-[#faf7f3] p-3">
                        <p class="text-muted">Rata-rata sekarang</p>
                        <p class="mt-1 text-[17px] font-bold tabular-nums text-heading">{{ $num($m['pace_day']) }}<span class="text-[11px] font-medium text-muted">/hari</span></p>
                    </div>
                </div>

                <p class="mt-auto pt-4 text-[11px] leading-relaxed text-muted">
                    (Biaya tetap {{ money($bep['fixed']['total']) }} − komisi makanan rata-rata {{ money($avg['commission_month']) }}) ÷ margin kontribusi {{ money($b['margin']) }}/cup.
                    Per hari dibagi {{ $bep['operating_days'] }} hari operasional.
                </p>
            @endif
        </div>

        {{-- Alur saldo rekening --}}
        <div class="{{ $card }} flex flex-col">
            <div class="dash-head">
                <div>
                    <h3 class="dash-title">Alur saldo rekening</h3>
                    <p class="dash-sub">Saldo saat ini setelah kewajiban {{ $cf['month_label'] }}</p>
                </div>
                <a href="{{ route('reports.setoran') }}" class="shrink-0 rounded-full bg-brand-soft px-3 py-1 text-[12px] font-semibold text-brand hover:bg-[#f8d0d4]">Catat setoran</a>
            </div>
            <div class="mt-4 h-52"><canvas id="bepWaterfall" role="img" aria-label="Alur saldo rekening"></canvas></div>

            @if ($cf['safe'] < 0)
                <div class="mt-3 rounded-xl bg-brand-soft px-4 py-3 text-[13px] font-semibold text-brand">
                    Saldo tidak cukup untuk menutup kewajiban bulan ini (kurang {{ money(-$cf['safe']) }}).
                </div>
            @else
                <div class="mt-3 rounded-xl bg-[#eaf6ee] px-4 py-3 text-[13px] font-semibold text-[#166534]">
                    Saldo aman {{ money($cf['safe']) }} bebas dipakai.
                </div>
            @endif

            <div class="mt-auto space-y-2 pt-4 text-[12px]">
                <p class="text-muted">Setoran makanan sudah disetor {{ money($cf['setoran_settled']) }} dari {{ money($cf['setoran_accrued']) }}.</p>
                @if ($cf['unpaid_rows'])
                    <details class="group rounded-xl bg-[#faf7f3] px-4 py-2.5">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-semibold text-heading">
                            <span>Rincian sisa operasional · {{ count($cf['unpaid_rows']) }} kategori</span>
                            <span class="tabular-nums">{{ money($cf['unpaid']) }} <span class="ml-1 inline-block transition group-open:rotate-180">▾</span></span>
                        </summary>
                        <div class="mt-2 space-y-1.5 border-t border-[#ece5dd] pt-2">
                            @foreach ($cf['unpaid_rows'] as $row)
                                <div class="flex justify-between gap-3 tabular-nums">
                                    <span class="text-heading">{{ $row['label'] }} <span class="text-muted">· dibayar {{ money($row['paid']) }} dari {{ money($row['budget']) }}</span></span>
                                    <span class="font-semibold text-heading">{{ money($row['unpaid']) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @else
                    <p class="text-muted">Semua biaya tetap {{ $cf['month_label'] }} sudah dibayar.</p>
                @endif
            </div>
        </div>

        {{-- Rata-rata per bulan --}}
        <div class="{{ $card }} flex flex-col">
            <div class="dash-head">
                <div>
                    <h3 class="dash-title">Rata-rata per bulan</h3>
                    <p class="dash-sub">Dari {{ $avg['days'] }} hari data sejak buka</p>
                </div>
            </div>
            @if ($avg['estimate'])
                <p class="mt-2 text-[12px] text-[#92400e]">Data baru {{ $avg['days'] }} hari, rata-rata masih berupa estimasi.</p>
            @endif
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                @foreach ([
                    ['Omzet cafe/bulan', money($avg['omzet_month'])],
                    ['Cup/bulan', $num($avg['cups_month'])],
                    ['Cup/hari', $num($avg['cups_day'])],
                    ['Harga jual/cup', money($avg['price_per_cup'])],
                    ['HPP/cup', money($avg['hpp_per_cup'])],
                    ['Margin kontribusi/cup', money($avg['margin_per_cup'])],
                ] as [$label, $value])
                    <div class="rounded-xl bg-[#faf7f3] p-3">
                        <p class="text-[11px] text-muted">{{ $label }}</p>
                        <p class="mt-1 text-[16px] font-bold tabular-nums {{ $label === 'Margin kontribusi/cup' ? ($avg['margin_per_cup'] > 0 ? 'text-[#166534]' : 'text-brand') : 'text-heading' }}">{{ $value }}</p>
                    </div>
                @endforeach
            </div>
            @if ($m['projected'])
                <div class="mt-4 rounded-xl border border-dashed border-[#e6dfd7] px-4 py-3 text-[13px]">
                    <span class="rounded-full bg-[#f3eee8] px-2 py-0.5 text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">proyeksi</span>
                    <span class="ml-1 text-heading">Akhir {{ $bep['month_label'] }}: omzet cafe <b class="tabular-nums">{{ money($m['projected_omzet']) }}</b> · <b class="tabular-nums">{{ qty($m['projected_cups']) }}</b> cup</span>
                    <p class="mt-1 text-[11px] text-muted">Dari {{ money($m['omzet']) }} dan {{ qty($m['cups']) }} cup dalam {{ $bep['elapsed'] }} hari pertama.</p>
                </div>
            @endif
            <p class="mt-auto pt-4 text-[11px] text-muted">HPP dari cost resep produk × cup terjual, bukan dari belanja bahan baku.</p>
        </div>

        {{-- Saran --}}
        <div class="{{ $card }} flex flex-col">
            <div class="dash-head">
                <div>
                    <h3 class="dash-title">Saran</h3>
                    <p class="dash-sub">Dihitung otomatis dari angka di atas</p>
                </div>
            </div>
            <ol class="mt-4 space-y-3 text-[13px] leading-relaxed text-heading">
                @forelse ($bep['suggestions'] as $i => $tip)
                    <li class="flex gap-3">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-soft text-[11px] font-bold text-brand">{{ $i + 1 }}</span>
                        <span>{{ $tip }}</span>
                    </li>
                @empty
                    <li class="text-muted">Belum cukup data untuk saran.</li>
                @endforelse
            </ol>
        </div>

        {{-- Simulasi --}}
        <div class="{{ $card }} xl:col-span-2" x-data="bepSimulator(@js($bep['simulator']))">
            <div class="dash-head">
                <div>
                    <h3 class="dash-title">Simulasi BEP</h3>
                    <p class="dash-sub">Geser untuk melihat pengaruh harga, HPP, dan biaya tetap terhadap BEP</p>
                </div>
                <button type="button" class="shrink-0 rounded-full bg-[#f3eee8] px-3 py-1 text-[12px] font-semibold text-heading hover:bg-[#ebe4dc]" @click="reset()">Reset</button>
            </div>
            <div class="mt-5 grid gap-6 lg:grid-cols-[1.6fr_1fr]">
                <div>
                    <div class="grid gap-5 text-[12px] sm:grid-cols-3">
                        <label class="block">
                            <span class="flex justify-between gap-2"><span class="text-muted">Harga jual/cup</span><span class="font-semibold tabular-nums text-heading" x-text="signed(price)"></span></span>
                            <input type="range" min="-5000" max="5000" step="500" x-model.number="price" class="mt-2 w-full accent-[#E31B23]">
                        </label>
                        <label class="block">
                            <span class="flex justify-between gap-2"><span class="text-muted">HPP/cup</span><span class="font-semibold tabular-nums text-heading" x-text="signed(hpp)"></span></span>
                            <input type="range" min="-3000" max="3000" step="250" x-model.number="hpp" class="mt-2 w-full accent-[#E31B23]">
                        </label>
                        <label class="block">
                            <span class="flex justify-between gap-2"><span class="text-muted">Biaya tetap/bulan</span><span class="font-semibold tabular-nums text-heading" x-text="signed(fixed)"></span></span>
                            <input type="range" min="-5000000" max="5000000" step="100000" x-model.number="fixed" class="mt-2 w-full accent-[#E31B23]">
                        </label>
                    </div>
                    <div x-show="base.employees.length" class="mt-5">
                        <p class="mb-2 text-[12px] text-muted">Kurangi karyawan</p>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="(person, index) in base.employees" :key="index">
                                <button type="button" class="rounded-full border px-2.5 py-1 text-[11px] font-medium transition" :class="removed.includes(index) ? 'border-brand bg-brand-soft text-brand' : 'border-[#e6dfd7] text-heading'" @click="toggle(index)" x-text="'− ' + person.name + ' (' + rupiah(person.salary) + ')'"></button>
                            </template>
                        </div>
                    </div>
                </div>
                <div>
                    <div class="grid grid-cols-2 gap-3 text-[12px]">
                        <div class="rounded-xl bg-[#faf7f3] p-4">
                            <p class="text-muted">BEP sekarang</p>
                            <p class="mt-1 text-[17px] font-bold tabular-nums text-heading" x-text="label(bep(0, 0, 0))"></p>
                        </div>
                        <div class="rounded-xl p-4" :class="better() ? 'bg-[#eaf6ee]' : 'bg-[#faf7f3]'">
                            <p class="text-muted">Setelah simulasi</p>
                            <p class="mt-1 text-[17px] font-bold tabular-nums" :class="better() ? 'text-[#166534]' : 'text-heading'" x-text="label(bep(price, hpp, fixedDelta()))"></p>
                        </div>
                    </div>
                    <p class="mt-3 text-[11px] text-muted" x-text="detail()"></p>
                </div>
            </div>
        </div>
    </div>
</section>

@push('scripts')
<script>
    function bepSimulator(base) {
        const rupiah = (v) => 'Rp ' + Math.round(v).toLocaleString('id-ID');

        return {
            base,
            price: 0,
            hpp: 0,
            fixed: 0,
            removed: [],
            rupiah,
            signed(v) {
                return v === 0 ? 'tetap' : (v > 0 ? '+' : '−') + rupiah(Math.abs(v));
            },
            toggle(index) {
                this.removed = this.removed.includes(index) ? this.removed.filter((i) => i !== index) : [...this.removed, index];
            },
            fixedDelta() {
                return this.fixed - this.removed.reduce((sum, i) => sum + base.employees[i].salary, 0);
            },
            bep(priceDelta, hppDelta, fixedDelta) {
                const margin = (base.price + priceDelta) - (base.hpp + hppDelta);
                if (margin <= 0) return null;
                const month = Math.ceil(Math.max(0, base.fixed + fixedDelta - base.commission) / margin);
                return { month, day: month / base.operating_days, margin };
            },
            label(result) {
                if (!result) return 'Tidak tercapai';
                return result.month.toLocaleString('id-ID') + ' cup (' + result.day.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '/hari)';
            },
            better() {
                const now = this.bep(0, 0, 0);
                const sim = this.bep(this.price, this.hpp, this.fixedDelta());
                return !!sim && (!now || sim.month < now.month);
            },
            detail() {
                const now = this.bep(0, 0, 0);
                const sim = this.bep(this.price, this.hpp, this.fixedDelta());
                if (!sim) return 'Harga jual di bawah HPP, BEP tidak bisa tercapai.';
                const parts = ['Margin ' + rupiah(sim.margin) + '/cup', 'biaya tetap ' + rupiah(base.fixed + this.fixedDelta())];
                if (now && sim.month !== now.month) {
                    const diff = sim.month - now.month;
                    parts.push((diff < 0 ? 'turun ' : 'naik ') + Math.abs(diff).toLocaleString('id-ID') + ' cup/bulan');
                }
                return parts.join(' · ') + '.';
            },
            reset() {
                this.price = 0;
                this.hpp = 0;
                this.fixed = 0;
                this.removed = [];
            },
        };
    }

    document.addEventListener('DOMContentLoaded', () => {
        const el = document.getElementById('bepWaterfall');
        if (!el || !window.Chart) return;

        const steps = @json($steps);
        const rupiah = (v) => (v < 0 ? '−' : '') + 'Rp ' + Math.round(Math.abs(v)).toLocaleString('id-ID');
        const colors = { total: '#161414', minus: '#f19aa1', good: '#16a34a', bad: '#E31B23' };
        const valueLabels = {
            id: 'valueLabels',
            afterDatasetsDraw(chart) {
                const { ctx, chartArea } = chart;
                ctx.save();
                ctx.font = '600 12px "Fira Sans", sans-serif';
                ctx.textAlign = 'right';
                ctx.textBaseline = 'middle';
                chart.getDatasetMeta(0).data.forEach((bar, i) => {
                    ctx.fillStyle = steps[i].kind === 'bad' ? '#E31B23' : '#171717';
                    ctx.fillText(rupiah(steps[i].value), chart.width - 4, bar.y);
                });
                ctx.restore();
            },
        };

        new window.Chart(el, {
            type: 'bar',
            data: {
                labels: steps.map((s) => s.label),
                datasets: [{
                    data: steps.map((s) => [Math.min(s.from, s.to), Math.max(s.from, s.to)]),
                    backgroundColor: steps.map((s) => colors[s.kind]),
                    borderRadius: 4,
                    borderSkipped: false,
                    barPercentage: 0.7,
                }],
            },
            options: {
                indexAxis: 'y',
                maintainAspectRatio: false,
                layout: { padding: { right: 112 } },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#161414',
                        padding: 10,
                        cornerRadius: 10,
                        displayColors: false,
                        callbacks: { label: (item) => rupiah(steps[item.dataIndex].value) },
                    },
                },
                scales: {
                    x: { grid: { color: 'rgba(0,0,0,.05)' }, border: { display: false }, ticks: { color: '#8a8580', font: { size: 10 }, maxTicksLimit: 5, callback: (v) => Math.abs(v) >= 1e6 ? (v / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt' : Math.round(v / 1e3) + ' rb' } },
                    y: { grid: { display: false }, border: { display: false }, ticks: { color: '#171717', font: { size: 11 } } },
                },
            },
            plugins: [valueLabels],
        });
    });
</script>
@endpush
