<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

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
        $this->validateDiscount($data);
        try {
            return DB::transaction(function () use ($data, &$uploadedImages) {

                $product = Product::create([
                    'category_id' => $data['category_id'] ?? null,
                    'name' => $data['name'],
                    'slug' => $data['slug'],
                    'description' => $data['description'] ?? null,
                    'status' => $data['status'] ?? true,
                    'discount_type' => $data['discount_type'] ?? null,
                    'discount_value' => $data['discount_value'] ?? null,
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
        $this->validateDiscount($data, $product);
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
                        'discount_type',
                        'discount_value',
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

    private function validateDiscount(array $data, ?Product $product = null): void
    {
        // Distinguish between missing fields and explicitly null fields
        $type = array_key_exists('discount_type', $data)
            ? $data['discount_type']
            : $product?->discount_type;

        $value = array_key_exists('discount_value', $data)
            ? $data['discount_value']
            : $product?->discount_value;

        // No discount
        if ($type === null && $value === null) {
            return;
        }

        // Both fields are required together
        if ($type === null || $value === null) {
            throw ValidationException::withMessages([
                'discount_value' => 'Discount type and value are both required.',
            ]);
        }

        // Percentage must not exceed 100
        if ($type === 'percentage' && $value > 100) {
            throw ValidationException::withMessages([
                'discount_value' => 'Percentage discount cannot exceed 100%.',
            ]);
        }

        // Get submitted variants or existing active variants
        $variants = array_key_exists('variants', $data)
            ? collect($data['variants'])
            : ($product
                ? $product->variants()->where('status', 1)->get()
                : collect());

        $minimumPrice = $variants->min('price');

        // Fixed discount cannot exceed the cheapest active variant price
        if (
            $type === 'fixed' &&
            $minimumPrice !== null &&
            $value > $minimumPrice
        ) {
            throw ValidationException::withMessages([
                'discount_value' => 'Fixed discount cannot exceed the lowest variant price.',
            ]);
        }
    }

    // punlic product

    public function getAllPublicProducts(array $filters = [])
    {
        $query = Product::with([
            'category',
            'variants' => function ($q) {
                $q->where('status', 1);
            },
            'images',
        ])->where('status', 1);

        // 1. Search
        if (!empty($filters['search'])) {
            $search = $filters['search'];

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhereHas('variants', function ($vq) use ($search) {
                        $vq->where('status', 1)
                            ->where('sku', 'like', "%{$search}%");
                    });
            });
        }

        // 2. Category filter
        if (!empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        // 3. Price filter
        if (isset($filters['min_price']) || isset($filters['max_price'])) {
            $query->whereHas('variants', function ($vq) use ($filters) {
                $vq->where('status', 1);

                if (isset($filters['min_price'])) {
                    $vq->where('price', '>=', $filters['min_price']);
                }

                if (isset($filters['max_price'])) {
                    $vq->where('price', '<=', $filters['max_price']);
                }
            });
        }

        // 4. Sorting
        $sort = $filters['sort'] ?? 'latest';

        switch ($sort) {
            case 'oldest':
                $query->oldest();
                break;

            case 'price_asc':
                $query->withMin([
                    'variants' => fn($q) => $q->where('status', 1)
                ], 'price')->orderBy('variants_min_price', 'asc');
                break;

            case 'price_desc':
                $query->withMin([
                    'variants' => fn($q) => $q->where('status', 1)
                ], 'price')->orderBy('variants_min_price', 'desc');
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

        // 5. Pagination
        $perPage = $filters['per_page'] ?? 10;

        return $query->paginate($perPage)->withQueryString();
    }


    public function getPublicProductBySlug($slug)
    {
        return Product::with([
            'category',
            'variants' => function ($query) {
                $query->where('status', 1);
            },
            'images',
        ])
            ->where('slug', $slug)
            ->where('status', 1)
            ->firstOrFail();
    }

}