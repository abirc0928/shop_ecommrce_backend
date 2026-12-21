<?php

namespace App\Http\Controllers\Api\V1\PublicApi;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Helpers\ApiResponseHelper;
use Illuminate\Http\JsonResponse;

class PublicCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = Category::query()
            ->where('status', 1)
            ->select('id', 'name', 'parent_id')
            ->with('parent:id,name')
            ->orderBy('name')
            ->get();

        return ApiResponseHelper::success(
            $categories,
            'Categories retrieved successfully.'
        );
    }
}
