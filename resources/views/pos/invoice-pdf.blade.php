<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $order->order_number }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 13px;
            color: #1a1a1a;
            padding: 28px 32px;
        }
        .logo {
            display: block;
            width: 130px;
            height: auto;
            margin-bottom: 10px;
        }
        .brand {
            font-size: 15px;
            font-weight: bold;
            margin-bottom: 4px;
        }
        .meta {
            color: #666;
            font-size: 11px;
            margin-bottom: 22px;
        }
        /* Dompdf memotong float di dalam overflow:hidden (baris jadi tidak tampil), jadi pakai tabel. */
        table.row, table.item {
            width: 100%;
            border-collapse: collapse;
        }
        table.row { margin-bottom: 8px; }
        table.row td { padding: 0; vertical-align: top; }
        .row .label { text-align: left; color: #222; }
        .row .value { text-align: right; color: #111; white-space: nowrap; }
        .row .status { color: #d97706; font-weight: bold; }
        .row .status-done { color: #15803d; }
        .row .status-cancel { color: #dc2626; }
        .items { margin: 18px 0 14px; }
        table.item { margin-bottom: 6px; font-size: 12px; }
        table.item td { padding: 0; vertical-align: top; }
        .item .name { text-align: left; width: 75%; }
        .item .price { text-align: right; white-space: nowrap; }
        .item .note { color: #888; font-size: 10px; padding-left: 2px; }
        .totals { margin-top: 6px; }
        .divider {
            border: none;
            border-top: 1px dashed #bbb;
            margin: 12px 0;
        }
        .total-row .label,
        .total-row .value {
            font-weight: bold;
            font-size: 14px;
        }
        .footer {
            margin-top: 28px;
            font-size: 11px;
            color: #888;
            text-align: center;
        }
    </style>
</head>
<body>
    @php
        $fmt = fn ($n) => number_format((float) $n, 0, ',', '.');
        $itemCount = $order->items->count();
        $status = $order->status?->value;
        $statusLabel = match ($status) {
            'completed' => 'Lunas',
            'cancelled' => 'Dibatalkan',
            'new' => 'Menunggu Konfirmasi',
            'processing', 'preparing' => 'Sedang Diproses',
            'ready' => 'Siap Diambil',
            'held' => 'Ditahan',
            default => $order->status?->label() ?? '-',
        };
        $statusClass = match ($status) {
            'completed' => 'status-done',
            'cancelled' => 'status-cancel',
            default => 'status',
        };
    @endphp

    @php $logoPath = public_path('images/logo/xiway-wordmark-pdf.png'); @endphp
    @if (is_file($logoPath))
        <img src="data:image/png;base64,{{ base64_encode(file_get_contents($logoPath)) }}" alt="Xiway Coffee" class="logo">
    @endif
    <div class="brand">{{ $order->outlet?->name ?: config('app.name') }}</div>
    <div class="meta">{{ $order->order_number }}</div>

    <table class="row"><tr><td class="label">Nama</td><td class="value">{{ $order->customer?->name ?: ($order->user?->name ?: '-') }}</td></tr></table>
    <table class="row"><tr><td class="label">Meja</td><td class="value">{{ $order->table?->code ? 'Meja '.$order->table->code : ($order->order_type?->label() ?: '-') }}</td></tr></table>
    <table class="row"><tr><td class="label">Waktu Pesan</td><td class="value">{{ wib($order->created_at)?->translatedFormat('d M Y H:i') }}</td></tr></table>
    <table class="row"><tr><td class="label">Status</td><td class="value {{ $statusClass }}">{{ $statusLabel }}</td></tr></table>

    <div class="items">
        @foreach ($order->items as $item)
            <table class="item">
                <tr>
                    <td class="name">{{ qty($item->quantity) }}× {{ $item->name }}</td>
                    <td class="price">{{ $fmt($item->total) }}</td>
                </tr>
                @if ($item->notes)
                    <tr><td class="note" colspan="2">{{ $item->notes }}</td></tr>
                @endif
            </table>
        @endforeach
    </div>

    <div class="totals">
        <table class="row"><tr><td class="label">Subtotal ({{ $itemCount }} Item)</td><td class="value">{{ $fmt($order->subtotal) }}</td></tr></table>
        @if ((float) $order->discount_amount > 0)
            <table class="row"><tr><td class="label">Diskon</td><td class="value">-{{ $fmt($order->discount_amount) }}</td></tr></table>
        @endif
        @if ((float) $order->tax_amount > 0)
            <table class="row"><tr><td class="label">Charge</td><td class="value">{{ $fmt($order->tax_amount) }}</td></tr></table>
        @endif
        <hr class="divider">
        <table class="row total-row"><tr><td class="label">Total</td><td class="value">{{ $fmt($order->grand_total) }}</td></tr></table>
    </div>

    <div class="footer">{{ setting('receipt_footer', 'Terima kasih') }}</div>
</body>
</html>
