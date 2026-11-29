@extends('layouts.app')
@section('title', 'Bahan')
@section('breadcrumb', 'Keuangan')
@section('content')
    @include('hpp.partials.tabs')
    @php
        $unitOptions = fn ($selected) => $units->map(fn ($u) => '<option value="'.$u->id.'" '.((int) $selected === (int) $u->id ? 'selected' : '').'>'.e($u->code === 'G' ? 'gr' : strtolower($u->code === 'POR' ? 'porsi' : $u->code)).'</option>')->implode('');
        $unitLabel = fn ($code) => match ($code) { 'G' => 'gr', 'POR' => 'porsi', default => strtolower((string) $code) };
    @endphp

    <div class="dash-card mb-5 p-6">
        <h3 class="dash-title">Tambah bahan</h3>
        <p class="dash-sub">Harga per satuan dihitung otomatis: harga beli ÷ isi kemasan.</p>
        <form method="POST" action="{{ route('hpp.ingredients.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_0.8fr_2fr_auto] lg:items-end">
            @csrf
            <div><label class="label">Nama bahan</label><input class="input" name="name" required maxlength="150" value="{{ old('name') }}" placeholder="Contoh: Susu UHT"></div>
            <div><label class="label">Harga beli (Rp)</label><input class="input" type="number" name="purchase_price" min="0" step="1" required value="{{ old('purchase_price') }}"></div>
            <div><label class="label">Isi kemasan</label><input class="input" type="number" name="pack_size" min="0.0001" step="any" required value="{{ old('pack_size') }}"></div>
            <div><label class="label">Satuan</label><select class="input" name="unit_id" required>{!! $unitOptions(old('unit_id')) !!}</select></div>
            <div><label class="label">Catatan</label><input class="input" name="notes" maxlength="255" value="{{ old('notes') }}" placeholder="Opsional"></div>
            <button class="btn-primary !h-10 !rounded-xl !px-5 text-[13px]" type="submit">Tambah</button>
        </form>
    </div>

    <div class="dash-card mb-5 overflow-hidden">
        <div class="px-6 pt-6">
            <h3 class="dash-title">Master bahan · {{ $ingredients->count() }}</h3>
            <p class="dash-sub">Ubah harga beli di sini; HPP semua menu yang memakai bahan ini ikut dihitung ulang dan perubahannya tercatat di riwayat.</p>
        </div>
        <div class="table-wrap mt-4">
            <table class="w-full text-[13px]">
                <thead class="bg-[#faf7f3] text-[11px] uppercase tracking-[0.08em] text-[#8a8178]">
                    <tr>
                        <th class="px-6 py-2.5 text-left font-semibold">Bahan</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Harga beli</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Isi kemasan</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Harga/satuan</th>
                        <th class="py-2.5 pl-3 text-right font-semibold">Dipakai</th>
                        <th class="py-2.5 pl-3 pr-6 text-right font-semibold"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ingredients as $item)
                        <tr class="border-t border-[#f3eee8] align-top" x-data="{ edit: false }">
                            <td class="px-6 py-3">
                                <p class="font-semibold text-heading">{{ $item->name }}</p>
                                @if ($item->description)
                                    <p class="mt-0.5 max-w-md text-[11px] {{ str_contains(strtolower($item->description), 'asumsi') || str_contains($item->description, 'CEK') ? 'text-[#92400e]' : 'text-muted' }}">{{ $item->description }}</p>
                                @endif
                                <form x-show="edit" x-cloak method="POST" action="{{ route('hpp.ingredients.update', $item) }}" class="mt-3 grid gap-2 sm:grid-cols-[2fr_1fr_1fr_0.8fr]">
                                    @csrf @method('PUT')
                                    <input class="input !h-9 text-[13px]" name="name" value="{{ $item->name }}" required aria-label="Nama">
                                    <input class="input !h-9 text-[13px]" type="number" name="purchase_price" step="1" min="0" value="{{ (float) $item->purchase_price }}" required aria-label="Harga beli">
                                    <input class="input !h-9 text-[13px]" type="number" name="pack_size" step="any" min="0.0001" value="{{ (float) ($item->pack_size ?: 1) }}" required aria-label="Isi kemasan">
                                    <select class="input !h-9 text-[13px]" name="unit_id" aria-label="Satuan">{!! $unitOptions($item->unit_id) !!}</select>
                                    <input class="input !h-9 text-[13px] sm:col-span-3" name="notes" value="{{ $item->description }}" maxlength="255" placeholder="Catatan" aria-label="Catatan">
                                    <button class="btn-primary !h-9 !rounded-xl text-[12px]" type="submit">Simpan</button>
                                </form>
                            </td>
                            <td class="py-3 pl-3 text-right tabular-nums">{{ $item->purchase_price !== null ? money($item->purchase_price) : '—' }}</td>
                            <td class="py-3 pl-3 text-right tabular-nums">{{ $item->pack_size !== null ? rtrim(rtrim(number_format((float) $item->pack_size, 4, ',', '.'), '0'), ',').' '.$unitLabel($item->unit?->code) : '—' }}</td>
                            <td class="py-3 pl-3 text-right font-semibold tabular-nums text-heading">Rp {{ rtrim(rtrim(number_format((float) $item->cost, 4, ',', '.'), '0'), ',') }}<span class="text-[11px] font-normal text-muted">/{{ $unitLabel($item->unit?->code) }}</span></td>
                            <td class="py-3 pl-3 text-right tabular-nums text-muted">{{ (int) ($usage[$item->id] ?? 0) }} menu</td>
                            <td class="py-3 pl-3 pr-6 text-right">
                                <div class="flex justify-end gap-1.5">
                                    <button type="button" class="rounded-full bg-[#f3eee8] px-3 py-1 text-[12px] font-semibold text-heading" @click="edit = !edit" x-text="edit ? 'Tutup' : 'Ubah'"></button>
                                    @unless ($usage[$item->id] ?? 0)
                                        <form method="POST" action="{{ route('hpp.ingredients.destroy', $item) }}" onsubmit="return confirm('Hapus bahan {{ e($item->name) }}?')">
                                            @csrf @method('DELETE')
                                            <button class="rounded-full bg-brand-soft px-3 py-1 text-[12px] font-semibold text-brand" type="submit">Hapus</button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="dash-card p-6">
        <h3 class="dash-title">Riwayat perubahan harga beli</h3>
        <div class="mt-4 space-y-2 text-[13px]">
            @forelse ($history as $row)
                <div class="flex flex-wrap justify-between gap-2 border-t border-[#f3eee8] pt-2">
                    <span><b class="text-heading">{{ $row->product?->name }}</b> · {{ money($row->old_purchase_price) }} → {{ money($row->new_purchase_price) }} <span class="text-muted">({{ $row->reason }})</span></span>
                    <span class="text-muted">{{ $row->created_at?->timezone('Asia/Jakarta')->format('d M Y H.i') }} · {{ $row->user?->name ?? 'sistem' }}</span>
                </div>
            @empty
                <p class="text-muted">Belum ada perubahan harga beli.</p>
            @endforelse
        </div>
    </div>
@endsection
