@extends('layouts.app')
@section('title', 'Setoran makanan')
@section('breadcrumb', 'Reports')
@section('content')
    @php
        $period = $period ?? ($filters['period'] ?? 'day');
        $range = $range ?? ['label' => '', 'from' => $filters['from'] ?? '', 'to' => $filters['to'] ?? ''];
        $columnFilters = collect($filters)->only(['outlet_id'])->filter(fn ($value) => filled($value));
        $formError = $errors->any();
        $formOpen = $formError || request()->boolean('open');
        $previewOutlet = filled($filters['outlet_id'] ?? null) ? '&outlet_id='.urlencode((string) $filters['outlet_id']) : '';
    @endphp

    <div x-data="{ formOpen: {{ $formOpen ? 'true' : 'false' }} }" @keydown.escape.window="formOpen = false">
        <div class="no-print">
            @include('reports._period_bar', [
                'action' => route('reports.setoran'),
                'columnFilters' => $columnFilters,
            ])
        </div>

        <div class="no-print mb-5 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="stat-card">
                <div>
                    <p class="stat-kicker">Penjualan makanan</p>
                    <p class="stat-value">{{ money($sales) }}</p>
                    <p class="stat-hint">{{ $range['label'] }}</p>
                </div>
            </div>
            <div class="stat-card">
                <div>
                    <p class="stat-kicker">Bagian cafe</p>
                    <p class="stat-value">{{ money($commission) }}</p>
                    <p class="stat-hint">{{ (int) config('pos.food_cafe_percent', 10) }}% dari penjualan</p>
                </div>
            </div>
            <div class="stat-card">
                <div>
                    <p class="stat-kicker">Setoran periode</p>
                    <p class="stat-value">{{ money($setoran) }}</p>
                    <p class="stat-hint">
                        @if ($periodPaid > 0)
                            Dicicil {{ money($periodPaid) }} · sisa {{ money($periodRemaining) }}
                        @else
                            Penjualan − komisi
                        @endif
                    </p>
                </div>
            </div>
            <div class="stat-card">
                <div class="w-full">
                    <p class="stat-kicker">Total belum disetor</p>
                    @php
                        // Bertanda: minus berarti kelebihan setor yang mengurangi tagihan.
                        $periodGap = round($setoran - $periodPaid, 2);
                        $dueTotal = round($periodGap + $carry['total'], 2);
                        $signed = fn ($v) => ($v < 0 ? '−' : '').money(abs($v));
                    @endphp
                    <p class="stat-value {{ $dueTotal > 0 ? 'text-[#c2410c]' : ($dueTotal < 0 ? 'text-[#166534]' : '') }}">{{ $signed($dueTotal) }}</p>
                    <div class="mt-2 space-y-0.5 text-[12px] text-muted">
                        <div class="flex justify-between gap-3"><span>Setoran {{ $range['label'] }}</span><span class="tabular-nums text-heading">{{ money($setoran) }}</span></div>
                        <div class="flex justify-between gap-3"><span>Sudah disetor</span><span class="tabular-nums text-heading">−{{ money($periodPaid) }}</span></div>
                        <div class="flex justify-between gap-3 font-semibold"><span>Sisa {{ $range['label'] }}</span><span class="tabular-nums text-heading">{{ $signed($periodGap) }}</span></div>
                        @foreach ($carry['months'] as $m)
                            <div class="flex justify-between gap-3">
                                <span>{{ $m['gap'] < 0 ? 'Kelebihan setor' : 'Sisa setoran' }} {{ $m['label'] }}</span>
                                <span class="tabular-nums {{ $m['gap'] < 0 ? 'text-[#166534]' : 'text-heading' }}">{{ $m['gap'] < 0 ? '−' : '+' }}{{ money(abs($m['gap'])) }}</span>
                            </div>
                        @endforeach
                        <div class="flex justify-between gap-3 border-t border-[#ece5dd] pt-0.5 font-semibold">
                            <span>{{ $dueTotal < 0 ? 'Kelebihan setor' : 'Total belum disetor' }}</span>
                            <span class="tabular-nums {{ $dueTotal > 0 ? 'text-[#c2410c]' : 'text-heading' }}">{{ $signed($dueTotal) }}</span>
                        </div>
                    </div>
                    @if (abs(round($dueTotal - ($accrued - $settled), 2)) >= 1)
                        <p class="stat-hint">Sampai akhir {{ $range['label'] }}. Semua periode: {{ $signed(round($accrued - $settled, 2)) }}.</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="mb-5 card overflow-hidden">
            <div class="card-header">
                <div>
                    <h5 class="card-header-title">Rincian setoran</h5>
                    <p class="card-header-subtitle">Makanan milik mitra, {{ $range['label'] }}.</p>
                </div>
                <div class="card-header-actions no-print">
                    <button type="button" class="btn-pdf" onclick="window.print()">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 9V3h12v6M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v7H6v-7z"/></svg>
                        Cetak setoran
                    </button>
                    @if (auth()->user()->hasPermission('reports.view'))
                        <button type="button" class="btn-add" @click="formOpen = true" @if ($periodPayable <= 0) disabled @endif>
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12h14"/></svg>
                            Catat setoran
                        </button>
                    @endif
                </div>
            </div>
            <div class="table-wrap">
                <table class="list-table">
                    <thead>
                        <tr>
                            <th>Menu</th>
                            <th>Qty</th>
                            <th>Penjualan</th>
                            <th>Bagian cafe</th>
                            <th>Setoran</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td>{{ $row->name }}</td>
                                <td>{{ rtrim(rtrim(number_format((float) $row->qty, 3, ',', '.'), '0'), ',') }}</td>
                                <td>{{ money($row->sales) }}</td>
                                <td>{{ money($row->commission) }}</td>
                                <td>{{ money($row->setoran) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-16 text-center text-sm text-slate-400">Belum ada penjualan makanan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="setor-print-foot">
                        <tr>
                            <td class="font-semibold">Total</td>
                            <td class="font-semibold">{{ rtrim(rtrim(number_format((float) $rows->sum('qty'), 3, ',', '.'), '0'), ',') }}</td>
                            <td class="font-semibold">{{ money($sales) }}</td>
                            <td class="font-semibold">{{ money($commission) }}</td>
                            <td class="font-semibold">{{ money($setoran) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="no-print card overflow-hidden">
            <div class="card-header">
                <div>
                    <h5 class="card-header-title">Riwayat setoran</h5>
                    <p class="card-header-subtitle">{{ $range['label'] }} · setoran untuk periode ini atau yang disetor di periode ini. Bukan BOP.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="list-table">
                    <thead>
                        <tr>
                            <th>Tanggal setor</th>
                            <th>Periode</th>
                            <th class="text-right">Nominal</th>
                            <th>Kepada</th>
                            <th>Keterangan</th>
                            <th>Oleh</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($settlements as $settlement)
                            <tr>
                                <td class="whitespace-nowrap text-[13px] text-muted">{{ $settlement->settled_on?->format('d M Y') }}</td>
                                <td class="whitespace-nowrap text-[13px] text-muted">
                                    @if ($settlement->period_from && $settlement->period_to)
                                        {{ $settlement->period_from->format('d M Y') }} – {{ $settlement->period_to->format('d M Y') }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-right font-medium tabular-nums">{{ money($settlement->amount) }}</td>
                                <td class="text-[13px]">{{ $settlement->recipient ?: '—' }}</td>
                                <td class="max-w-[280px] truncate text-[13px] text-muted">{{ $settlement->notes ?: '—' }}</td>
                                <td class="text-[13px]">{{ $settlement->user?->name ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-16 text-center text-sm text-slate-400">Belum ada setoran pada {{ $range['label'] }}.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($settlements->isNotEmpty())
                        <tfoot>
                            <tr>
                                <td colspan="2" class="font-semibold">Total {{ $settlements->count() }} setoran</td>
                                <td class="text-right font-semibold tabular-nums">{{ money($settlements->sum('amount')) }}</td>
                                <td colspan="3"></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        @if (auth()->user()->hasPermission('reports.view'))
        <div class="no-print fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" x-show="formOpen" x-cloak @click.self="formOpen = false">
            <div class="crud-modal" @click.stop>
                <form class="flex min-h-0 flex-1 flex-col" method="POST" action="{{ route('reports.setoran.store') }}">
                    @csrf
                    <div class="crud-modal-body">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="font-serif text-lg font-semibold text-heading">Catat setoran</h3>
                                <p class="mt-1 text-[13px] text-muted">Nominal periode boleh dicicil. Sisa tetap tercatat.</p>
                            </div>
                            <button type="button" class="modal-close" @click="formOpen = false">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 6l12 12M18 6L6 18"/></svg>
                            </button>
                        </div>

                        <div
                            class="mt-5 grid gap-4"
                            x-data="{
                                paid: {{ (float) old('amount', $periodPayable) }},
                                cap: {{ (float) $periodPayable }},
                                parse(value) { return Number(String(value ?? '').replace(/[^\d]/g, '')) || 0 },
                                format(value) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(this.parse(value)) },
                                onPaid(event) {
                                    let next = this.parse(event.target.value)
                                    if (this.cap > 0 && next > this.cap) next = this.cap
                                    this.paid = next
                                    event.target.value = this.format(next)
                                },
                            }"
                        >
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="label">Dari tanggal</label>
                                    <input class="input" type="date" name="from" required value="{{ old('from', $filters['from'] ?? '') }}" onchange="if (this.value && this.form.to.value) location.href='{{ route('reports.setoran') }}?open=1&from='+encodeURIComponent(this.value)+'&to='+encodeURIComponent(this.form.to.value)+'{{ $previewOutlet }}'">
                                    @error('from')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="label">Sampai tanggal</label>
                                    <input class="input" type="date" name="to" required value="{{ old('to', $filters['to'] ?? '') }}" onchange="if (this.form.from.value && this.value) location.href='{{ route('reports.setoran') }}?open=1&from='+encodeURIComponent(this.form.from.value)+'&to='+encodeURIComponent(this.value)+'{{ $previewOutlet }}'">
                                    @error('to')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                            </div>
                            <div>
                                <label class="label">Tanggal setor</label>
                                <input class="input" type="date" name="settled_on" required value="{{ old('settled_on', now()->toDateString()) }}">
                                @error('settled_on')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="label">Nominal periode</label>
                                <input class="input bg-[#fafafa]" type="text" value="{{ money($setoran) }}" readonly>
                                <p class="mt-1 text-[12px] text-muted">
                                    {{ 100 - (int) config('pos.food_cafe_percent', 10) }}% penjualan makanan pada periode di atas.
                                    @if ($periodPaid > 0) Sudah dicicil {{ money($periodPaid) }}. @endif
                                    Sisa periode {{ money($periodRemaining) }}.
                                </p>
                            </div>
                            <div>
                                <label class="label">Jumlah disetor</label>
                                <input type="hidden" name="amount" :value="paid">
                                <input class="input" type="text" inputmode="numeric" autocomplete="off" required :value="format(paid)" @input="onPaid($event)" placeholder="Rp 0">
                                <p class="mt-1 text-[12px] text-muted">Sisa setelah ini <span class="font-medium text-heading" x-text="'Rp ' + Math.max(0, {{ (float) $periodPayable }} - (Number(paid) || 0)).toLocaleString('id-ID')"></span>.</p>
                                @error('amount')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="label">Disetor kepada</label>
                                <input class="input" type="text" name="recipient" value="{{ old('recipient') }}" placeholder="Nama mitra makanan" maxlength="120">
                                @error('recipient')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="label">Keterangan</label>
                                <input class="input" type="text" name="notes" value="{{ old('notes') }}" placeholder="Opsional" maxlength="255">
                                @error('notes')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </div>
                    <div class="crud-modal-footer">
                        <button type="button" class="btn-ghost" @click="formOpen = false">Batal</button>
                        <button class="btn-add" type="submit" @if ($periodPayable <= 0) disabled @endif>Simpan setoran</button>
                    </div>
                </form>
            </div>
        </div>
        @endif
    </div>

    <style>
        .setor-print-foot { display: none; }
        @media print {
            aside, header, nav, .no-print { display: none !important; }
            main { padding: 0 !important; }
            .setor-print-foot { display: table-footer-group; }
        }
    </style>
@endsection
