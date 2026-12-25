<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function checkout(int $userId, array $data): Order
    {
        return DB::transaction(function () use ($userId, $data) {

            // Step 1: Validate payment method.
            $paymentMethod = $data['payment_method'] ?? null;

            if (!in_array($paymentMethod, ['cash_on_delivery', 'stripe'], true)) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Invalid payment method.',
                ]);
            }

            $isCod = $paymentMethod === 'cash_on_delivery';

            // Step 2: Lock customer's cart.
            $cart = Cart::where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if (!$cart) {
                throw ValidationException::withMessages([
                    'cart' => 'Your cart is empty.',
                ]);
            }

            // Step 3: Lock cart items.
            $cartItems = $cart->items()
                ->lockForUpdate()
                ->get();

            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => 'Your cart is empty.',
                ]);
            }

            // Step 4: Lock product variants.
            $variantIds = $cartItems->pluck('product_variant_id');

            $variants = ProductVariant::with('product')
                ->whereIn('id', $variantIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $subtotal = 0;
            $orderItems = [];

            // Step 5: Validate products and calculate prices.
            foreach ($cartItems as $cartItem) {

                $variant = $variants->get($cartItem->product_variant_id);

                if (!$variant || !$variant->product) {
                    throw ValidationException::withMessages([
                        'cart' => 'A product in your cart is no longer available.',
                    ]);
                }

                $product = $variant->product;

                if (!$product->status || !$variant->status) {
                    throw ValidationException::withMessages([
                        'cart' => "{$product->name} is currently unavailable.",
                    ]);
                }

                if ($variant->stock < $cartItem->quantity) {
                    throw ValidationException::withMessages([
                        'cart' => "Insufficient stock for {$product->name}.",
                    ]);
                }

                // Calculate product discount.
                $originalPrice = (float) $variant->price;
                $discountAmount = 0;

                if ($product->discount_type === 'percentage') {
                    $discountAmount = $originalPrice *
                        (float) $product->discount_value / 100;

                } elseif ($product->discount_type === 'fixed') {
                    $discountAmount = (float) $product->discount_value;
                }

                $discountAmount = round(
                    min($discountAmount, $originalPrice),
                    2
                );

                $unitPrice = round(
                    $originalPrice - $discountAmount,
                    2
                );

                $lineTotal = round(
                    $unitPrice * $cartItem->quantity,
                    2
                );

                $subtotal += $lineTotal;

                // Prepare order item snapshot.
                $orderItems[] = [
                    'product_id' => $product->id,
                    'product_variant_id' => $variant->id,
                    'product_name' => $product->name,
                    'sku' => $variant->sku,
                    'size' => $variant->size,
                    'color' => $variant->color,
                    'original_price' => $originalPrice,
                    'product_discount_amount' => $discountAmount,
                    'unit_price' => $unitPrice,
                    'quantity' => $cartItem->quantity,
                    'line_total' => $lineTotal,
                ];
            }

            $subtotal = round($subtotal, 2);

            // Step 6: Validate applied coupon.
            $couponDiscount = 0;
            $coupon = null;

            if ($cart->coupon_id) {

                $coupon = Coupon::whereKey($cart->coupon_id)
                    ->lockForUpdate()
                    ->first();

                if (!$coupon || (int) $coupon->status !== 1) {
                    throw ValidationException::withMessages([
                        'coupon' => 'Your applied coupon is no longer available.',
                    ]);
                }

                $now = now();

                if ($coupon->starts_at && $now->lt($coupon->starts_at)) {
                    throw ValidationException::withMessages([
                        'coupon' => 'This coupon is not available yet.',
                    ]);
                }

                if (
                    $coupon->expires_at &&
                    $now->greaterThanOrEqualTo($coupon->expires_at)
                ) {
                    throw ValidationException::withMessages([
                        'coupon' => 'This coupon has expired.',
                    ]);
                }

                if ($subtotal < (float) $coupon->minimum_order_amount) {
                    throw ValidationException::withMessages([
                        'coupon' => 'Minimum order amount is not reached.',
                    ]);
                }

                // Check global usage limit.
                if ($coupon->usage_limit !== null) {

                    $totalUsages = CouponUsage::where(
                        'coupon_id',
                        $coupon->id
                    )->count();

                    if ($totalUsages >= $coupon->usage_limit) {
                        throw ValidationException::withMessages([
                            'coupon' => 'This coupon usage limit has been reached.',
                        ]);
                    }
                }

                // Check per-user usage limit.
                if ($coupon->per_user_limit !== null) {

                    $userUsages = CouponUsage::where('coupon_id', $coupon->id)
                        ->where('user_id', $userId)
                        ->count();

                    if ($userUsages >= $coupon->per_user_limit) {
                        throw ValidationException::withMessages([
                            'coupon' => 'You have already used this coupon the maximum number of times.',
                        ]);
                    }
                }

                // Calculate coupon discount.
                if ($coupon->discount_type === 'percentage') {

                    $couponDiscount = $subtotal *
                        (float) $coupon->discount_value / 100;

                    if ($coupon->maximum_discount !== null) {
                        $couponDiscount = min(
                            $couponDiscount,
                            (float) $coupon->maximum_discount
                        );
                    }

                } else {
                    $couponDiscount = (float) $coupon->discount_value;
                }

                $couponDiscount = round(
                    min($couponDiscount, $subtotal),
                    2
                );
            }

            // Step 7: Calculate final amount.
            $deliveryFee = 15;

            $total = round(
                max(0, $subtotal - $couponDiscount + $deliveryFee),
                2
            );

            // Step 8: Create order according to payment method.
            $order = Order::create([
                'user_id' => $userId,
                'coupon_id' => $coupon?->id,

                'order_number' => 'ORD-' .
                    now()->format('YmdHis') . '-' .
                    Str::upper(Str::random(6)),

                'payment_method' => $paymentMethod,

                'status' => $isCod ? 'confirmed' : 'pending',
                'payment_status' => 'unpaid',

                'subtotal' => $subtotal,
                'discount_amount' => $couponDiscount,
                'delivery_fee' => $deliveryFee,
                'total' => $total,

                'shipping_name' => $data['shipping_name'],
                'shipping_email' => $data['shipping_email'],
                'shipping_phone' => $data['shipping_phone'],
                'shipping_address' => $data['shipping_address'],
                'shipping_city' => $data['shipping_city'],
                'shipping_postal_code' => $data['shipping_postal_code'] ?? null,
                'shipping_country' => $data['shipping_country'],
                'notes' => $data['notes'] ?? null,
            ]);

            // Step 9: Create order item snapshots.
            $order->items()->createMany($orderItems);

            // Step 10: COD stock decrement.
            if ($isCod) {

                foreach ($cartItems as $cartItem) {

                    $variant = $variants->get(
                        $cartItem->product_variant_id
                    );

                    $variant->decrement('stock', $cartItem->quantity);
                }
            }

            // Step 11: Record coupon usage for COD.
            if ($isCod && $coupon) {

                CouponUsage::create([
                    'coupon_id' => $coupon->id,
                    'user_id' => $userId,
                    'order_id' => $order->id,
                    'discount_amount' => $couponDiscount,
                ]);
            }

            // Step 12: Clear customer's cart.
            $cart->items()->delete();

            $cart->update([
                'coupon_id' => null,
            ]);

            return $order->load('items');
        });
    }
}
