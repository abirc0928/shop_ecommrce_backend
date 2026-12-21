<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'status' => $this->status,

            // Discount Information
            'discount_type' => $this->discount_type,
            'discount_value' => $this->discount_value,

            'category' => $this->whenLoaded('category', function () {
                return [
                    'id' => $this->category->id,
                    'name' => $this->category->name,
                ];
            }),

            // Product Variants
            'variants' => $this->whenLoaded('variants', function () {
                return $this->variants->map(function ($variant) {

                    $originalPrice = (float) $variant->price;

                    $discountAmount = 0;

                    if (
                        $this->discount_type &&
                        $this->discount_value !== null
                    ) {
                        if ($this->discount_type === 'percentage') {
                            $discountAmount = round(
                                $originalPrice * (float) $this->discount_value / 100,
                                2
                            );
                        } elseif ($this->discount_type === 'fixed') {
                            $discountAmount = (float) $this->discount_value;
                        }
                    }

                    $discountedPrice = max(
                        0,
                        round($originalPrice - $discountAmount, 2)
                    );

                    return [
                        'id' => $variant->id,
                        'size' => $variant->size,
                        'color' => $variant->color,
                        'sku' => $variant->sku,
                        'price' => $originalPrice,
                        'discount_amount' => $discountAmount,
                        'discounted_price' => $discountedPrice,
                        'has_discount' => $discountAmount > 0,
                        'stock' => $variant->stock,
                        'status' => $variant->status,
                    ];
                });
            }),

            // Product Images
            'images' => $this->whenLoaded('images', function () {
                return $this->images->map(function ($image) {
                    return [
                        'id' => $image->id,
                        'image' => $image->image,
                        'is_primary' => $image->is_primary,
                    ];
                });
            }),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
