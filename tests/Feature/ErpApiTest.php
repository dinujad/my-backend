<?php

namespace Tests\Feature;

use App\Models\ChatConversation;
use App\Models\Customer;
use App\Models\Order;
use App\Models\QuoteRequest;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ErpApiTest extends TestCase
{
    private const TOKEN = 'test-token-test-token-test-token-1234';

    public $mockConsoleOutput = false;

    private $whatsapp;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'sqlite') {
            $this->fail('ERP API tests must use sqlite, not '.config('database.default'));
        }

        // Some older migrations have MySQL-only SQL. The tables used here do not need them.
        foreach (glob(database_path('migrations/*.php')) as $file) {
            try {
                (require $file)->up();
            } catch (\Throwable) {
            }
        }
        $this->assertTrue(Schema::hasTable('chat_messages') && Schema::hasTable('quote_request_items') && Schema::hasTable('shipments'));

        config(['erp.token' => self::TOKEN, 'app.frontend_url' => 'https://shop.test']);
        // Nothing is sent to a real phone.
        $this->whatsapp = new class extends WhatsAppService
        {
            public array $sent = [];

            public function __construct() {}

            public function sendMessage(string $phone, string $message): bool
            {
                $this->sent[] = [$phone, $message];

                return true;
            }
        };
        $this->app->instance(WhatsAppService::class, $this->whatsapp);
    }

    private function erp(string $method, string $path, array $data = [])
    {
        return $this->json($method, '/api/v1/erp'.$path, $data, ['Authorization' => 'Bearer '.self::TOKEN]);
    }

    private function order(string $number, string $status, string $payment, string $method = 'onepay'): Order
    {
        $customer = Customer::create(['name' => 'Account '.$number, 'email' => $number.'@x.test', 'phone' => '0770000000']);
        $order = Order::create([
            'order_number' => $number, 'customer_id' => $customer->id, 'status' => $status, 'payment_status' => $payment,
            'subtotal' => 1000, 'total' => 1350, 'shipping_cost' => 350, 'currency' => 'LKR',
            'shipping_address' => ['first_name' => 'Nimal', 'last_name' => 'Perera', 'phone' => '0711234567', 'line1' => '12 Main St', 'city' => 'Kandy', 'district' => 'Kandy'],
        ]);
        $order->items()->create([
            'product_name' => 'Mug', 'quantity' => 2, 'unit_price' => 500, 'total_price' => 1000,
            'customizations' => ['Colour' => 'Red', 'Artwork' => '/storage/orders/a.pdf'],
        ]);
        $order->payments()->create(['payment_method' => $method, 'amount' => 1350, 'currency' => 'LKR', 'status' => 'pending']);

        return $order;
    }

    public function test_it_needs_the_token(): void
    {
        $this->getJson('/api/v1/erp/summary')->assertStatus(401);
        $this->getJson('/api/v1/erp/orders', ['Authorization' => 'Bearer wrong'])->assertStatus(401);

        config(['erp.token' => '']);
        $this->getJson('/api/v1/erp/summary', ['Authorization' => 'Bearer '])->assertStatus(503);
    }

    public function test_summary_counts_only_what_needs_attention(): void
    {
        $this->order('PW1', 'processing', 'paid');
        $this->order('PW2', 'processing', 'unpaid');
        $this->order('PW3', 'shipped', 'paid');
        $this->order('PW4', 'pending', 'unpaid', 'cod');
        $this->order('PW5', 'pending', 'unpaid', 'onepay');

        foreach ([['waiting', 0], ['waiting', 30], ['closed', 0], ['active', 0], ['active', 0]] as $i => [$status, $days]) {
            $chat = ChatConversation::create(['session_id' => 's'.$i, 'status' => $status, 'customer_name' => 'C'.$i, 'last_activity_at' => now()->subDays($days)]);
            $chat->messages()->create(['sender_type' => 'customer', 'message' => 'first', 'is_read' => $i === 4]);
            $chat->messages()->create(['sender_type' => 'customer', 'message' => 'last', 'is_read' => $i === 4]);
        }
        QuoteRequest::create(['request_number' => 'QR-1', 'customer_name' => 'A', 'email' => 'a@x.test', 'phone' => '1', 'status' => 'new']);
        QuoteRequest::create(['request_number' => 'QR-2', 'customer_name' => 'B', 'email' => 'b@x.test', 'phone' => '1', 'status' => 'reviewing']);

        $this->erp('GET', '/summary')->assertOk()
            ->assertJsonPath('orders.to_make', 1)
            ->assertJsonPath('orders.cod', 1)
            ->assertJsonCount(1, 'orders.list')
            ->assertJsonPath('orders.list.0.number', 'PW1')
            ->assertJsonPath('orders.list.0.customer', 'Nimal Perera')
            ->assertJsonPath('quotes.new', 1)
            ->assertJsonPath('quotes.open', 2)
            ->assertJsonPath('chats.waiting', 1)
            ->assertJsonPath('chats.waiting_old', 1)
            ->assertJsonPath('chats.unanswered', 1)
            ->assertJsonPath('chats.list.0.message', 'last')
            ->assertJsonPath('chat_url', 'https://shop.test/admin/live-chat');
    }

    public function test_orders_can_be_listed_opened_and_changed(): void
    {
        $order = $this->order('PW1', 'processing', 'failed');
        $this->order('PW2', 'shipped', 'paid');

        $this->erp('GET', '/orders?tab=shipped')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.number', 'PW2')->assertJsonPath('counts.all', 2);
        $this->erp('GET', '/orders?q=PW1')->assertJsonPath('total', 1);
        $this->erp('GET', '/orders?tab=x')->assertStatus(422);

        $show = $this->erp('GET', "/orders/{$order->id}")->assertOk()
            ->assertJsonPath('address', '12 Main St, Kandy, Kandy')
            ->assertJsonPath('items.0.options.0', ['label' => 'Colour', 'value' => 'Red']);
        $this->assertStringStartsWith('http', $show->json('items.0.options.1.value'));

        $this->erp('POST', "/orders/{$order->id}/status", ['status' => 'shipped', 'shipping_method' => 'Fardar', 'tracking_number' => 'WB9'])
            ->assertOk()->assertJsonPath('status', 'shipped')->assertJsonPath('tracking_number', 'WB9');
        $this->assertSame('failed', $order->fresh()->payment_status);
        $this->assertSame(1, $order->statusHistory()->where('status', 'shipped')->count());

        $this->assertCount(1, $this->whatsapp->sent);
        $this->assertStringContainsString('WB9', $this->whatsapp->sent[0][1]);

        $this->erp('POST', "/orders/{$order->id}/status", ['status' => 'lost'])->assertStatus(422);
        $this->erp('GET', '/orders/999')->assertStatus(404);
    }

    public function test_sales_are_the_orders_that_bring_money(): void
    {
        $paid = $this->order('PW1', 'processing', 'paid');
        $cod = $this->order('PW2', 'shipped', 'unpaid', 'cod');
        $this->order('PW3', 'pending', 'unpaid');            // abandoned checkout
        $this->order('PW4', 'cancelled', 'paid');
        $this->order('PW5', 'delivered', 'refunded');
        $old = $this->order('PW6', 'delivered', 'paid');
        $old->created_at = now()->subDays(40);
        $old->save();
        $from = now()->subDays(10)->toIso8601String();

        $list = $this->erp('GET', '/sales?from='.urlencode($from))->assertOk()->json('sales');
        $this->assertSame([$paid->id, $cod->id], array_column($list, 'id'));
        $this->assertSame((string) $paid->fresh()->updated_at->timestamp, $list[0]['version']);
        $this->erp('GET', '/sales')->assertStatus(422);

        $details = $this->erp('GET', '/sales/details?ids[]='.$paid->id.'&ids[]='.$cod->id)->assertOk()->json('sales');
        $this->assertNotNull($details[0]['paid_at']);
        $this->assertNull($details[1]['paid_at']);
        $this->assertSame('cod', $details[1]['method']);
        $this->assertEquals(1000, $details[0]['items'][0]['total']);
    }

    public function test_quote_requests_can_be_listed_opened_and_changed(): void
    {
        $quote = QuoteRequest::create(['request_number' => 'QR-1', 'customer_name' => 'A', 'email' => 'a@x.test', 'phone' => '1', 'status' => 'new', 'deadline' => '2030-01-02']);
        $quote->items()->create(['product_name' => 'Banner', 'quantity' => 3, 'variation_attributes' => ['Size' => '6x4']]);

        $this->erp('GET', '/quotes')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('counts.open', 1)->assertJsonPath('data.0.deadline', '2030-01-02');
        $this->erp('GET', "/quotes/{$quote->id}")->assertOk()->assertJsonPath('items.0.options.0.value', '6x4')->assertJsonPath('quotation', null)->assertJsonPath('items.0.product_id', null);
        $this->erp('POST', "/quotes/{$quote->id}/status", ['status' => 'reviewing', 'note' => 'Called', 'by' => 'Kamal'])
            ->assertOk()->assertJsonPath('status', 'reviewing');
        $this->assertSame('ERP (Kamal): Called', DB::table('quote_request_status_logs')->latest('id')->value('note'));
    }
}
