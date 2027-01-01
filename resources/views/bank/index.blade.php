@extends('layouts.app')
@section('title', 'Rekening')
@section('breadcrumb', 'Keuangan')
@section('content')
    @php
        $formError = $errors->any();
        $openDeposit = $formError && old('_form') === 'deposit';
        $openAdjust = $formError && old('_form') === 'adjust';
    @endphp

    <div x-data="{ depositOpen: {{ $openDeposit ? 'true' : 'false' }}, adjustOpen: {{ $openAdjust ? 'true' : 'false' }} }" @keydown.escape.window="depositOpen = false; adjustOpen = false">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-muted">Keuangan</p>
                <h1 class="mt-1 font-serif text-[1.75rem] font-semibold leading-none text-heading">Rekening</h1>
                <p class="mt-2 max-w-xl text-[13px] text-muted">Rekening Utama menampung pembayaran digital (QRIS, kartu, transfer). Kas Kecil adalah uang tunai di laci. BOP otomatis memotong saldo sesuai metode bayarnya.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn-ghost" @click="adjustOpen = true">Sesuaikan saldo</button>
                <button type="button" class="btn-add" @click="depositOpen = true">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12h14"/></svg>
                    Setor kas kecil ke rekening
                </button>
            </div>
        </div>

        @php
            $accountMeta = [
                'main' => ['hint' => 'Masuk: QRIS, kartu, transfer, setoran kas · Keluar: BOP non-tunai, setoran makanan', 'icon' => 'M3 10h18M7 15h1m4 0h1M5 6h14a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2z', 'tone' => 'bg-[#eef6f0] text-[#166534]'],
                'petty' => ['hint' => 'Masuk: penjualan tunai · Keluar: BOP tunai, setoran ke rekening', 'icon' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z', 'tone' => 'bg-[#fff3e8] text-[#c2410c]'],
            ];
        @endphp
        <div class="mb-5 grid gap-4 md:grid-cols-3">
            @foreach ($accounts as $acc)
                @php $meta = $accountMeta[$acc['kind']->value]; $on = $acc['kind'] === $kind; @endphp
                <a href="{{ route('bank.index', ['akun' => $acc['kind']->value]) }}"
                   class="stat-card transition {{ $on ? 'ring-2 ring-heading/70' : 'opacity-80 hover:opacity-100' }}">
                    <div class="min-w-0 flex-1">
                        <p class="stat-kicker">{{ $acc['kind']->label() }}</p>
                        <p class="stat-value {{ $acc['balance'] < 0 ? 'text-brand' : '' }}">{{ money($acc['balance']) }}</p>
                        <p class="stat-hint">{{ $meta['hint'] }}</p>
                    </div>
                    <span class="stat-icon {{ $meta['tone'] }}">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $meta['icon'] }}"/></svg>
                    </span>
                </a>
            @endforeach
            <div class="stat-card">
                <div class="min-w-0 flex-1">
                    <p class="stat-kicker">Total saldo</p>
                    <p class="stat-value {{ $total < 0 ? 'text-brand' : '' }}">{{ money($total) }}</p>
                    <p class="stat-hint">Rekening Utama + Kas Kecil · outlet aktif</p>
                </div>
                <span class="stat-icon bg-[#eef2ff] text-[#3730a3]">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8c-2.2 0-4 1.3-4 3s1.8 3 4 3 4 1.3 4 3-1.8 3-4 3m0-12V5m0 14v-2"/></svg>
                </span>
            </div>
        </div>

        <div class="mb-3 inline-flex rounded-xl border border-line bg-white p-1">
            @foreach ($accounts as $acc)
                <a href="{{ route('bank.index', ['akun' => $acc['kind']->value]) }}"
                   class="rounded-lg px-4 py-1.5 text-[13px] font-semibold {{ $acc['kind'] === $kind ? 'bg-heading text-white' : 'text-muted hover:text-heading' }}">
                    {{ $acc['kind']->label() }}
                </a>
            @endforeach
        </div>

        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h5 class="card-header-title">Mutasi {{ $kind->label() }}</h5>
                    <p class="card-header-subtitle">Urutan terbaru di atas.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="list-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Jenis</th>
                            <th class="text-right">Masuk / Keluar</th>
                            <th class="text-right">Saldo</th>
                            <th>Keterangan</th>
                            <th>Oleh</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($movements as $row)
                            <tr>
                                <td class="whitespace-nowrap text-[13px] text-muted">{{ $row->occurred_on?->format('d M Y') }}</td>
                                <td class="text-[13px] font-medium">{{ $row->type?->label() ?? $row->type }}</td>
                                <td class="text-right tabular-nums font-medium {{ $row->amount >= 0 ? 'text-[#166534]' : 'text-[#c2410c]' }}">
                                    {{ $row->amount >= 0 ? '+' : '' }}{{ money($row->amount) }}
                                </td>
                                <td class="text-right tabular-nums">{{ money($row->balance_after) }}</td>
                                <td class="max-w-[260px] truncate text-[13px] text-muted">{{ $row->notes ?: '—' }}</td>
                                <td class="text-[13px]">{{ $row->user?->name ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-16 text-center text-sm text-slate-400">
                                    Belum ada mutasi.
                                    @if ($kind === \App\Enums\BankAccountKind::Petty)
                                        <br><span class="text-[13px]">Hitung uang di laci, lalu isi lewat <button type="button" class="font-semibold text-heading underline" @click="adjustOpen = true">Sesuaikan saldo</button> sebagai saldo awal.</span>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($movements->hasPages())
                <div class="border-t border-line px-4 py-4">{{ $movements->links() }}</div>
            @endif
        </div>

        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" x-show="depositOpen" x-cloak @click.self="depositOpen = false">
            <div class="crud-modal" @click.stop>
                <form class="flex min-h-0 flex-1 flex-col" method="POST" action="{{ route('bank.deposits.store') }}">
                    @csrf
                    <input type="hidden" name="_form" value="deposit">
                    <div class="crud-modal-body">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="font-serif text-lg font-semibold text-heading">Setor kas kecil ke rekening</h3>
                                <p class="mt-1 text-[13px] text-muted">Uang tunai dari laci disetor ke bank. Kas Kecil berkurang dan Rekening Utama bertambah dengan nominal yang sama.</p>
                            </div>
                            <button type="button" class="modal-close" @click="depositOpen = false">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 6l12 12M18 6L6 18"/></svg>
                            </button>
                        </div>
                        <div class="mt-5 grid gap-4">
                            <div>
                                <label class="label">Tanggal</label>
                                <input class="input" type="date" name="occurred_on" required value="{{ old('occurred_on', now()->toDateString()) }}">
                                @error('occurred_on')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="label">Nominal</label>
                                <input class="input" type="number" name="amount" min="0.01" step="0.01" required value="{{ old('amount') }}" placeholder="0">
                                @error('amount')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="label">Keterangan</label>
                                <input class="input" type="text" name="notes" value="{{ old('notes') }}" maxlength="255" placeholder="Opsional">
                                @error('notes')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </div>
                    <div class="crud-modal-footer">
                        <button type="button" class="btn-ghost" @click="depositOpen = false">Batal</button>
                        <button class="btn-add" type="submit">Simpan</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" x-show="adjustOpen" x-cloak @click.self="adjustOpen = false">
            <div class="crud-modal" @click.stop>
                <form class="flex min-h-0 flex-1 flex-col" method="POST" action="{{ route('bank.adjustments.store') }}">
                    @csrf
                    <input type="hidden" name="_form" value="adjust">
                    <div class="crud-modal-body">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="font-serif text-lg font-semibold text-heading">Sesuaikan saldo</h3>
                                <p class="mt-1 text-[13px] text-muted">Isi saldo yang benar (misalnya hasil hitung uang laci), selisihnya tercatat sebagai koreksi.</p>
                            </div>
                            <button type="button" class="modal-close" @click="adjustOpen = false">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 6l12 12M18 6L6 18"/></svg>
                            </button>
                        </div>
                        <div class="mt-5 grid gap-4">
                            <div>
                                <label class="label">Akun</label>
                                <select class="input" name="kind">
                                    @foreach ($accounts as $acc)
                                        <option value="{{ $acc['kind']->value }}" @selected(old('kind', $kind->value) === $acc['kind']->value)>{{ $acc['kind']->label() }} · saldo sekarang {{ money($acc['balance']) }}</option>
                                    @endforeach
                                </select>
                                @error('kind')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="label">Tanggal</label>
                                <input class="input" type="date" name="occurred_on" required value="{{ old('occurred_on', now()->toDateString()) }}">
                                @error('occurred_on')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="label">Saldo yang benar</label>
                                <input class="input" type="number" name="balance" step="0.01" required value="{{ old('balance') }}" placeholder="0">
                                @error('balance')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="label">Keterangan</label>
                                <input class="input" type="text" name="notes" value="{{ old('notes') }}" maxlength="255" required placeholder="Alasan penyesuaian">
                                @error('notes')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </div>
                    <div class="crud-modal-footer">
                        <button type="button" class="btn-ghost" @click="adjustOpen = false">Batal</button>
                        <button class="btn-add" type="submit">Simpan saldo</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
