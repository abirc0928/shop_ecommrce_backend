<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Admin\CategoryController;
use App\Http\Controllers\Api\V1\Admin\CouponController;
use App\Http\Controllers\Api\V1\Admin\ProductController;
use App\Http\Controllers\Api\V1\PublicApi\CartController;
use App\Http\Controllers\Api\V1\PublicApi\CheckoutController;
use App\Http\Controllers\Api\V1\PublicApi\PublicCategoryController;
use App\Http\Controllers\Api\V1\PublicApi\PublicProductController;
use Illuminate\Support\Facades\Route;

// ========================================
// Authentication Routes
// ========================================

Route::prefix('v1/auth')->group(function () {

    // Public routes
    Route::middleware('throttle:100,1')->group(function () {

        Route::post('/login', [AuthController::class, 'login'])
            ->name('login');

        Route::post('/register', [AuthController::class, 'register'])
            ->name('register');

    });

    // Protected routes
    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/logout', [AuthController::class, 'logout'])
            ->name('logout');

        Route::get('/me', function (\Illuminate\Http\Request $request) {

            $user = $request->user();

            return response()->json([
                'status' => true,
                'message' => 'User information retrieved successfully',
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $user->roles()->pluck('slug'),
                ],
            ]);

        });

    });

});


// ========================================
// Admin Routes
// ========================================

Route::middleware('auth:sanctum')->group(function () {

    Route::prefix('v1/admin')
        ->middleware('admin')
        ->group(function () {

            Route::get('/dashboard', function () {

                return response()->json([
                    'status' => true,
                    'message' => 'Welcome to Admin Dashboard',
                ]);

            });

            Route::apiResource('categories', CategoryController::class);

            Route::apiResource('products', ProductController::class);

            Route::apiResource('coupons', CouponController::class);

        });

});


// ========================================
// Customer Routes
// ========================================

Route::middleware([
    'auth:sanctum',
    'abilities:customer:access',
])->prefix('v1')->group(function () {

    // Cart
    Route::post('/cart/items', [
        CartController::class,
        'store'
    ]);

    Route::get('/cart/items', [
        CartController::class,
        'index'
    ]);

    Route::patch('/cart/items/{item}', [
        CartController::class,
        'update'
    ]);

    Route::delete('/cart/items/{item}', [
        CartController::class,
        'destroy'
    ]);


    // Coupon
    Route::post('/cart/coupon', [
        CartController::class,
        'applyCoupon'
    ]);

    Route::delete('/cart/coupon', [
        CartController::class,
        'removeCoupon'
    ]);


    // Checkout
    Route::post('/checkout', [
        CheckoutController::class,
        'checkout'
    ]);


    // Customer Orders
    Route::get('/orders/{id}', [
        CheckoutController::class,
        'show'
    ]);

});


// ========================================
// Public Storefront Routes
// ========================================

Route::prefix('v1/public')->group(function () {

    Route::get('/products', [
        PublicProductController::class,
        'index'
    ]);

    Route::get('/products/{slug}', [
        PublicProductController::class,
        'show'
    ]);

    Route::get('/categories', [
        PublicCategoryController::class,
        'index'
    ]);

});
