<?php

namespace App\Http\Controllers;

use App\Enums\ProductType;
use App\Models\BomItem;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductCostHistory;
use App\Models\ProductPrice;
use App\Models\Setting;
use App\Models\Unit;
use App\Services\HppService;
use App\Services\ProductPriceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Modul HPP & biaya: bahan, resep, biaya operasional, ringkasan per menu, dan harga jual terjadwal. */
class HppController extends Controller
{
    public const UNIT_CODES = ['G', 'ML', 'PCS', 'POR', 'SHOT'];

    public function __construct(protected HppService $hpp, protected ProductPriceService $prices) {}

    public function index(Request $request): View
    {
        $this->authorizeAccess($request);
        $this->prices->applyDue();

        return view('hpp.index', [
            'rows' => $this->hpp->summary(),
            ...$this->costContext(),
        ]);
    }

    public function ingredients(Request $request): View
    {
        $this->authorizeAccess($request);

        $ingredients = $this->hpp->ingredients();
        $usage = BomItem::query()
            ->whereHas('bom', fn ($q) => $q->where('is_active', true))
            ->selectRaw('component_id, COUNT(DISTINCT bom_id) as menus')
            ->groupBy('component_id')
            ->pluck('menus', 'component_id');

        return view('hpp.ingredients', [
            'ingredients' => $ingredients,
            'usage' => $usage,
            'units' => Unit::query()->whereIn('code', self::UNIT_CODES)->orderBy('name')->get(),
            'history' => ProductCostHistory::query()
                ->with(['product', 'user'])
                ->whereNotNull('new_purchase_price')
                ->latest('id')
                ->limit(30)
                ->get(),
        ]);
    }

    public function storeIngredient(Request $request): RedirectResponse
    {
        $this->authorizeAccess($request);
        $data = $this->validateIngredient($request);

        $category = Category::query()->firstOrCreate(['name' => 'Ingredients'], ['slug' => 'ingredients', 'sort_order' => 99, 'is_active' => true]);
        $product = new Product([
            'sku' => $this->uniqueSku('BHN-'.Str::upper(Str::slug($data['name']))),
            'name' => $data['name'],
            'category_id' => $category->id,
            'type' => ProductType::Raw->value,
            'price' => 0,
            'cost' => 0,
            'description' => $data['notes'] ?? null,
            'is_sellable' => false,
            'is_stockable' => false,
            'is_active' => true,
        ]);
        $this->hpp->updateIngredient($product, (float) $data['purchase_price'], (float) $data['pack_size'], (int) $data['unit_id'], $request->user()->id, 'Bahan baru');

        return back()->with('success', 'Bahan '.$data['name'].' ditambahkan.');
    }

    public function updateIngredient(Request $request, Product $ingredient): RedirectResponse
    {
        $this->authorizeAccess($request);
        abort_unless($ingredient->type === ProductType::Raw, 404);
        $data = $this->validateIngredient($request, $ingredient);

        $ingredient->fill(['name' => $data['name'], 'description' => $data['notes'] ?? null])->save();
        $this->hpp->updateIngredient($ingredient, (float) $data['purchase_price'], (float) $data['pack_size'], (int) $data['unit_id'], $request->user()->id);

        $menus = $this->hpp->menusUsing($ingredient)->count();

        return back()->with('success', 'Bahan '.$ingredient->name.' disimpan. HPP '.$menus.' menu ikut dihitung ulang.');
    }

    public function destroyIngredient(Request $request, Product $ingredient): RedirectResponse
    {
        $this->authorizeAccess($request);
        abort_unless($ingredient->type === ProductType::Raw, 404);

        if ($this->hpp->menusUsing($ingredient)->isNotEmpty()) {
            throw ValidationException::withMessages(['ingredient' => $ingredient->name.' masih dipakai di resep. Hapus dari resep dulu.']);
        }
        $ingredient->delete();

        return back()->with('success', 'Bahan '.$ingredient->name.' dihapus.');
    }

