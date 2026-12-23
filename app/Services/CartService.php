<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function addToCart(int $userId, array $data): CartItem
    {
        return DB::transaction(function () use ($userId, $data) {

            // Lock customer row to prevent concurrent cart creation.
            User::whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            // Find and lock existing cart.
            $cart = Cart::where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            // Create cart if it does not exist.
            if (!$cart) {
                $cart = Cart::create([
                    'user_id' => $userId,
                ]);
            }

            // Find and lock selected variant.
            $variant = ProductVariant::with('product')
                ->lockForUpdate()
                ->find($data['product_variant_id']);

            if (!$variant) {
                throw ValidationException::withMessages([
                    'product_variant_id' => 'Selected variant is unavailable.',
                ]);
            }

            // Check product and variant status.
            if (
                !$variant->status ||
                !$variant->product ||
                !$variant->product->status
            ) {
                throw ValidationException::withMessages([
                    'product_variant_id' => 'This product is currently unavailable.',
                ]);
            }

            // Find existing cart item.
            $cartItem = CartItem::where('cart_id', $cart->id)
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            // Calculate final quantity.
            $newQuantity = ($cartItem?->quantity ?? 0) + $data['quantity'];

            // Check available stock.
            if ($newQuantity > $variant->stock) {
                throw ValidationException::withMessages([
                    'quantity' => "Only {$variant->stock} items are available.",
                ]);
            }

            // Create or update cart item.
            if ($cartItem) {
                $cartItem->update([
                    'quantity' => $newQuantity,
                ]);
            } else {
                $cartItem = CartItem::create([
                    'cart_id' => $cart->id,
                    'product_variant_id' => $variant->id,
                    'quantity' => $newQuantity,
                ]);
            }

            return $cartItem->load('productVariant.product');
        });
    }

    public function viewCartItem(int $userId)
    {
        $cart = Cart::where('user_id', $userId)
            ->with([
                'coupon',
                'items.productVariant.product.category',
                'items.productVariant.product.images',
            ])
            ->first();

        if (!$cart) {
            return null;
        }

        // Calculate subtotal after product discounts.
        $subtotal = $cart->items->sum(function ($item) {

            $variant = $item->productVariant;
            $product = $variant->product;

            $unitPrice = (float) $variant->price;

            if ($product->discount_type === 'percentage') {
                $discount = $unitPrice *
                    ((float) $product->discount_value / 100);

                $unitPrice -= $discount;
            } elseif ($product->discount_type === 'fixed') {
                $unitPrice -= (float) $product->discount_value;
            }

            $unitPrice = max(0, round($unitPrice, 2));

            $item->setAttribute('unit_price', $unitPrice);

            $item->setAttribute(
                'line_total',
                round($unitPrice * $item->quantity, 2)
            );

            return $unitPrice * $item->quantity;
        });

        $subtotal = round($subtotal, 2);

        // Calculate coupon discount.
        $couponDiscount = 0;

        if ($cart->coupon) {

            $coupon = $cart->coupon;
            $now = now();

            $isEligible =
                $coupon->status &&
                (!$coupon->starts_at || $now->gte($coupon->starts_at)) &&
                (!$coupon->expires_at || $now->lte($coupon->expires_at)) &&
                $subtotal >= (float) $coupon->minimum_order_amount;

            if ($isEligible) {
                $couponDiscount = $this->calculateCouponDiscount(
                    $coupon,
                    $subtotal
                );
            } else {
                // Remove coupon if it is no longer eligible.
                $cart->update([
                    'coupon_id' => null,
                ]);

                $cart->setRelation('coupon', null);
            }
        }

        // Calculate delivery fee.
        $deliveryFee = $cart->items->isNotEmpty() ? 15 : 0;

        // Calculate final payable amount.
        $total = max(
            0,
            round($subtotal - $couponDiscount + $deliveryFee, 2)
        );

        // Attach summary to cart response.
        $cart->setAttribute('summary', [
            'subtotal' => $subtotal,
            'coupon_discount' => $couponDiscount,
            'delivery_fee' => $deliveryFee,
            'total' => $total,
        ]);

        return $cart;
    }

    private function calculateCouponDiscount(
        $coupon,
        float $subtotal
    ): float {

        if (!$coupon->status) {
            return 0;
        }

        $now = now();

        if (
            $coupon->starts_at &&
            $now->lt($coupon->starts_at)
        ) {
            return 0;
        }

        if (
            $coupon->expires_at &&
            $now->gt($coupon->expires_at)
        ) {
            return 0;
        }

        if ($subtotal < (float) $coupon->minimum_order_amount) {
            return 0;
        }

        if ($coupon->discount_type === 'percentage') {

            $discount = $subtotal *
                ((float) $coupon->discount_value / 100);

            if ($coupon->maximum_discount !== null) {
                $discount = min(
                    $discount,
                    (float) $coupon->maximum_discount
                );
            }

        } else {
            $discount = (float) $coupon->discount_value;
        }

        return round(min($discount, $subtotal), 2);
    }

    public function updateCartItem(
        int $userId,
        int $itemId,
        array $data
    ): CartItem {

        return DB::transaction(function () use ($userId, $itemId, $data) {

            // Lock customer's cart.
            $cart = Cart::where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if (!$cart) {
                throw ValidationException::withMessages([
                    'cart' => 'Your cart is empty.',
                ]);
            }

            // Find and lock cart item.
            $cartItem = CartItem::where('cart_id', $cart->id)
                ->whereKey($itemId)
                ->lockForUpdate()
                ->first();

            if (!$cartItem) {
                throw ValidationException::withMessages([
                    'cart_item' => 'Cart item not found.',
                ]);
            }

            // Find and lock product variant.
            $variant = ProductVariant::with('product')
                ->lockForUpdate()
                ->find($cartItem->product_variant_id);

            if (
                !$variant ||
                !$variant->status ||
                !$variant->product ||
                !$variant->product->status
            ) {
                throw ValidationException::withMessages([
                    'product_variant_id' => 'This product is currently unavailable.',
                ]);
            }

            $quantity = $data['quantity'];

            // Check available stock.
            if ($quantity > $variant->stock) {
                throw ValidationException::withMessages([
                    'quantity' => "Only {$variant->stock} items are available.",
                ]);
            }

            $cartItem->update([
                'quantity' => $quantity,
            ]);

            return $cartItem->load('productVariant.product');
        });
    }

    public function removeCartItem(int $userId, int $itemId): void
    {
        DB::transaction(function () use ($userId, $itemId) {

            // Lock customer's cart.
            $cart = Cart::where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if (!$cart) {
                throw ValidationException::withMessages([
                    'cart' => 'Cart not found.',
                ]);
            }

            // Find and lock cart item.
            $cartItem = CartItem::where('cart_id', $cart->id)
                ->whereKey($itemId)
                ->lockForUpdate()
                ->first();

            if (!$cartItem) {
                throw ValidationException::withMessages([
                    'cart_item' => 'Cart item not found.',
                ]);
            }

            $cartItem->delete();
        });
    }
}
