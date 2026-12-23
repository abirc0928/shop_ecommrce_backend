<?php

namespace App\Http\Controllers\Api\V1\PublicApi;

use App\Helpers\ApiResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCartItemRequest;
use App\Http\Requests\UpdateCartItemRequest;
use App\Services\CartService;
use App\Http\Requests\Api\V1\Cart\ApplyCouponRequest;
use App\Services\CouponService;
use Illuminate\Http\Request;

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
    public function applyCoupon(
        ApplyCouponRequest $request,
        CouponService $couponService
    ) {
        $result = $couponService->applyCoupon(
            $request->user()->id,
            $request->validated()['code']
        );

        return response()->json([
            'status' => true,
            'message' => 'Coupon applied successfully.',
            'data' => $result,
        ]);
    }

    public function removeCoupon(
        Request $request,
        CouponService $couponService
    ) {
        $couponService->removeCoupon($request->user()->id);

        return response()->json([
            'status' => true,
            'message' => 'Coupon removed successfully.',
            'data' => null,
        ]);
    }
}