    public function recipes(Request $request): View
    {
        $this->authorizeAccess($request);

        $menus = $this->hpp->drinkMenus();
        $selected = $menus->firstWhere('id', $request->integer('product')) ?? $menus->first();
        $bom = $selected?->activeBom();
        $bom?->loadMissing('items.component.unit');

        return view('hpp.recipes', [
            'menus' => $menus,
            'selected' => $selected,
            'lines' => $bom ? $bom->items->map(fn ($item) => [
                'component_id' => (string) $item->component_id,
                'quantity' => (float) $item->quantity,
            ])->values()->all() : [],
            'ingredients' => $this->hpp->ingredients()->map(fn (Product $p) => [
                'id' => (string) $p->id,
                'name' => $p->name,
                'unit' => $p->unit?->code ?? '',
                'cost' => (float) $p->cost,
            ])->values()->all(),
            'opsPerCup' => $this->hpp->opsPerCup(),
        ]);
    }

    public function saveRecipe(Request $request, Product $menu): RedirectResponse
    {
        $this->authorizeAccess($request);
        $data = $request->validate([
            'lines' => ['array'],
            'lines.*.component_id' => ['required', Rule::exists('products', 'id')->where('type', ProductType::Raw->value)],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'excluded_from_ops' => ['sometimes', 'boolean'],
        ], [
            'lines.*.component_id.required' => 'Pilih bahan di setiap baris.',
            'lines.*.quantity.gt' => 'Takaran harus lebih dari 0.',
        ]);

        $menu->forceFill(['excluded_from_ops' => $request->boolean('excluded_from_ops')])->save();
        $saved = $this->hpp->saveRecipe($menu, array_values($data['lines'] ?? []), $request->user()->id);

        return redirect()->route('hpp.recipes', ['product' => $menu->id])
            ->with('success', 'Resep '.$menu->name.' disimpan. HPP '.money($saved->cost).'.');
    }

    public function costs(Request $request): View
    {
        $this->authorizeAccess($request);

        return view('hpp.costs', $this->costContext());
    }

    public function storeCost(Request $request): RedirectResponse
    {
        $this->authorizeAccess($request);
        $data = $request->validate([
            'index' => ['nullable', 'integer', 'min:0'],
            'name' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'min:0'],
            'period' => ['required', 'in:month,year,once'],
            'lifetime' => ['nullable', 'required_if:period,once', 'integer', 'min:1', 'max:600'],
            'category' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'lifetime.required_if' => 'Isi umur pakai (bulan) untuk biaya sekali beli.',
        ]);

        $items = bop_plan_source();
        $index = $request->filled('index') ? (int) $data['index'] : null;
        if ($index !== null && ! isset($items[$index])) {
            throw ValidationException::withMessages(['index' => 'Biaya tidak ditemukan.']);
        }

        $row = [
            'name' => trim($data['name']),
            'category' => $data['category'] ?: ($items[$index]['category'] ?? 'lain'),
            'amount' => round((float) $data['amount'], 2),
            'period' => $data['period'],
            'lifetime' => $data['period'] === 'once' ? (int) $data['lifetime'] : 0,
            'notes' => trim((string) ($data['notes'] ?? '')),
        ];
        if ($index === null) {
            $items[] = $row;
        } else {
            $items[$index] = $row;
        }
        $this->saveCosts($items);

