<?php

namespace Tests\Feature\Domain;

use App\Domain\Ordering\InvalidTransition;
use App\Domain\Ordering\OrderStateMachine;
use App\Domain\Ordering\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderStateMachineTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    private function order(): Order
    {
        $product = $this->makeProduct();

        return Order::create([
            'invoice' => 'IPTEST'.uniqid(),
            'game_id' => $product->game_id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'target' => ['user_id' => '123', 'zone' => '4567'],
            'cost_price' => 10000,
            'price' => 11000,
            'total' => 11000,
        ]);
    }

    public function test_happy_path_writes_timestamps_and_logs(): void
    {
        $order = $this->order();
        $sm = app(OrderStateMachine::class);

        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertTrue($sm->transition($order, OrderStatus::Paid, 'paid via qris'));
        $this->assertNotNull($order->paid_at);

        $sm->transition($order, OrderStatus::Processing, attributes: ['distributor' => 'manual']);
        $this->assertSame(1, $order->fulfilment_attempts);
        $this->assertSame('manual', $order->distributor);

        $sm->transition($order, OrderStatus::Success, attributes: ['serial_number' => 'SN-1']);
        $this->assertSame(OrderStatus::Success, $order->fresh()->status);
        $this->assertNotNull($order->fulfilled_at);
        $this->assertSame(['pending', 'paid', 'processing'], $order->logs()->pluck('from_status')->all());
    }

    public function test_replaying_same_transition_is_a_noop(): void
    {
        $order = $this->order();
        $sm = app(OrderStateMachine::class);

        $this->assertTrue($sm->transition($order, OrderStatus::Paid));
        $this->assertFalse($sm->transition($order, OrderStatus::Paid));
        $this->assertSame(1, $order->logs()->count());
    }

    public function test_illegal_transition_throws(): void
    {
        $order = $this->order();

        $this->expectException(InvalidTransition::class);
        app(OrderStateMachine::class)->transition($order, OrderStatus::Success);
    }

    public function test_stale_instance_cannot_skip_the_lock(): void
    {
        $order = $this->order();
        $stale = Order::find($order->id);
        $sm = app(OrderStateMachine::class);

        $sm->transition($order, OrderStatus::Expired);

        // $stale still thinks it's pending; the locked re-read must win.
        $this->expectException(InvalidTransition::class);
        $sm->transition($stale, OrderStatus::Paid);
    }

    public function test_failed_order_can_be_retried(): void
    {
        $order = $this->order();
        $sm = app(OrderStateMachine::class);
        $sm->transition($order, OrderStatus::Paid);
        $sm->transition($order, OrderStatus::Processing);
        $sm->transition($order, OrderStatus::Failed);
        $sm->transition($order, OrderStatus::Processing);

        $this->assertSame(2, $order->fulfilment_attempts);
    }
}
