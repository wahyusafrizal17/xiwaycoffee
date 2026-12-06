<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\DiningTable;
use App\Services\SelfOrderService;
use App\Services\TableService;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TableController extends Controller
{
    /**
     * Kartu QR "Pesan dari meja" + kelola daftar meja yang dicetak.
     */
    public function qr(Request $request, SelfOrderService $selfOrders): View
    {
        abort_unless($request->user()->hasPermission('tables.view'), 403);

        $options = new QROptions([
            'outputBase64' => true,
            'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M,
            'scale' => 8,
            'addQuietzone' => true,
        ]);
        // Objek QRCode baru per render: di v6 render() menumpuk segmen data.
        $qr = fn (string $url) => (new QRCode($options))->render($url);

        $all = DiningTable::query()
            ->where('outlet_id', current_outlet_id())
            ->orderByRaw('LENGTH(code), code')
            ->get();

        $tables = $all->where('is_active', true)->values()->map(fn (DiningTable $table) => [
            'id' => $table->id,
            'code' => $table->code,
            'name' => $table->name,
            'qr' => $qr($selfOrders->link($table)),
        ]);

        $generalUrl = $selfOrders->link();

        return view('tables.qr', [
            'tables' => $tables,
            'allTables' => $all,
            'general' => ['url' => $generalUrl, 'qr' => $qr($generalUrl)],
            'enabled' => $selfOrders->enabled(current_outlet_id()),
            'canManage' => $request->user()->hasPermission('tables.manage'),
        ]);
    }

    /**
     * Tambah satu meja (kode) atau banyak sekaligus (awalan + nomor dari–sampai).
     */
    public function qrAdd(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('tables.manage'), 403);

        $data = $request->validate([
            'mode' => ['required', 'in:single,range'],
            'code' => ['required_if:mode,single', 'nullable', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:50'],
            'prefix' => ['nullable', 'string', 'max:10'],
            'from' => ['required_if:mode,range', 'nullable', 'integer', 'min:0', 'max:999'],
            'to' => ['required_if:mode,range', 'nullable', 'integer', 'min:0', 'max:999', 'gte:from'],
            'pad' => ['nullable', 'boolean'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:50'],
        ], [
            'code.required_if' => 'Kode meja wajib diisi.',
            'to.gte' => 'Nomor akhir harus ≥ nomor awal.',
        ]);

        if ($data['mode'] === 'range' && $data['to'] - $data['from'] >= 100) {
            return back()->withErrors(['to' => 'Maksimal 100 meja sekali tambah.'])->withInput();
        }

        $rows = $data['mode'] === 'single'
            ? [['code' => trim($data['code']), 'name' => trim($data['name'] ?? '') ?: 'Meja '.trim($data['code'])]]
            : collect(range($data['from'], $data['to']))->map(function ($n) use ($data) {
                $code = trim($data['prefix'] ?? '').(($data['pad'] ?? false) ? str_pad((string) $n, 2, '0', STR_PAD_LEFT) : $n);

                return ['code' => $code, 'name' => 'Meja '.$code];
            })->all();

        $added = 0;
        $skipped = [];
        foreach ($rows as $row) {
            $existing = DiningTable::withTrashed()->where('outlet_id', current_outlet_id())->where('code', $row['code'])->first();
            if ($existing && ! $existing->trashed()) {
                if (! $existing->is_active) {
                    $existing->update(['is_active' => true]);
                    $added++;
                } else {
                    $skipped[] = $row['code'];
                }

                continue;
            }
            if ($existing) {
                $existing->restore();
                $existing->update(['name' => $row['name'], 'is_active' => true]);
            } else {
                DiningTable::query()->create([
                    'outlet_id' => current_outlet_id(),
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'capacity' => $data['capacity'] ?? 4,
                    'is_active' => true,
                ]);
            }
            $added++;
        }

        $message = $added ? "{$added} meja ditambahkan." : 'Tidak ada meja baru.';
        if ($skipped) {
            $message .= ' Sudah ada: '.implode(', ', array_slice($skipped, 0, 10)).(count($skipped) > 10 ? ', …' : '').'.';
        }

        return back()->with('success', $message);
    }

    public function qrUpdate(Request $request, DiningTable $table): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('tables.manage'), 403);
        abort_unless((int) $table->outlet_id === (int) current_outlet_id(), 403);

        if ($request->has('toggle')) {
            $table->update(['is_active' => ! $table->is_active]);

            return back()->with('success', "Meja {$table->code} ".($table->is_active ? 'diaktifkan.' : 'dinonaktifkan.'));
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', \Illuminate\Validation\Rule::unique('tables', 'code')->where('outlet_id', $table->outlet_id)->ignore($table->id)],
            'name' => ['required', 'string', 'max:50'],
        ], ['code.unique' => 'Kode meja sudah dipakai.']);

        $table->update($data);

        return back()->with('success', "Meja {$table->code} diperbarui.");
    }

    public function qrDestroy(Request $request, DiningTable $table): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('tables.manage'), 403);
        abort_unless((int) $table->outlet_id === (int) current_outlet_id(), 403);

        if ($table->currentOrder()) {
            return back()->withErrors(['table' => "Meja {$table->code} masih punya order berjalan. Nonaktifkan saja."]);
        }

        $table->delete();

        return back()->with('success', "Meja {$table->code} dihapus.");
    }

    public function index(Request $request): View
    {
        abort_unless($request->user()->hasPermission('tables.view'), 403);

        $outletId = current_outlet_id();
        $tables = DiningTable::query()
            ->with([
                'activeSession',
                'reservations' => fn ($q) => $q->where('status', 'reserved'),
                'orders' => fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled'])->withCount('items')->latest('id'),
            ])
            ->where('outlet_id', $outletId)
            ->where('is_active', true)
            ->get()
            ->each(fn (DiningTable $table) => $table->setAttribute(
                'open_minutes',
                $table->activeSession?->durationMinutes()
            ));

        return view('tables.index', [
            'tables' => $tables,
            'reservations' => $tables
                ->flatMap(fn (DiningTable $table) => $table->reservations->each(fn ($reservation) => $reservation->setRelation('table', $table)))
                ->sortBy('reserved_at')
                ->values(),
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('tables.manage'), 403);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1'],
            'shape' => ['nullable', 'in:square,round,rect'],
            'zone' => ['nullable', 'string', 'max:50'],
            'pos_x' => ['nullable', 'integer'],
            'pos_y' => ['nullable', 'integer'],
        ]);

        $data['outlet_id'] = current_outlet_id();
        DiningTable::query()->create($data);

        return back()->with('success', 'Meja ditambahkan.');
    }

    public function update(Request $request, DiningTable $table): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('tables.manage'), 403);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1'],
            'shape' => ['nullable', 'in:square,round,rect'],
            'zone' => ['nullable', 'string', 'max:50'],
        ]);

        $table->update($data);

        return back()->with('success', 'Meja diperbarui.');
    }

    public function destroy(DiningTable $table): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('tables.manage'), 403);
        $table->delete();

        return back()->with('success', 'Meja dihapus.');
    }

    public function move(Request $request, DiningTable $table, TableService $tables): JsonResponse
    {
        $data = $request->validate([
            'pos_x' => ['required', 'integer', 'min:0'],
            'pos_y' => ['required', 'integer', 'min:0'],
        ]);

        return response()->json($tables->move($table->id, $data['pos_x'], $data['pos_y']));
    }

    public function transfer(Request $request, TableService $tables): RedirectResponse
    {
        $data = $request->validate([
            'from_id' => ['required', 'exists:tables,id'],
            'to_id' => ['required', 'exists:tables,id', 'different:from_id'],
        ]);
        $tables->transfer((int) $data['from_id'], (int) $data['to_id']);

        return back()->with('success', 'Order dipindahkan ke meja lain.');
    }

    public function merge(Request $request, TableService $tables): RedirectResponse
    {
        $data = $request->validate([
            'source_id' => ['required', 'exists:tables,id'],
            'target_id' => ['required', 'exists:tables,id', 'different:source_id'],
        ]);
        $source = DiningTable::query()->find($data['source_id']);
        $target = DiningTable::query()->find($data['target_id']);
        $tables->merge((int) $data['source_id'], (int) $data['target_id']);

        return back()->with('success', ($source?->code ?? 'Meja sumber').' digabung ke '.($target?->code ?? 'meja target').'. '.($source?->code ?? 'Meja sumber').' sekarang kosong.');
    }

    public function split(Request $request, TableService $tables): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('tables.manage'), 403);

        $data = $request->validate([
            'source_id' => ['required', 'exists:tables,id'],
            'target_id' => ['required', 'exists:tables,id', 'different:source_id'],
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', 'exists:order_items,id'],
        ]);
        $tables->split((int) $data['source_id'], (int) $data['target_id'], $data['item_ids']);

        return back()->with('success', 'Meja dipisah.');
    }

    public function live(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('tables.view'), 403);

        $tables = DiningTable::query()
            ->with(['orders' => fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled'])->with('items')->latest('id')])
            ->where('outlet_id', current_outlet_id())
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->map(function (DiningTable $table) {
                $order = $table->orders->first();

                return [
                    'id' => $table->id,
                    'code' => $table->code,
                    'status' => $table->status?->value,
                    'label' => $table->status?->label(),
                    'order_id' => $order?->id,
                    'items' => $order?->items->map(fn ($item) => [
                        'id' => $item->id,
                        'name' => $item->name,
                        'quantity' => (float) $item->quantity,
                    ])->values() ?? [],
                ];
            });

        return response()->json([
            'tables' => $tables,
            'counts' => [
                'available' => $tables->where('status', 'available')->count(),
                'occupied' => $tables->where('status', 'occupied')->count(),
                'reserved' => $tables->where('status', 'reserved')->count(),
            ],
        ]);
    }

    public function reserve(Request $request, TableService $tables): RedirectResponse
    {
        $data = $request->validate([
            'table_id' => ['required', 'exists:tables,id'],
            'guest_name' => ['required', 'string', 'max:100'],
            'guest_phone' => ['nullable', 'string', 'max:30'],
            'guest_count' => ['required', 'integer', 'min:1'],
            'reserved_at' => ['required', 'date'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'notes' => ['nullable', 'string'],
        ]);
        $data['outlet_id'] = current_outlet_id();
        $tables->reserve($data);

        return back()->with('success', 'Reservasi tersimpan.');
    }

    public function show(DiningTable $table): View
    {
        return view('tables.show', [
            'table' => $table->load(['outlet', 'sessions.order', 'reservations']),
            'order' => $table->currentOrder()?->load('items'),
        ]);
    }
}
