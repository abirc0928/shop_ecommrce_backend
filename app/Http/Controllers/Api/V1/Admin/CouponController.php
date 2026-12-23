<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCouponRequest;
use App\Http\Requests\UpdateCouponRequest;
use App\Http\Resources\CouponResource;
use App\Models\Coupon;
use App\Services\CouponService;
use Illuminate\Http\Request;
use App\Helpers\ApiResponseHelper;

class CouponController extends Controller
{
    public function __construct(
        private CouponService $couponService
    ) {}

    /**
     * Display all coupons.
     */
    public function index(Request $request)
    {
        $coupons = $this->couponService->getAllCoupons(
            $request->only([
                'search',
                'status',
                'discount_type',
                'sort_by',
                'sort_direction',
                'per_page',
            ])
        );

        return ApiResponseHelper::success(
            CouponResource::collection($coupons),
            'Coupons retrieved successfully.'
        );
    }

    /**
     * Store a newly created coupon.
     */
    public function store(StoreCouponRequest $request)
    {
        $coupon = $this->couponService->createCoupon(
            $request->validated()
        );

        return ApiResponseHelper::success(
            new CouponResource($coupon),
            'Coupon created successfully.'
        );
    }

    /**
     * Display the specified coupon.
     */
    public function show(Coupon $coupon)
    {
        return ApiResponseHelper::success(
            new CouponResource($coupon),
            'Coupon retrieved successfully.'
        );
    }

    /**
     * Update the specified coupon.
     */
    public function update(
        UpdateCouponRequest $request,
        Coupon $coupon
    ) {
        $coupon = $this->couponService->updateCoupon(
            $coupon,
            $request->validated()
        );

        return ApiResponseHelper::success(
            new CouponResource($coupon),
            'Coupon updated successfully.'
        );
    }

    /**
     * Remove the specified coupon.
     */
    public function destroy(Coupon $coupon)
    {
        $this->couponService->deleteCoupon($coupon);

        return ApiResponseHelper::success(
            null,
            'Coupon deleted successfully.'
        );
    }
}