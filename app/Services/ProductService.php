<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductService
{
    public function getAllProducts(array $filters = [])
    {
        $query = Product::with(['category', 'variants', 'images']);

        // 1. Search by name, slug or SKU
        if (!empty($filters['search'])) {
            $search = $filters['search'];

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhereHas('variants', function ($variantQuery) use ($search) {
                        $variantQuery->where('sku', 'like', "%{$search}%");
                    });
            });
        }

        // 2. Filter by category
        if (!empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        // 3. Filter by product status
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        // 4. Filter by minimum and maximum variant price
        if (isset($filters['min_price']) || isset($filters['max_price'])) {
            $query->whereHas('variants', function ($variantQuery) use ($filters) {

                if (isset($filters['min_price'])) {
                    $variantQuery->where('price', '>=', $filters['min_price']);
                }

                if (isset($filters['max_price'])) {
                    $variantQuery->where('price', '<=', $filters['max_price']);
                }

            });
        }

        // 5. Sorting
        $sort = $filters['sort'] ?? 'latest';

        switch ($sort) {
            case 'oldest':
                $query->oldest();
                break;

            case 'price_asc':
                $query->withMin('variants', 'price')
                    ->orderBy('variants_min_price', 'asc');
                break;

            case 'price_desc':
                $query->withMin('variants', 'price')
                    ->orderBy('variants_min_price', 'desc');
                break;

            case 'name_asc':
                $query->orderBy('name', 'asc');
                break;

            case 'name_desc':
                $query->orderBy('name', 'desc');
                break;

            default:
                $query->latest();
                break;
        }

        // 6. Pagination
        $perPage = $filters['per_page'] ?? 10;

        return $query->paginate($perPage)->withQueryString();
    }

    public function getProductById($id)
    {
        return Product::with([
            'category',
            'variants',
            'images',
        ])->findOrFail($id);
    }


    public function createProduct(array $data)
    {
        $uploadedImages = [];

        try {
            return DB::transaction(function () use ($data, &$uploadedImages) {

                $product = Product::create([
                    'category_id' => $data['category_id'] ?? null,
                    'name' => $data['name'],
                    'slug' => $data['slug'],
                    'description' => $data['description'] ?? null,
                    'status' => $data['status'] ?? true,
                ]);

                $product->variants()->createMany($data['variants']);

                // Upload product images
                if (!empty($data['images'])) {

                    foreach ($data['images'] as $index => $image) {

                        $imagePath = $image->store('products', 'public');

                        if (!$imagePath) {
                            throw new \RuntimeException('Image upload failed.');
                        }

                        $uploadedImages[] = $imagePath;

                        $product->images()->create([
                            'image' => $imagePath,
                            'is_primary' => $index === 0,
                        ]);
                    }
                }

                return $product->load([
                    'category',
                    'variants',
                    'images',
                ]);
            });

        } catch (\Throwable $e) {

            // Remove uploaded files if database transaction fails
            if (!empty($uploadedImages)) {
                Storage::disk('public')->delete($uploadedImages);
            }

            throw $e;
        }
    }




    public function updateProduct(Product $product, array $data)
    {
        $uploadedImages = [];
        $oldImagePaths = [];

        try {

            $updatedProduct = DB::transaction(function () use ($product, $data, &$uploadedImages, &$oldImagePaths) {

                // Update product information
                $product->update(
                    Arr::only($data, [
                        'category_id',
                        'name',
                        'slug',
                        'description',
                        'status',
                    ])
                );

                // Update variants
                if (isset($data['variants'])) {
                    $this->syncVariants($product, $data['variants']);
                }

                // Manage existing images
                if (array_key_exists('existing_image_ids', $data)) {

                    // Get all existing product images
                    $existingImages = $product->images()->get();

                    // IDs of images that should be kept
                    $keepImageIds = array_map(
                        'intval',
                        $data['existing_image_ids'] ?? []
                    );

                    // Find images that should be removed
                    $removedImages = $existingImages->reject(
                        fn($image) => in_array(
                            $image->id,
                            $keepImageIds,
                            true
                        )
                    );

                    // Collect paths of removed images
                    $oldImagePaths = $removedImages
                        ->pluck('image')
                        ->toArray();

                    // Delete only removed image records
                    if ($removedImages->isNotEmpty()) {
                        $product->images()
                            ->whereIn('id', $removedImages->pluck('id'))
                            ->delete();
                    }

                    // Ensure one remaining image is primary
                    $remainingImages = $product->images()->get();

                    if (
                        $remainingImages->isNotEmpty() &&
                        !$remainingImages->contains('is_primary', true)
                    ) {
                        $remainingImages->first()->update([
                            'is_primary' => true,
                        ]);
                    }
                }

                // Add new images without deleting existing images
                if (!empty($data['images'])) {

                    foreach ($data['images'] as $image) {

                        $imagePath = $image->store('products', 'public');

                        if (!$imagePath) {
                            throw new \RuntimeException(
                                'Image upload failed.'
                            );
                        }

                        $uploadedImages[] = $imagePath;

                        // Check whether product already has an image
                        $hasImages = $product->images()->exists();

                        $product->images()->create([
                            'image' => $imagePath,
                            'is_primary' => !$hasImages,
                        ]);
                    }
                }

                return $product->load([
                    'category',
                    'variants',
                    'images',
                ]);
            });

            // Delete removed image files after successful transaction
            if (!empty($oldImagePaths)) {
                Storage::disk('public')->delete($oldImagePaths);
            }

            return $updatedProduct;

        } catch (\Throwable $e) {

            // Cleanup newly uploaded files if operation fails
            if (!empty($uploadedImages)) {
                Storage::disk('public')->delete($uploadedImages);
            }

            throw $e;
        }
    }


    private function syncVariants(Product $product, array $variants): void
    {
        $existingVariantIds = $product->variants()
            ->pluck('id')
            ->toArray();

        $submittedVariantIds = [];

        foreach ($variants as $variantData) {

            if (!empty($variantData['id'])) {

                $variant = $product->variants()
                    ->where('id', $variantData['id'])
                    ->firstOrFail();

                $variant->update([
                    'size' => $variantData['size'] ?? null,
                    'color' => $variantData['color'] ?? null,
                    'sku' => $variantData['sku'],
                    'price' => $variantData['price'],
                    'stock' => $variantData['stock'],
                    'status' => true,
                ]);

                $submittedVariantIds[] = $variant->id;

            } else {

                $variant = $product->variants()->create([
                    'size' => $variantData['size'] ?? null,
                    'color' => $variantData['color'] ?? null,
                    'sku' => $variantData['sku'],
                    'price' => $variantData['price'],
                    'stock' => $variantData['stock'],
                    'status' => true,
                ]);

                $submittedVariantIds[] = $variant->id;
            }
        }

        $removedVariantIds = array_diff(
            $existingVariantIds,
            $submittedVariantIds
        );

        $product->variants()
            ->whereIn('id', $removedVariantIds)
            ->update(['status' => false]);
    }

    public function deleteProduct(Product $product)
    {
        $deletedProduct = $product->load(['category', 'variants', 'images']);

        $product->delete();

        return $deletedProduct;
    }
}