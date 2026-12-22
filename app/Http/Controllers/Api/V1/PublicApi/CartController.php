<?php

namespace App\Http\Controllers\Api\V1\PublicApi;

use App\Helpers\ApiResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCartItemRequest;
use App\Http\Requests\UpdateCartItemRequest;
use App\Services\CartService;

class CartController extends Controller
{
    public function __construct(
        protected CartService $cartService
    ) {
    }

    public function index()
    {
        $cart = $this->cartService->viewCartItem(
            auth()->id()
        );

        return ApiResponseHelper::success(
            $cart,
            'Cart retrieved successfully.'
        );
    }


    public function store(StoreCartItemRequest $request)
    {
        $cartItem = $this->cartService->addToCart(
            auth()->id(),
            $request->validated()
        );

        return ApiResponseHelper::success(
            $cartItem,
            'Product added to cart successfully.'
        );
    }


    public function update(
        UpdateCartItemRequest $request,
        int $item
    ) {
        $cartItem = $this->cartService->updateCartItem(
            $request->user()->id,
            $item,
            $request->validated()
        );

        return ApiResponseHelper::success(
            $cartItem,
            'Cart item updated successfully.'
        );
    }

    public function destroy(int $item)
    {
        $this->cartService->removeCartItem(
            request()->user()->id,
            $item
        );

        return ApiResponseHelper::success(
            null,
            'Cart item removed successfully.'
        );
    }
}
