<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>POS · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo/xiway-favicon.png') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>window.RasaQz = { printer: @json($qzPrinter ?? setting('qz_printer', '')) };</script>
    <script src="https://cdn.jsdelivr.net/npm/qz-tray@2.2.5/qz-tray.js"></script>
    @include('layouts.partials.qz-print')
</head>
<body class="pos-body h-screen overflow-hidden">
    <div class="flex h-screen flex-col">
        <header class="pos-topbar">
            <div class="flex shrink-0 items-center gap-4">
                <img src="{{ asset('images/logo/xiway-wordmark.png') }}" alt="Xiway Coffee" class="h-9 w-auto max-w-[120px] object-contain">
                <span class="hidden h-7 w-px bg-[#e6e1d8] sm:block"></span>
                <div class="hidden leading-tight sm:block" x-data="{ now: new Date() }" x-init="setInterval(() => now = new Date(), 15000)">
                    <p class="text-[13px] font-semibold text-heading" x-text="now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })"></p>
                    <p class="text-[11px] text-muted" x-text="now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'short' })"></p>
                </div>
            </div>
            <div class="flex min-w-0 flex-1 items-center justify-end gap-1.5 sm:gap-2">
                @if (auth()->user()->canSwitchOutlet())
                    <form method="GET" action="{{ url()->current() }}" class="min-w-0 max-w-[42vw] sm:max-w-none">
                        @foreach (request()->except('switch_outlet') as $k => $v)
                            @if (!is_array($v)) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endif
                        @endforeach
                        <select name="switch_outlet" onchange="this.form.submit()" class="pos-top-select">
                            @foreach (\App\Models\Outlet::query()->where('is_active', true)->get() as $outlet)
                                <option value="{{ $outlet->id }}" @selected(current_outlet_id() === $outlet->id)>{{ $outlet->name }}</option>
                            @endforeach
                        </select>
                    </form>
                @endif
                <a href="{{ route('dashboard') }}" class="pos-top-link">Dashboard</a>
                <a href="{{ route('orders.index') }}" class="pos-top-link">Orders</a>
                <div class="shrink-0">
                    @include('layouts.partials.user-menu')
                </div>
            </div>
        </header>

        <main class="min-h-0 flex-1">
            @if (session('success'))
                <div class="absolute left-1/2 top-16 z-30 -translate-x-1/2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm text-emerald-700" x-data x-init="setTimeout(() => $el.remove(), 3200)">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="absolute left-1/2 top-16 z-30 -translate-x-1/2 rounded-lg border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-600">{{ $errors->first() }}</div>
            @endif
            @yield('content')
        </main>
    </div>

    @stack('scripts')
</body>
</html>
