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

            // Lock the customer row to prevent concurrent cart creation.
            User::whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            // Find or create customer's cart.
            $cart = Cart::firstOrCreate([
                'user_id' => $userId,
            ]);

            // Find and lock the selected variant.
            $variant = ProductVariant::with('product')
                ->lockForUpdate()
                ->find($data['product_variant_id']);

            if (!$variant) {
                throw ValidationException::withMessages([
                    'product_variant_id' => 'Selected variant is unavailable.',
                ]);
            }

            // Check product and variant status.
            if (!$variant->status || !$variant->product || !$variant->product->status) {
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
                'items.productVariant.product.category',
                'items.productVariant.product.images',
            ])
            ->first();

        return $cart;
    }

    public function updateCartItem(
        int $userId,
        int $itemId,
        array $data
    ): CartItem {

        return DB::transaction(function () use ($userId, $itemId, $data) {

            $cart = Cart::where('user_id', $userId)
                ->first();

            if (!$cart) {
                throw ValidationException::withMessages([
                    'cart' => 'Your cart is empty.',
                ]);
            }

            $cartItem = CartItem::where('cart_id', $cart->id)
                ->whereKey($itemId)
                ->lockForUpdate()
                ->first();

            if (!$cartItem) {
                throw ValidationException::withMessages([
                    'cart_item' => 'Cart item not found.',
                ]);
            }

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
        $cart = Cart::where('user_id', $userId)->first();

        if (!$cart) {
            throw ValidationException::withMessages([
                'cart' => 'Your cart is empty.',
            ]);
        }

        $cartItem = CartItem::where('cart_id', $cart->id)
            ->whereKey($itemId)
            ->first();

        if (!$cartItem) {
            throw ValidationException::withMessages([
                'cart_item' => 'Cart item not found.',
            ]);
        }

        $cartItem->delete();
    }
}
