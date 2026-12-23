<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Cart;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CouponService
{
    /**
     * Get all coupons with filters and pagination.
     */
    public function getAllCoupons(array $filters = []): LengthAwarePaginator
    {
        // Automatically update expired coupons.
        $this->updateExpiredCoupons();

        $query = Coupon::query();

        if (!empty($filters['search'])) {
            $query->where('code', 'like', '%' . $filters['search'] . '%');
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['discount_type'])) {
            $query->where('discount_type', $filters['discount_type']);
        }

        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDirection = strtolower($filters['sort_direction'] ?? 'desc');

        $allowedSortColumns = [
            'code',
            'discount_value',
            'created_at',
            'expires_at',
        ];

        if (!in_array($sortBy, $allowedSortColumns, true)) {
            $sortBy = 'created_at';
        }

        $sortDirection = $sortDirection === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) ($filters['per_page'] ?? 10), 1), 100);

        return $query
            ->orderBy($sortBy, $sortDirection)
            ->paginate($perPage);
    }

    /**
     * Get single coupon.
     */
    public function getCouponById(int $id): Coupon
    {
        $this->updateExpiredCoupons();

        return Coupon::findOrFail($id);
    }

    /**
     * Create coupon.
     */
    public function createCoupon(array $data): Coupon
    {
        $this->validateCouponBusinessRules($data);

        return Coupon::create($data);
    }

    /**
     * Update coupon.
     */
    public function updateCoupon(Coupon $coupon, array $data): Coupon
    {
        $mergedData = array_merge(
            $coupon->only([
                'discount_type',
                'discount_value',
                'maximum_discount',
                'starts_at',
                'expires_at',
            ]),
            $data
        );

        $this->validateCouponBusinessRules($mergedData);

        $coupon->update($data);

        return $coupon->refresh();
    }

    /**
     * Delete coupon.
     */
    public function deleteCoupon(Coupon $coupon): void
    {
        $coupon->delete();
    }

    /**
     * Automatically change expired coupon status from 1 to 2.
     */
    private function updateExpiredCoupons(): void
    {
        Coupon::where('status', 1)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update([
                'status' => 2,
            ]);
    }

    /**
     * Validate coupon business rules.
     */
    private function validateCouponBusinessRules(array $data): void
    {
        if (
            ($data['discount_type'] ?? null) === 'percentage' &&
            ($data['discount_value'] ?? 0) > 100
        ) {
            throw ValidationException::withMessages([
                'discount_value' => 'Percentage discount cannot exceed 100%.',
            ]);
        }

        if (
            ($data['discount_type'] ?? null) === 'fixed' &&
            !empty($data['maximum_discount'])
        ) {
            throw ValidationException::withMessages([
                'maximum_discount' => 'Maximum discount is only applicable for percentage coupons.',
            ]);
        }
    }

    /**
     * Apply coupon to customer cart.
     */
    public function applyCoupon(int $userId, string $code): array
    {
        // Step 1: Update expired coupons.
        $this->updateExpiredCoupons();

        return DB::transaction(function () use ($userId, $code) {

            // Step 2: Get customer cart with related data.
            $cart = Cart::with([
                'items.productVariant.product',
                'coupon',
            ])
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            // Step 3: Check cart availability.
            if (!$cart || $cart->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'coupon' => 'Your cart is empty.',
                ]);
            }

            // Step 4: Find coupon.
            $coupon = Coupon::where('code', strtoupper(trim($code)))
                ->lockForUpdate()
                ->first();

            if (!$coupon || (int) $coupon->status !== 1) {
                throw ValidationException::withMessages([
                    'coupon' => 'Invalid or inactive coupon code.',
                ]);
            }

            // Step 5: Check coupon availability dates.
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

            // Step 6: Calculate subtotal after product discounts.
            $subtotal = 0;

            foreach ($cart->items as $item) {

                $variant = $item->productVariant;
                $product = $variant->product;

                // Get original variant price.
                $price = (float) $variant->price;

                // Apply product percentage discount.
                if ($product->discount_type === 'percentage') {
                    $price -= $price * (float) $product->discount_value / 100;
                }

                // Apply product fixed discount.
                elseif ($product->discount_type === 'fixed') {
                    $price -= (float) $product->discount_value;
                }

                // Prevent negative product price.
                $price = max(0, round($price, 2));

                // Calculate item total and add to subtotal.
                $subtotal += $price * $item->quantity;
            }

            $subtotal = round($subtotal, 2);

            // Step 7: Check minimum order amount.
            if ($subtotal < (float) $coupon->minimum_order_amount) {
                throw ValidationException::withMessages([
                    'coupon' => 'Minimum order amount is not reached.',
                ]);
            }

            // Step 8: Calculate coupon discount.
            $discount = 0;

            if ($coupon->discount_type === 'percentage') {

                $discount = $subtotal *
                    (float) $coupon->discount_value / 100;

                // Apply maximum discount limit.
                if ($coupon->maximum_discount !== null) {
                    $discount = min(
                        $discount,
                        (float) $coupon->maximum_discount
                    );
                }

            } else {
                // Fixed coupon discount.
                $discount = (float) $coupon->discount_value;
            }

            // Discount cannot exceed subtotal.
            $discount = round(min($discount, $subtotal), 2);

            // Step 9: Calculate final total.
            $deliveryFee = 15;

            $total = round(
                max(0, $subtotal - $discount + $deliveryFee),
                2
            );

            // Step 10: Attach coupon to customer cart.
            $cart->update([
                'coupon_id' => $coupon->id,
            ]);

            // Step 11: Return calculation summary.
            return [
                'coupon' => $coupon,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'delivery_fee' => $deliveryFee,
                'total' => $total,
            ];
        });
    }
    /**
     * Remove applied coupon from cart.
     */
    public function removeCoupon(int $userId): void
    {
        $cart = Cart::where('user_id', $userId)->first();

        if (!$cart) {
            throw ValidationException::withMessages([
                'coupon' => 'Cart not found.',
            ]);
        }

        $cart->update([
            'coupon_id' => null,
        ]);
    }
}
