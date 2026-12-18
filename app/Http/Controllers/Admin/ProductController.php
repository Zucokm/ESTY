<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProductController extends Controller
{
    /**
     * Display a listing of the products.
     */
    public function index()
    {
        $products = Product::with('category', 'variants', 'images')->latest()->get();
        return Inertia::render('Admin/Products/Index', [
            'products' => $products
        ]);
    }

    /**
     * Show the form for creating a new product.
     */
    public function create()
    {
        $categories = Category::all();

        // Auto-seed default categories if empty to keep demo fully functional
        if ($categories->isEmpty()) {
            $categories = collect([
                Category::create(['name' => 'Shirts', 'slug' => 'shirts', 'description' => 'Premium shirts']),
                Category::create(['name' => 'Trousers', 'slug' => 'trousers', 'description' => 'Tailored trousers']),
                Category::create(['name' => 'Outerwear', 'slug' => 'outerwear', 'description' => 'Luxury outerwear']),
                Category::create(['name' => 'Knitwear', 'slug' => 'knitwear', 'description' => 'Cozy knitwear']),
            ]);
        }

        return Inertia::render('Admin/Products/Create', [
            'categories' => $categories
        ]);
    }

    /**
     * Store a newly created product with its variants and images.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'name' => 'required|string|max:255',
            'slug' => 'required|string|unique:products,slug',
            'description' => 'nullable|string',
            'base_price' => 'required|numeric|min:0',
            'color_images' => 'nullable|array',
            'color_images.*.*' => 'image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'variants' => 'required|array|min:1',
            'variants.*.size' => 'required|string|max:50',
            'variants.*.color' => 'required|string|max:50',
            'variants.*.stock_quantity' => 'required|integer|min:0',
            'variants.*.sku' => 'nullable|string|distinct|unique:product_variants,sku',
            'variants.*.additional_price' => 'required|numeric|min:0',
        ]);

        DB::transaction(function () use ($request, $validated) {
            $product = Product::create([
                'category_id' => $validated['category_id'],
                'name' => $validated['name'],
                'slug' => Str::slug($validated['slug']),
                'description' => $validated['description'],
                'base_price' => $validated['base_price'],
                'is_active' => true,
            ]);

            foreach ($validated['variants'] as $variantData) {
                $sku = $variantData['sku'] ?: ($product->slug . '-' . Str::slug($variantData['color']) . '-' . Str::slug($variantData['size']));

                $product->variants()->create([
                    'size' => $variantData['size'],
                    'color' => $variantData['color'],
                    'stock_quantity' => $variantData['stock_quantity'],
                    'sku' => $sku,
                    'additional_price' => $variantData['additional_price'],
                ]);
            }

            if ($request->file('color_images')) {
                $isFirstImage = true;
                foreach ($request->file('color_images') as $color => $files) {
                    if (is_array($files)) {
                        foreach ($files as $file) {
                            $path = $file->store('products', 'public');
                            $product->images()->create([
                                'image_path' => '/storage/' . $path,
                                'color' => $color === 'general_unspecified' ? null : $color,
                                'is_primary' => $isFirstImage,
                            ]);
                            $isFirstImage = false;
                        }
                    }
                }
            }
        });

        Cache::forget('esty_active_products');
        return redirect()->route('admin.products.index')->with('success', 'Product, variants and images created successfully.');
    }

    /**
     * Show the form for editing the specified product.
     */
    public function edit($id)
    {
        $product = Product::with(['variants', 'images', 'category'])->findOrFail($id);
        $categories = Category::all();

        return Inertia::render('Admin/Products/Edit', [
            'product' => $product,
            'categories' => $categories
        ]);
    }

    /**
     * Update the specified product in storage.
     */
    public function update(Request $request, $id)
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'name' => 'required|string|max:255',
            'slug' => 'required|string|unique:products,slug,' . $product->id,
            'description' => 'nullable|string',
            'color_images' => 'nullable|array',
            'color_images.*.*' => 'image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'existing_image_colors' => 'nullable|array',
            'existing_image_colors.*' => 'nullable|string',
            'deleted_image_ids' => 'nullable|array',
            'deleted_image_ids.*' => 'integer',
            'base_price' => 'required|numeric|min:0',
            'variants' => 'required|array|min:1',
            'variants.*.id' => 'nullable|integer',
            'variants.*.size' => 'required|string|max:50',
            'variants.*.color' => 'required|string|max:50',
            'variants.*.stock_quantity' => 'required|integer|min:0',
            'variants.*.sku' => 'nullable|string',
            'variants.*.additional_price' => 'required|numeric|min:0',
        ]);

        DB::transaction(function () use ($request, $product, $validated) {
            $slug = Str::slug($validated['slug']);

            $product->update([
                'category_id' => $validated['category_id'],
                'name' => $validated['name'],
                'slug' => $slug,
                'description' => $validated['description'],
                'base_price' => $validated['base_price'],
            ]);

            $savedVariantIds = [];
            $seenSkus = [];

            foreach ($validated['variants'] as $variantData) {
                $sku = $variantData['sku'] ?: ($slug . '-' . Str::slug($variantData['color']) . '-' . Str::slug($variantData['size']));

                if (in_array($sku, $seenSkus, true)) {
                    throw ValidationException::withMessages([
                        'variants' => "Duplicate SKU detected in request: {$sku}."
                    ]);
                }
                $seenSkus[] = $sku;

                $existingQuery = ProductVariant::where('sku', $sku);
                if (!empty($variantData['id'])) {
                    $existingQuery->where('id', '!=', $variantData['id']);
                }
                if ($existingQuery->exists()) {
                    throw ValidationException::withMessages([
                        'variants' => "SKU '{$sku}' is already in use by another variant."
                    ]);
                }

                if (!empty($variantData['id'])) {
                    $variant = $product->variants()->findOrFail($variantData['id']);
                    $variant->update([
                        'size' => $variantData['size'],
                        'color' => $variantData['color'],
                        'stock_quantity' => $variantData['stock_quantity'],
                        'sku' => $sku,
                        'additional_price' => $variantData['additional_price'],
                    ]);
                    $savedVariantIds[] = $variant->id;
                } else {
                    $newVariant = $product->variants()->create([
                        'size' => $variantData['size'],
                        'color' => $variantData['color'],
                        'stock_quantity' => $variantData['stock_quantity'],
                        'sku' => $sku,
                        'additional_price' => $variantData['additional_price'],
                    ]);
                    $savedVariantIds[] = $newVariant->id;
                }
            }

            // Safely remove deleted variants only when not referenced by historical orders
            $variantsToRemove = $product->variants()->whereNotIn('id', $savedVariantIds)->get();
            foreach ($variantsToRemove as $variant) {
                if (OrderItem::where('variant_id', $variant->id)->exists()) {
                    throw ValidationException::withMessages([
                        'variants' => "Cannot delete variant '{$variant->sku}' because it is linked to existing orders. Set its stock to 0 instead."
                    ]);
                }
                $variant->delete();
            }

            if (!empty($validated['deleted_image_ids'])) {
                $imagesToDelete = $product->images()->whereIn('id', $validated['deleted_image_ids'])->get();
                foreach ($imagesToDelete as $img) {
                    $filePath = str_replace('/storage/', '', $img->image_path);
                    Storage::disk('public')->delete($filePath);
                    $img->delete();
                }
            }

            if (!empty($validated['existing_image_colors'])) {
                foreach ($validated['existing_image_colors'] as $imgId => $color) {
                    $product->images()->where('id', $imgId)->update([
                        'color' => $color === 'general_unspecified' ? null : $color
                    ]);
                }
            }

            if ($request->file('color_images')) {
                foreach ($request->file('color_images') as $color => $files) {
                    if (is_array($files)) {
                        foreach ($files as $index => $file) {
                            $path = $file->store('products', 'public');
                            $product->images()->create([
                                'image_path' => '/storage/' . $path,
                                'color' => $color === 'general_unspecified' ? null : $color,
                                'is_primary' => !$product->images()->where('is_primary', true)->exists() && $index === 0,
                            ]);
                        }
                    }
                }
            }
        });

        Cache::forget('esty_active_products');
        return redirect()->route('admin.products.index')->with('success', 'Product and variants updated successfully.');
    }

    /**
     * Toggle the active status of a specific product.
     */
    public function toggleStatus($id)
    {
        $product = Product::findOrFail($id);
        $product->update([
            'is_active' => !$product->is_active
        ]);

        Cache::forget('esty_active_products');
        return redirect()->back()->with('success', 'Product status toggled successfully.');
    }

    /**
     * Delete a product if it is not referenced by any existing orders.
     */
    public function destroy($id)
    {
        $product = Product::with('images')->findOrFail($id);

        if (OrderItem::where('product_id', $product->id)->exists()) {
            return redirect()->back()->withErrors([
                'product' => 'Cannot delete this product because it is linked to existing orders. Deactivate it instead.'
            ]);
        }

        DB::transaction(function () use ($product) {
            foreach ($product->images as $img) {
                $filePath = str_replace('/storage/', '', $img->image_path);
                Storage::disk('public')->delete($filePath);
            }
            $product->delete();
        });

        Cache::forget('esty_active_products');
        return redirect()->route('admin.products.index')->with('success', 'Product deleted successfully.');
    }
}
