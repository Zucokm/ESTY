<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeniorHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);
    }

    private function createProductWithVariant(int $stock = 5): array
    {
        $category = Category::create([
            'name' => 'Outerwear',
            'slug' => 'outerwear-' . uniqid(),
            'description' => 'Test',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Canvas Jacket',
            'slug' => 'canvas-jacket-' . uniqid(),
            'description' => 'Test jacket',
            'base_price' => 120.00,
            'is_active' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'size' => 'L',
            'color' => 'Olive',
            'stock_quantity' => $stock,
            'sku' => 'JACKET-' . uniqid(),
            'additional_price' => 0,
        ]);

        return [$product, $variant];
    }

    public function test_socialite_rejects_unsupported_provider(): void
    {
        $this->get('/auth/invalidprovider/redirect')->assertNotFound();
        $this->get('/auth/invalidprovider/callback')->assertNotFound();
    }

    public function test_admin_order_cancel_restores_stock_and_coupon_and_prevents_negative_reactivation(): void
    {
        $admin = $this->createAdmin();
        $customer = User::factory()->create();
        [$product, $variant] = $this->createProductWithVariant(stock: 2);

        $coupon = Coupon::create([
            'code' => 'VIP20',
            'type' => 'fixed',
            'value' => 20,
            'max_uses' => 10,
            'times_used' => 1,
            'is_active' => true,
        ]);

        $order = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 220,
            'discount_amount' => 20,
            'coupon_id' => $coupon->id,
            'status' => 'pending',
            'shipping_address' => 'Test Addr',
            'township' => 'Bahan',
            'phone' => '09987654321',
            'payment_method' => 'cod',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'quantity' => 2,
            'price' => 120.00,
        ]);

        // Cancel order -> restores stock (2 -> 4) and coupon (1 -> 0)
        $this->actingAs($admin)->put(route('admin.orders.updateStatus', $order->id), [
            'status' => 'cancelled',
        ])->assertSessionHasNoErrors();

        $this->assertEquals(4, $variant->fresh()->stock_quantity);
        $this->assertEquals(0, $coupon->fresh()->times_used);

        // Drain stock so reactivation should be blocked cleanly
        $variant->update(['stock_quantity' => 1]);

        $this->actingAs($admin)->put(route('admin.orders.updateStatus', $order->id), [
            'status' => 'processing',
        ])->assertSessionHasErrors('status');

        $this->assertEquals('cancelled', $order->fresh()->status);
        $this->assertEquals(1, $variant->fresh()->stock_quantity);
        $this->assertEquals(0, $coupon->fresh()->times_used);
    }

    public function test_admin_cannot_delete_variant_linked_to_existing_order(): void
    {
        $admin = $this->createAdmin();
        $customer = User::factory()->create();
        [$product, $variant] = $this->createProductWithVariant(stock: 5);

        $order = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 120,
            'status' => 'completed',
            'shipping_address' => 'Addr',
            'township' => 'Hlaing',
            'phone' => '09111222333',
            'payment_method' => 'cod',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'price' => 120.00,
        ]);

        // Attempt to replace the ordered variant with a new variant
        $response = $this->actingAs($admin)->put(route('admin.products.update', $product->id), [
            'category_id' => $product->category_id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'base_price' => $product->base_price,
            'variants' => [
                [
                    'size' => 'XL',
                    'color' => 'Navy',
                    'stock_quantity' => 3,
                    'sku' => 'NEW-SKU-' . uniqid(),
                    'additional_price' => 0,
                ],
            ],
        ]);

        $response->assertSessionHasErrors('variants');
        $this->assertDatabaseHas('product_variants', ['id' => $variant->id]);
    }
}
