<?php

namespace Tests\Feature;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Services\SelfOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\Support\SeedsPosFixture;
use Tests\TestCase;

class SelfOrderTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPosFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPosFixture();
    }

    private function placeFromTable(array $overrides = []): Order
    {
        $url = app(SelfOrderService::class)->link($this->tableA);
        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        $this->postJson($path, array_merge([
            'name' => 'Rani',
            'phone' => '0812 3456 789',
            'note' => 'Tolong sedotan kertas',
            'items' => [['product_id' => $this->sellableProduct->id, 'quantity' => 2, 'notes' => 'Tanpa saus']],
        ], $overrides))->assertCreated()->assertJsonStructure(['order_number', 'status_url']);

        return Order::query()->where('channel', OrderChannel::Web->value)->latest('id')->firstOrFail();
    }

    public function test_menu_page_shows_table_from_signed_qr(): void
    {
        $this->get(app(SelfOrderService::class)->link($this->tableA))
            ->assertOk()
            ->assertSee('Meja')
            ->assertSee($this->tableA->code)
            ->assertSee($this->sellableProduct->name);
    }

    public function test_table_qr_fills_table_on_any_scheme_or_www(): void
    {
        $url = app(SelfOrderService::class)->link($this->tableA);
        $pathQuery = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        foreach (['http://xiwaycoffee.com', 'https://xiwaycoffee.com', 'https://www.xiwaycoffee.com'] as $base) {
            $this->get($base.$pathQuery)->assertOk()->assertSee('Meja <b>'.$this->tableA->code.'</b>', false)->assertDontSee('Pilih nomor meja kamu');
        }

        // QR lama (tanda tangan absolut http://) tetap sah saat dibuka via https / www.
        URL::forceRootUrl('http://xiwaycoffee.com');
        $old = URL::signedRoute('self-order.show', ['meja' => $this->tableA->code]);
        URL::forceRootUrl(null);
        $oldPath = parse_url($old, PHP_URL_PATH).'?'.parse_url($old, PHP_URL_QUERY);
        $this->get('https://www.xiwaycoffee.com'.$oldPath)->assertOk()->assertDontSee('Pilih nomor meja kamu');

        // Nomor meja diubah manual: tanda tangan tidak cocok, meja tidak dipakai.
        $tampered = str_replace('meja='.$this->tableA->code, 'meja='.$this->tableB->code, $pathQuery);
        $this->get('https://xiwaycoffee.com'.$tampered)->assertOk()->assertSee('Pilih nomor meja kamu');
    }

    public function test_web_order_is_held_and_not_sent_to_stations(): void
    {
        $order = $this->placeFromTable();

        $this->assertSame(OrderStatus::Held, $order->status);
        $this->assertSame(OrderType::DineIn, $order->order_type);
        $this->assertSame($this->tableA->id, $order->table_id);
        $this->assertSame('Rani', $order->notes);
        $this->assertSame('08123456789', $order->contact_phone);
        $this->assertNull($order->confirmed_at);
        $this->assertTrue($order->items()->whereNotNull('sent_at')->doesntExist());
        $this->assertTrue($order->awaitingConfirmation());
        $this->assertEquals(2, (float) $order->items->first()->quantity);
        $this->assertSame('Tanpa saus', $order->items->first()->notes);
    }

    public function test_general_qr_requires_customer_to_pick_a_table(): void
    {
        $payload = [
            'name' => 'Iseng',
            'phone' => '081200001111',
            'items' => [['product_id' => $this->sellableProduct->id, 'quantity' => 1]],
        ];

        // Tanpa meja: ditolak, kasir harus tahu antar ke mana.
        $this->postJson('/pesan', $payload)->assertStatus(422)->assertJsonValidationErrors(['table']);
        // Kode meja asal-asalan / ?meja= tanpa tanda tangan tidak dipakai.
        $this->postJson('/pesan?meja='.$this->tableA->code, $payload)->assertStatus(422);
        $this->postJson('/pesan', [...$payload, 'table' => 'TIDAK-ADA'])->assertStatus(422);

        $this->postJson('/pesan', [...$payload, 'table' => $this->tableB->code])->assertCreated();
        $order = Order::query()->where('channel', 'web')->firstOrFail();
        $this->assertSame($this->tableB->id, $order->table_id);
        $this->assertSame(OrderType::DineIn, $order->order_type);
    }

    public function test_general_menu_lists_tables_to_pick(): void
    {
        $this->get('/pesan')->assertOk()->assertSee('Pilih nomor meja kamu')->assertSee($this->tableB->code);
    }

    public function test_requires_name_and_items_and_can_be_disabled(): void
    {
        $this->postJson('/pesan', ['items' => []])->assertStatus(422)->assertJsonValidationErrors(['name', 'phone', 'items']);
        $this->postJson('/pesan', [
            'name' => 'Rani',
            'phone' => '12345',
            'items' => [['product_id' => $this->sellableProduct->id, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors(['phone']);

        \App\Models\Setting::query()->create(['outlet_id' => null, 'key' => 'self_order_enabled', 'value' => '0', 'group' => 'general']);
        \Illuminate\Support\Facades\Cache::flush();
        $this->postJson('/pesan', [
            'name' => 'Rani',
            'phone' => '081200001111',
            'items' => [['product_id' => $this->sellableProduct->id, 'quantity' => 1]],
        ])->assertForbidden();
    }

    public function test_cashier_sees_confirms_and_order_goes_to_stations(): void
    {
        $order = $this->placeFromTable();
        $this->actingAsAtOutlet($this->cashier);

        $this->getJson(route('pos.web-orders'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $order->id)
            ->assertJsonPath('0.awaiting', true)
            ->assertJsonPath('0.table', $this->tableA->code)
            ->assertJsonPath('0.note', 'Tolong sedotan kertas');

        $this->postJson(route('pos.web-orders.confirm', $order))->assertOk();

        $order->refresh();
        $this->assertNotNull($order->confirmed_at);
        $this->assertTrue($order->items()->whereNull('sent_at')->doesntExist());
        $this->assertSame(OrderStatus::Held, $order->status);
        $this->getJson(route('pos.web-orders'))->assertJsonCount(0);

        $status = app(SelfOrderService::class)->statusLink($order);
        $this->getJson($status)->assertOk()->assertJsonPath('key', 'making');
    }

    public function test_ping_reports_waiting_web_orders(): void
    {
        $this->actingAsAtOutlet($this->cashier);
        $this->getJson(route('pos.web-orders.ping'))->assertOk()->assertExactJson(['count' => 0, 'last_id' => 0]);

        $order = $this->placeFromTable();
        $this->actingAsAtOutlet($this->cashier);
        $this->getJson(route('pos.web-orders.ping'))->assertExactJson(['count' => 1, 'last_id' => $order->id]);

        $this->postJson(route('pos.web-orders.confirm', $order))->assertOk();
        $this->getJson(route('pos.web-orders.ping'))->assertExactJson(['count' => 0, 'last_id' => 0]);
    }

    public function test_cashier_can_reject_web_order(): void
    {
        $order = $this->placeFromTable();
        $this->actingAsAtOutlet($this->cashier);

        $this->postJson(route('pos.web-orders.reject', $order), ['reason' => 'Menu habis'])->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->getJson(app(SelfOrderService::class)->statusLink($order))->assertJsonPath('key', 'cancelled');
    }

    public function test_status_page_requires_signature(): void
    {
        $order = $this->placeFromTable();

        $this->get('/pesan/status/'.$order->order_number)->assertForbidden();
        $this->get(app(SelfOrderService::class)->statusLink($order))
            ->assertOk()
            ->assertSee('Menunggu konfirmasi kasir')
            ->assertSee($order->order_number);
    }

    public function test_pos_page_includes_web_order_alert(): void
    {
        $this->actingAsAtOutlet($this->cashier);

        $this->get(route('pos.index'))
            ->assertOk()
            ->assertSee('Pesanan web baru')
            ->assertSee('pingWeb', false)
            ->assertSee('/pos/web-orders/ping', false)
            ->assertSee('data:audio\/mpeg;base64,', false);
    }

    public function test_qr_page_renders_for_staff(): void
    {
        $this->actingAsAtOutlet($this->admin);
        foreach (range(1, 25) as $n) {
            \App\Models\DiningTable::query()->create(['outlet_id' => $this->outlet->id, 'code' => (string) $n, 'name' => 'Meja '.$n, 'capacity' => 2, 'is_active' => true]);
        }

        $this->get(route('tables.qr'))
            ->assertOk()
            ->assertSee('data:image/', false)
            ->assertSee('Meja '.$this->tableA->code);
    }

    public function test_admin_can_manage_qr_table_list(): void
    {
        $this->actingAsAtOutlet($this->admin);
        $count = fn () => \App\Models\DiningTable::query()->where('outlet_id', $this->outlet->id)->count();
        $before = $count();

        $this->post(route('tables.qr.add'), ['mode' => 'range', 'prefix' => 'Q-', 'from' => 1, 'to' => 5, 'pad' => 1])->assertRedirect();
        $this->assertSame($before + 5, $count());
        $this->assertDatabaseHas('tables', ['outlet_id' => $this->outlet->id, 'code' => 'Q-03', 'name' => 'Meja Q-03', 'is_active' => true]);

        // Ulang: kode yang sudah ada dilewati.
        $this->post(route('tables.qr.add'), ['mode' => 'range', 'prefix' => 'Q-', 'from' => 4, 'to' => 6, 'pad' => 1]);
        $this->assertSame($before + 6, $count());

        $this->post(route('tables.qr.add'), ['mode' => 'single', 'code' => 'VIP-1'])->assertRedirect();
        $vip = \App\Models\DiningTable::query()->where('code', 'VIP-1')->firstOrFail();
        $this->assertSame('Meja VIP-1', $vip->name);

        $this->put(route('tables.qr.update', $vip), ['code' => 'VIP-A', 'name' => 'Ruang VIP'])->assertRedirect();
        $this->assertSame('VIP-A', $vip->fresh()->code);
        $this->put(route('tables.qr.update', $vip), ['code' => 'Q-01', 'name' => 'x'])->assertSessionHasErrors('code');

        $this->put(route('tables.qr.update', $vip), ['toggle' => 1]);
        $this->assertFalse($vip->fresh()->is_active);
        $this->get(route('tables.qr'))->assertOk()->assertDontSee('alt="QR meja VIP-A"', false)->assertSee('Meja Q-05');

        $this->delete(route('tables.qr.destroy', $vip))->assertRedirect();
        $this->assertSoftDeleted('tables', ['id' => $vip->id]);

        // Kode yang pernah dihapus bisa dipakai lagi.
        $this->post(route('tables.qr.add'), ['mode' => 'single', 'code' => 'VIP-A'])->assertSessionHasNoErrors();
        $this->assertTrue(\App\Models\DiningTable::query()->where('code', 'VIP-A')->firstOrFail()->is_active);
    }

    public function test_cashier_cannot_manage_qr_tables_without_permission(): void
    {
        $role = $this->cashier->roles()->first();
        $role->permissions()->where('name', 'tables.manage')->get()->each(fn ($p) => $role->permissions()->detach($p->id));
        $this->actingAsAtOutlet($this->cashier->fresh());

        $this->post(route('tables.qr.add'), ['mode' => 'single', 'code' => 'X'])->assertForbidden();
        $this->get(route('tables.qr'))->assertOk()->assertDontSee('Kelola meja');
    }
}