        return back()->with('success', 'Biaya '.$row['name'].' disimpan.');
    }

    public function destroyCost(Request $request): RedirectResponse
    {
        $this->authorizeAccess($request);
        $data = $request->validate(['index' => ['required', 'integer', 'min:0']]);

        $items = bop_plan_source();
        abort_unless(isset($items[(int) $data['index']]), 404);
        array_splice($items, (int) $data['index'], 1);
        $this->saveCosts($items);

        return back()->with('success', 'Biaya dihapus.');
    }

    public function prices(Request $request): View
    {
        $this->authorizeAccess($request);
        $this->prices->applyDue();

        $upcoming = $this->prices->upcoming();
        $current = collect($this->hpp->summary())->keyBy(fn ($row) => $row['product']->id);
        $next = collect($this->hpp->summary(collect($upcoming)->map(fn (ProductPrice $p) => (float) $p->price)->all()))
            ->keyBy(fn ($row) => $row['product']->id);

        return view('hpp.prices', [
            'rows' => $current->map(fn ($row, $id) => [
                'now' => $row,
                'next' => isset($upcoming[$id]) ? $next[$id] : null,
                'scheduled' => $upcoming[$id] ?? null,
            ])->values()->all(),
            'defaultDate' => Carbon::now('Asia/Jakarta')->addMonthNoOverflow()->startOfMonth()->toDateString(),
            'history' => ProductPrice::query()->with(['product', 'user'])->whereNotNull('applied_at')->latest('applied_at')->limit(30)->get(),
            'opsPerCup' => $this->hpp->opsPerCup(),
        ]);
    }

    public function schedulePrices(Request $request): RedirectResponse
    {
        $this->authorizeAccess($request);
        $data = $request->validate([
            'effective_from' => ['required', 'date', 'after_or_equal:today'],
            'prices' => ['required', 'array'],
            'prices.*' => ['nullable', 'numeric', 'min:1'],
        ]);

        $count = 0;
        $menus = Product::query()->whereIn('id', array_keys($data['prices']))->get()->keyBy('id');
        foreach ($data['prices'] as $id => $price) {
            $menu = $menus->get((int) $id);
            if (! $menu || $price === null || $price === '' || round((float) $price, 2) === round((float) $menu->price, 2)) {
                continue;
            }
            $this->prices->schedule($menu, (float) $price, $data['effective_from'], $request->user()->id);
            $count++;
        }

        return back()->with('success', $count.' harga baru dijadwalkan berlaku '.Carbon::parse($data['effective_from'])->locale('id')->translatedFormat('d F Y').'.');
    }

    public function cancelPrice(Request $request, ProductPrice $price): RedirectResponse
    {
        $this->authorizeAccess($request);
        $this->prices->cancel($price);

        return back()->with('success', 'Jadwal harga '.$price->product?->name.' dibatalkan.');
    }

    protected function costContext(): array
    {
        $items = bop_items();

        return [
            'costs' => $items,
            'monthlyCosts' => $this->hpp->monthlyCosts(),
            'monthlyCash' => $this->hpp->monthlyCashCosts(),
            'opsPerCup' => $this->hpp->opsPerCup(),
            'cupsPerDay' => HppService::cupsPerDay(),
            'openDays' => HppService::openDays(),
        ];
    }

    protected function saveCosts(array $items): void
    {
        Setting::query()->updateOrCreate(
            ['outlet_id' => null, 'key' => 'bop_plan'],
            ['value' => json_encode(array_values($items), JSON_UNESCAPED_UNICODE), 'group' => 'bop'],
        );
        Cache::forget('setting..bop_plan');
        Cache::forget('setting.'.current_outlet_id().'.bop_plan');
    }

    protected function validateIngredient(Request $request, ?Product $ingredient = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('products', 'name')->where('type', ProductType::Raw->value)->whereNull('deleted_at')->ignore($ingredient?->id)],
            'purchase_price' => ['required', 'numeric', 'min:0'],
            'pack_size' => ['required', 'numeric', 'gt:0'],
            'unit_id' => ['required', Rule::exists('units', 'id')],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'name.unique' => 'Bahan dengan nama ini sudah ada.',
            'pack_size.gt' => 'Isi kemasan harus lebih dari 0.',
        ]);
    }

    protected function authorizeAccess(Request $request): void
    {
        abort_unless($request->user()->hasPermission('reports.view'), 403);
    }

    protected function uniqueSku(string $base): string
    {
        $base = Str::limit($base, 45, '');
        $sku = $base;
        $i = 2;
        while (Product::withTrashed()->where('sku', $sku)->exists()) {
            $sku = $base.'-'.$i++;
        }

        return $sku;
    }
}
