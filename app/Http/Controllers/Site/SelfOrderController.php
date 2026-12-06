<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Outlet;
use App\Services\SelfOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SelfOrderController extends Controller
{
    public function __construct(protected SelfOrderService $selfOrders) {}

    public function show(Request $request): View
    {
        $outlet = $this->outlet();
        $table = $this->selfOrders->tableFromRequest($request->query('meja'), $this->selfOrders->hasValidTableSignature($request), $outlet->id);
        session(['self_order_menu_url' => $request->fullUrl()]);

        return view('site.order', [
            'site' => config('site'),
            'outlet' => $outlet,
            'enabled' => $this->selfOrders->enabled($outlet->id),
            'table' => $table,
            'tables' => $table ? [] : $this->selfOrders->tableCodes($outlet->id),
            'catalog' => $this->selfOrders->catalog(),
            'submitUrl' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $outlet = $this->outlet();
        abort_unless($this->selfOrders->enabled($outlet->id), 403, 'Pesan lewat web sedang ditutup.');

        $request->merge(['phone' => preg_replace('/[\s\-.]/', '', (string) $request->input('phone'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'table' => ['nullable', 'string', 'max:20'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^(\+?62|0)8\d{7,12}$/'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:'.SelfOrderService::MAX_LINES],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.SelfOrderService::MAX_QTY],
            'items.*.option_ids' => ['nullable', 'array', 'max:10'],
            'items.*.option_ids.*' => ['integer'],
            'items.*.notes' => ['nullable', 'string', 'max:120'],
        ], [
            'name.required' => 'Nama wajib diisi supaya kasir bisa memanggilmu.',
            'phone.required' => 'Nomor HP wajib diisi.',
            'phone.regex' => 'Nomor HP tidak valid, mis. 0812xxxxxxx.',
            'items.required' => 'Keranjang masih kosong.',
        ]);

        // Meja dari link QR meja (ditandatangani); kalau scan QR umum, pelanggan memilih nomor mejanya.
        $table = $this->selfOrders->tableFromRequest($request->query('meja'), $this->selfOrders->hasValidTableSignature($request), $outlet->id)
            ?? $this->selfOrders->tableFromRequest($data['table'] ?? null, true, $outlet->id);
        if (! $table) {
            throw \Illuminate\Validation\ValidationException::withMessages(['table' => 'Pilih nomor meja dulu supaya pesanan bisa diantar.']);
        }
        $order = $this->selfOrders->place($outlet->id, $table, $data);

        return response()->json([
            'order_number' => $order->order_number,
            'status_url' => $this->selfOrders->statusLink($order),
        ], 201);
    }

    public function status(Request $request, string $order): View|JsonResponse
    {
        $model = Order::query()->with(['items', 'table'])->where('order_number', $order)->firstOrFail();
        $status = $this->selfOrders->status($model);

        if ($request->wantsJson()) {
            return response()->json($status);
        }

        return view('site.order-status', [
            'site' => config('site'),
            'order' => $model,
            'status' => $status,
        ]);
    }

    protected function outlet(): Outlet
    {
        return Outlet::query()->where('code', 'CMH')->first()
            ?? Outlet::query()->where('is_active', true)->orderBy('id')->firstOrFail();
    }
}
