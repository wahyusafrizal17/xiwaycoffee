<?php

namespace App\Http\Controllers;

use App\Enums\ExpenseCategory;
use App\Models\Setting;
use App\Services\BepService;
use App\Services\DashboardService;
use App\Services\WaCloudService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SettingController extends Controller
{
    protected array $keys = [
        'service_charge',
        'rent_yearly',
        'bep_operating_days',
        'bep_buffer_percent',
        'drink_daily_target',
    ];

    protected array $defaults = [
        'service_charge' => 0,
        'rent_yearly' => DashboardService::RENT_YEARLY,
        'bep_operating_days' => 30,
        'bep_buffer_percent' => 20,
        'drink_daily_target' => '',
    ];

    public function index(WaCloudService $wa): View
    {
        abort_unless(auth()->user()->hasPermission('settings.manage'), 403);

        $stored = Setting::query()->whereNull('outlet_id')->whereIn('key', $this->keys)->pluck('value', 'key');
        $settings = collect($this->keys)->mapWithKeys(fn ($key) => [
            $key => old($key, $stored[$key] ?? $this->defaults[$key] ?? ''),
        ]);

        return view('settings.index', [
            'settings' => $settings,
            'kitchenPhones' => old('kitchen_whatsapp', $wa->kitchenPhones()) ?: [''],
            'expenseCategories' => ExpenseCategory::selectable(),
            'fixedCategories' => old('bep_fixed_categories', BepService::fixedCategories()),
            'stats' => [
                'service_charge' => (float) $settings['service_charge'],
            ],
        ]);
    }

    public function update(Request $request, WaCloudService $wa): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('settings.manage'), 403);
        $data = $request->validate([
            'service_charge' => ['nullable', 'numeric', 'min:0'],
            'rent_yearly' => ['nullable', 'numeric', 'min:0'],
            'kitchen_whatsapp' => ['nullable', 'array'],
            'kitchen_whatsapp.*' => ['nullable', 'string', 'max:30'],
            'bep_operating_days' => ['nullable', 'integer', 'min:1', 'max:31'],
            'bep_buffer_percent' => ['nullable', 'numeric', 'min:0', 'max:200'],
            'drink_daily_target' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'bep_fixed_categories' => ['nullable', 'array'],
            'bep_fixed_categories.*' => ['string', Rule::enum(ExpenseCategory::class)],
        ]);

        if ($request->boolean('bep_fixed_present')) {
            // "none" menandai semua kategori sengaja tidak dicentang, beda dengan belum pernah diatur.
            $data['bep_fixed_categories'] = implode(',', $data['bep_fixed_categories'] ?? []) ?: 'none';
        } else {
            unset($data['bep_fixed_categories']);
        }

        if ($request->has('kitchen_whatsapp')) {
            $phones = collect($data['kitchen_whatsapp'])->filter()->map(fn ($phone) => $wa->normalizePhone($phone));
            if ($phones->contains('')) {
                throw ValidationException::withMessages(['kitchen_whatsapp' => 'Ada nomor WhatsApp yang tidak valid.']);
            }
            $data['kitchen_whatsapp'] = $phones->unique()->implode(',');
        }

        foreach ($data as $key => $value) {
            Setting::query()->updateOrCreate(
                ['outlet_id' => null, 'key' => $key],
                ['value' => $value, 'group' => 'general']
            );
            Cache::forget("setting..{$key}");
            Cache::forget('setting.'.current_outlet_id().".{$key}");
        }

        return back()->with('success', 'Pengaturan disimpan.');
    }
}
