<?php

namespace App\Http\Controllers\Api\V1\PublicApi;

use App\Helpers\ApiResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\PublicProductResource;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class PublicProductController extends Controller
{
    protected ProductService $productService;

    public function __construct(ProductService $productService)
    {
        $this->productService = $productService;
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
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
            $products = $this->productService->getAllPublicProducts($filters);

            return ApiResponseHelper::success(
                PublicProductResource::collection($products),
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


    public function show(string $slug)
    {
        try {
            $product = $this->productService->getPublicProductBySlug($slug);

            return ApiResponseHelper::success(
                new PublicProductResource($product),
                'Product retrieved successfully.'
            );

        } catch (ModelNotFoundException $e) {

            return ApiResponseHelper::error(
                'Product not found.',
                null,
                404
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

}
