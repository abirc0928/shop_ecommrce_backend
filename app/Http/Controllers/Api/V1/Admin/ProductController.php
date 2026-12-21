<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use App\Helpers\ApiResponseHelper;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductController extends Controller
{
    protected ProductService $productService;

    public function __construct(ProductService $productService)
    {
        $this->productService = $productService;
    }

    // Get all products
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'status' => ['sometimes', 'nullable', 'in:0,1'],
            'min_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'max_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'gte:min_price'],
            'sort' => [
                'sometimes',
                'nullable',
                Rule::in([
                    'latest',
                    'oldest',
                    'price_asc',
                    'price_desc',
                    'name_asc',
                    'name_desc',
                ]),
            ],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        try {
            $products = $this->productService->getAllProducts($filters);

            return ApiResponseHelper::success(
                ProductResource::collection($products),
                'Products retrieved successfully.'
            );

        } catch (Throwable $e) {
            report($e);

            return ApiResponseHelper::error(
                'Failed to retrieve products.',
                null,
                500
            );
        }
    }

    // Create product
    public function store(StoreProductRequest $request)
    {
        try {
            $product = $this->productService->createProduct(
                $request->validated()
            );

            return ApiResponseHelper::success(
                new ProductResource($product),
                'Product created successfully.',
                201
            );

        } catch (ValidationException $e) {

            return ApiResponseHelper::error(
                'Validation failed',
                $e->errors(),
                422
            );

        } catch (QueryException $e) {

            report($e);

            if ($e->getCode() === '23000') {
                return ApiResponseHelper::error(
                    'Duplicate data found. Please check SKU or slug.',
                    null,
                    422
                );
            }

            return ApiResponseHelper::error(
                'Database error occurred while creating product.',
                null,
                500
            );

        } catch (Throwable $e) {

            report($e);

            return ApiResponseHelper::error(
                'Failed to create product.',
                null,
                500
            );
        }
    }

    // Get single product
    public function show(Product $product)
    {
        try {
            $product = $this->productService->getProductById(
                $product->id
            );

            return ApiResponseHelper::success(
                new ProductResource($product),
                'Product retrieved successfully.'
            );

        } catch (Throwable $e) {

            report($e);

            return ApiResponseHelper::error(
                'Failed to retrieve product.',
                null,
                500
            );
        }
    }

    // Update product
    public function update(
        UpdateProductRequest $request,
        Product $product
    ) {
        try {
            $updatedProduct = $this->productService->updateProduct(
                $product,
                $request->validated()
            );

            return ApiResponseHelper::success(
                new ProductResource($updatedProduct),
                'Product updated successfully.'
            );

        } catch (ValidationException $e) {

            return ApiResponseHelper::error(
                'Validation failed',
                $e->errors(),
                422
            );

        } catch (QueryException $e) {

            report($e);

            if ($e->getCode() === '23000') {
                return ApiResponseHelper::error(
                    'Duplicate data found. Please check SKU or slug.',
                    null,
                    422
                );
            }

            return ApiResponseHelper::error(
                'Database error occurred while updating product.',
                null,
                500
            );

        } catch (Throwable $e) {

            report($e);

            return ApiResponseHelper::error(
                'Failed to update product.',
                null,
                500
            );
        }
    }

    // Delete product
    public function destroy(Product $product)
    {
        try {
            $deletedProduct = $this->productService->deleteProduct($product);

            return ApiResponseHelper::success(
                $deletedProduct,
                'Product deleted successfully.'
            );

        } catch (Throwable $e) {

            report($e);

            return ApiResponseHelper::error(
                'Failed to delete product.',
                null,
                500
            );
        }
    }
}
