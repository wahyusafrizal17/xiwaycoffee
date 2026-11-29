<form method="POST" action="{{ route('hpp.costs.store') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" x-data="{ period: @js($values['period']) }">
    @csrf
    @if ($index !== null)
        <input type="hidden" name="index" value="{{ $index }}">
    @endif
    <div><label class="label">Nama biaya</label><input class="input" name="name" required maxlength="120" value="{{ $values['name'] }}"></div>
    <div><label class="label">Nominal (Rp)</label><input class="input" type="number" name="amount" min="0" step="1" required value="{{ $values['amount'] }}"></div>
    <div>
        <label class="label">Jenis</label>
        <select class="input" name="period" x-model="period">
            <option value="month">Bulanan</option>
            <option value="year">Tahunan</option>
            <option value="once">Sekali beli</option>
        </select>
    </div>
    <div x-show="period === 'once'" x-cloak><label class="label">Umur pakai (bulan)</label><input class="input" type="number" name="lifetime" min="1" max="600" step="1" value="{{ $values['lifetime'] }}"></div>
    <div>
        <label class="label">Kategori BOP</label>
        <select class="input" name="category">
            @foreach ($categories as $value => $label)
                <option value="{{ $value }}" @selected($values['category'] === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div><label class="label">Keterangan</label><input class="input" name="notes" maxlength="255" value="{{ $values['notes'] }}" placeholder="Opsional"></div>
    <div class="flex items-end sm:col-span-2 lg:col-span-3">
        <button class="btn-primary !h-10 !rounded-xl !px-5 text-[13px]" type="submit">{{ $index === null ? 'Tambah biaya' : 'Simpan' }}</button>
    </div>
</form>
