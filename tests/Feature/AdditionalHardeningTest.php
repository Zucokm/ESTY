<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdditionalHardeningTest extends TestCase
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
            'name' => 'Knitwear',
            'slug' => 'knitwear-' . uniqid(),
            'description' => 'Test category',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Cotton Sweater',
            'slug' => 'cotton-sweater-' . uniqid(),
            'description' => 'Soft sweater',
            'base_price' => 90.00,
            'is_active' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'size' => 'M',
            'color' => 'Cream',
            'stock_quantity' => $stock,
            'sku' => 'SWEATER-' . uniqid(),
            'additional_price' => 0,
        ]);

        return [$product, $variant];
    }

    public function test_completing_return_on_already_refunded_order_does_not_double_restore_stock(): void
    {
        $admin = $this->createAdmin();
        $customer = User::factory()->create();
        [$product, $variant] = $this->createProductWithVariant(stock: 5);

        $coupon = Coupon::create([
            'code' => 'RET10',
            'type' => 'fixed',
            'value' => 10,
            'max_uses' => 10,
            'times_used' => 1,
            'is_active' => true,
        ]);

        $order = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 170,
            'discount_amount' => 10,
            'coupon_id' => $coupon->id,
            'status' => 'cancelled', // already restored once
            'shipping_address' => 'Test St',
            'township' => 'Bahan',
            'phone' => '09123456789',
            'payment_method' => 'cod',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'quantity' => 2,
            'price' => 90.00,
        ]);

        $returnRequest = ReturnRequest::create([
            'order_id' => $order->id,
            'user_id' => $customer->id,
            'reason' => 'Wrong size',
            'description' => 'Need refund',
            'status' => 'approved',
        ]);

        $this->actingAs($admin)->put(route('admin.returns.status', $returnRequest->id), [
            'status' => 'completed',
        ])->assertSessionHasNoErrors();

        $this->assertEquals('refunded', $order->fresh()->status);
        $this->assertEquals('completed', $returnRequest->fresh()->status);
        $this->assertEquals(5, $variant->fresh()->stock_quantity);
        $this->assertEquals(1, $coupon->fresh()->times_used);
    }

    public function test_unapproved_reviews_are_hidden_from_product_page(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        [$product] = $this->createProductWithVariant();

        Review::create([
            'product_id' => $product->id,
            'user_id' => $user1->id,
            'rating' => 5,
            'comment' => 'Great!',
            'is_approved' => true,
        ]);

        Review::create([
            'product_id' => $product->id,
            'user_id' => $user2->id,
            'rating' => 1,
            'comment' => 'Pending spam review',
            'is_approved' => false,
        ]);

        $response = $this->get(route('products.show', $product->slug));
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Products/Show')
            ->where('product.reviews_count', 1)
            ->where('product.average_rating', 5)
        );
    }

    public function test_homepage_does_not_expose_laravel_or_php_versions(): void
    {
        $response = $this->get(route('home'));
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Welcome')
            ->missing('laravelVersion')
            ->missing('phpVersion')
        );
    }

    public function test_csv_export_sanitizes_formula_injection_and_uses_esty_prefix(): void
    {
        $admin = $this->createAdmin();
        $customer = User::factory()->create([
            'name' => '=CMD|"/C calc"!A0',
        ]);

        $order = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 100,
            'status' => 'pending',
            'shipping_address' => '+123 Street',
            'township' => 'Hlaing',
            'phone' => '09111222333',
            'payment_method' => 'cod',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.reports.export'));
        $response->assertOk();

        $content = $response->streamedContent();
        $this->assertStringContainsString('ESTY-' . $order->id, $content);
        $this->assertStringContainsString("'=CMD|", $content);
        $this->assertStringContainsString("'+123 Street", $content);
    }
}
