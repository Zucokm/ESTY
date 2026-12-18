<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnMessage;
use App\Models\ReturnRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    private function createProductWithVariant(int $stock = 5, float $price = 50.00): array
    {
        $category = Category::create([
            'name' => 'Shirts',
            'slug' => 'shirts-' . uniqid(),
            'description' => 'Test category',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Test Shirt',
            'slug' => 'test-shirt-' . uniqid(),
            'description' => 'Test description',
            'base_price' => $price,
            'is_active' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'size' => 'M',
            'color' => 'Black',
            'stock_quantity' => $stock,
            'sku' => 'SKU-' . uniqid(),
            'additional_price' => 0,
        ]);

        return [$product, $variant];
    }

    public function test_other_user_cannot_mark_return_messages_as_read(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $order = Order::create([
            'user_id' => $owner->id,
            'total_amount' => 100,
            'status' => 'delivered',
            'shipping_address' => '123 Main St',
            'township' => 'Mayangone',
            'phone' => '09123456789',
            'payment_method' => 'cod',
        ]);

        $returnRequest = ReturnRequest::create([
            'order_id' => $order->id,
            'user_id' => $owner->id,
            'reason' => 'Damaged',
            'description' => 'Item arrived damaged',
            'status' => 'pending',
        ]);

        $message = ReturnMessage::create([
            'return_request_id' => $returnRequest->id,
            'user_id' => $admin->id,
            'is_admin' => true,
            'message' => 'We are reviewing your request.',
            'is_read' => false,
        ]);

        $response = $this->actingAs($otherUser)->get(route('returns.show', $returnRequest->id));
        $response->assertNotFound();

        $this->assertFalse((bool) $message->fresh()->is_read);
    }

    public function test_duplicate_variant_lines_cannot_exceed_stock(): void
    {
        $user = User::factory()->create();
        [$product, $variant] = $this->createProductWithVariant(stock: 5);

        $response = $this->actingAs($user)->post(route('checkout.store'), [
            'shipping_address' => '123 Test St',
            'township' => 'Kamayut',
            'phone' => '09123456789',
            'payment_method' => 'cod',
            'items' => [
                ['product_id' => $product->id, 'variant_id' => $variant->id, 'quantity' => 3],
                ['product_id' => $product->id, 'variant_id' => $variant->id, 'quantity' => 3],
            ],
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertEquals(5, $variant->fresh()->stock_quantity);
    }

    public function test_mismatched_product_and_variant_is_rejected(): void
    {
        $user = User::factory()->create();
        [$productA] = $this->createProductWithVariant(stock: 5);
        [, $variantB] = $this->createProductWithVariant(stock: 5);

        $response = $this->actingAs($user)->post(route('checkout.store'), [
            'shipping_address' => '123 Test St',
            'township' => 'Kamayut',
            'phone' => '09123456789',
            'payment_method' => 'cod',
            'items' => [
                ['product_id' => $productA->id, 'variant_id' => $variantB->id, 'quantity' => 1],
            ],
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertEquals(5, $variantB->fresh()->stock_quantity);
    }

    public function test_cancelling_order_restores_stock_and_coupon_usage(): void
    {
        $user = User::factory()->create();
        [$product, $variant] = $this->createProductWithVariant(stock: 10, price: 100.00);

        $coupon = Coupon::create([
            'code' => 'SAVE10',
            'type' => 'percent',
            'value' => 10,
            'max_uses' => 5,
            'times_used' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($user)->post(route('checkout.store'), [
            'shipping_address' => '123 Test St',
            'township' => 'Kamayut',
            'phone' => '09123456789',
            'payment_method' => 'cod',
            'coupon_code' => 'SAVE10',
            'items' => [
                ['product_id' => $product->id, 'variant_id' => $variant->id, 'quantity' => 2],
            ],
        ])->assertSessionHasNoErrors();

        $order = Order::firstOrFail();
        $this->assertEquals(8, $variant->fresh()->stock_quantity);
        $this->assertEquals(1, $coupon->fresh()->times_used);

        $this->actingAs($user)->post(route('orders.cancel', $order->id))
            ->assertSessionHasNoErrors();

        $this->assertEquals('cancelled', $order->fresh()->status);
        $this->assertEquals(10, $variant->fresh()->stock_quantity);
        $this->assertEquals(0, $coupon->fresh()->times_used);
    }
}
