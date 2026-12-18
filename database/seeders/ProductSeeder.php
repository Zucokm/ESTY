<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Create Categories
        $shirts = Category::firstOrCreate(
            ['slug' => 'shirts'],
            [
                'name' => 'Shirts',
                'description' => 'Premium woven shirts crafted from raw organic linen and fine cotton.',
                'image_path' => '/images/lookbook_linen.png',
            ]
        );

        $trousers = Category::firstOrCreate(
            ['slug' => 'trousers'],
            [
                'name' => 'Trousers',
                'description' => 'Tailored pleated trousers and relaxed lounge pants engineered for form and ease.',
                'image_path' => '/images/lookbook_streetwear.png',
            ]
        );

        $outerwear = Category::firstOrCreate(
            ['slug' => 'outerwear'],
            [
                'name' => 'Outerwear',
                'description' => 'Heavyweight overshirts, worker jackets, and structured canvas coats.',
                'image_path' => '/images/hero_slide_2.png',
            ]
        );

        $knitwear = Category::firstOrCreate(
            ['slug' => 'knitwear'],
            [
                'name' => 'Knitwear',
                'description' => 'Soft textured organic cotton sweaters and lightweight cardigans.',
                'image_path' => '/images/hero_slide_3.png',
            ]
        );

        // 2. Create Products in Shirts
        $product1 = Product::firstOrCreate(
            ['slug' => 'linen-lounge-shirt'],
            [
                'category_id' => $shirts->id,
                'name' => 'Linen Lounge Shirt',
                'description' => 'An easy-fitting lounge shirt woven in heavyweight premium linen. Features natural shell buttons, a relaxed camp collar, and chest pocket. Designed for ultimate comfort and ventilation in warm climates.',
                'base_price' => 85.00,
                'is_active' => true,
            ]
        );

        // Variants for Linen Lounge Shirt
        $colors = ['Oatmeal', 'Sage', 'Charcoal'];
        $sizes = ['S', 'M', 'L', 'XL'];
        foreach ($colors as $color) {
            foreach ($sizes as $size) {
                ProductVariant::firstOrCreate(
                    ['sku' => "linen-lounge-shirt-" . Str::slug($color) . "-" . Str::slug($size)],
                    [
                        'product_id' => $product1->id,
                        'size' => $size,
                        'color' => $color,
                        'stock_quantity' => rand(15, 50),
                        'additional_price' => $color === 'Charcoal' ? 5.00 : 0.00,
                    ]
                );
            }
            // Add image matching the color
            ProductImage::firstOrCreate(
                [
                    'product_id' => $product1->id,
                    'color' => $color,
                ],
                [
                    'image_path' => '/images/lookbook_linen.png',
                    'is_primary' => $color === 'Oatmeal',
                ]
            );
        }

        $product2 = Product::firstOrCreate(
            ['slug' => 'studio-cotton-oxford'],
            [
                'category_id' => $shirts->id,
                'name' => 'Studio Cotton Oxford',
                'description' => 'A classic tailored button-down oxford shirt cut from structured, heavy cotton cloth. Double-needle stitch construction with a clean, contemporary silhouette.',
                'base_price' => 75.00,
                'is_active' => true,
            ]
        );

        // Variants for Oxford Shirt
        $colors = ['White', 'Navy'];
        foreach ($colors as $color) {
            foreach ($sizes as $size) {
                ProductVariant::firstOrCreate(
                    ['sku' => "studio-oxford-" . Str::slug($color) . "-" . Str::slug($size)],
                    [
                        'product_id' => $product2->id,
                        'size' => $size,
                        'color' => $color,
                        'stock_quantity' => rand(10, 30),
                        'additional_price' => 0.00,
                    ]
                );
            }
            ProductImage::firstOrCreate(
                [
                    'product_id' => $product2->id,
                    'color' => $color,
                ],
                [
                    'image_path' => '/images/hero_slide_1.png',
                    'is_primary' => $color === 'White',
                ]
            );
        }

        // 3. Create Products in Trousers
        $product3 = Product::firstOrCreate(
            ['slug' => 'pleated-linen-trousers'],
            [
                'category_id' => $trousers->id,
                'name' => 'Pleated Linen Trousers',
                'description' => 'Relaxed pleated trousers with an elasticated waistband drawcord. Woven in structured linen-cotton blend that holds form while remaining breathable.',
                'base_price' => 95.00,
                'is_active' => true,
            ]
        );

        $colors = ['Oatmeal', 'Charcoal'];
        foreach ($colors as $color) {
            foreach ($sizes as $size) {
                ProductVariant::firstOrCreate(
                    ['sku' => "pleated-trousers-" . Str::slug($color) . "-" . Str::slug($size)],
                    [
                        'product_id' => $product3->id,
                        'size' => $size,
                        'color' => $color,
                        'stock_quantity' => rand(10, 40),
                        'additional_price' => 0.00,
                    ]
                );
            }
            ProductImage::firstOrCreate(
                [
                    'product_id' => $product3->id,
                    'color' => $color,
                ],
                [
                    'image_path' => '/images/lookbook_linen.png',
                    'is_primary' => $color === 'Oatmeal',
                ]
            );
        }

        // 4. Create Products in Outerwear
        $product4 = Product::firstOrCreate(
            ['slug' => 'worker-canvas-jacket'],
            [
                'category_id' => $outerwear->id,
                'name' => 'Worker Canvas Jacket',
                'description' => 'A durable chore coat tailored in heavyweight organic cotton canvas. Triple-stitched seams, three front patch pockets, and interior chest pocket. Finished with matte black metal rivets.',
                'base_price' => 140.00,
                'is_active' => true,
            ]
        );

        $colors = ['Navy', 'Sage'];
        foreach ($colors as $color) {
            foreach ($sizes as $size) {
                ProductVariant::firstOrCreate(
                    ['sku' => "worker-jacket-" . Str::slug($color) . "-" . Str::slug($size)],
                    [
                        'product_id' => $product4->id,
                        'size' => $size,
                        'color' => $color,
                        'stock_quantity' => rand(5, 20),
                        'additional_price' => 10.00,
                    ]
                );
            }
            ProductImage::firstOrCreate(
                [
                    'product_id' => $product4->id,
                    'color' => $color,
                ],
                [
                    'image_path' => '/images/hero_slide_2.png',
                    'is_primary' => $color === 'Navy',
                ]
            );
        }

        Cache::forget('esty_active_products');
        Cache::forget('esty_all_categories');
    }
}
