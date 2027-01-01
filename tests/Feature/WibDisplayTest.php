<?php

namespace Tests\Feature;

use App\Enums\OrderType;
use App\Models\Discount;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SeedsPosFixture;
use Tests\TestCase;

class WibDisplayTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPosFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPosFixture();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_order_detail_shows_wib_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-01 00:16:00', 'UTC'));
        $this->actingAsAtOutlet($this->cashier);
        $order = app(OrderService::class)->createDraft([
            'outlet_id' => $this->outlet->id,
            'order_type' => OrderType::Pickup->value,
        ]);

        $this->actingAsAtOutlet($this->admin)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('01/01/2027 07:16')
            ->assertDontSee('01/01/2027 00:16');
    }

    public function test_discount_hours_follow_wib(): void
    {
        $discount = new Discount(['is_active' => true, 'start_time' => '14:00:00', 'end_time' => '17:00:00']);

        Carbon::setTestNow(Carbon::parse('2027-01-01 08:00:00', 'UTC')); // 15:00 WIB
        $this->assertTrue($discount->isCurrentlyActive());

        Carbon::setTestNow(Carbon::parse('2027-01-01 15:00:00', 'UTC')); // 22:00 WIB
        $this->assertFalse($discount->isCurrentlyActive());
    }
}
