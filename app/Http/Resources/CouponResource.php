<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CouponResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,

            'code' => $this->code,

            'discount_type' => $this->discount_type,
            'discount_value' => (float) $this->discount_value,

            'minimum_order_amount' => (float) $this->minimum_order_amount,
            'maximum_discount' => $this->maximum_discount !== null
                ? (float) $this->maximum_discount
                : null,

            'usage_limit' => $this->usage_limit,
            'per_user_limit' => $this->per_user_limit,

            'starts_at' => $this->starts_at?->toISOString(),
            'expires_at' => $this->expires_at?->toISOString(),

            'status' => (int) $this->status,

            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
