<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => strtoupper(trim($this->code ?? '')),
            ]);
        }
    }

    public function rules(): array
    {
        $coupon = $this->route('coupon');

        $couponId = $coupon?->id ?? $coupon;

        return [
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                'alpha_dash',
                Rule::unique('coupons', 'code')->ignore($couponId),
            ],

            'discount_type' => [
                'sometimes',
                'required',
                Rule::in(['percentage', 'fixed']),
            ],

            'discount_value' => [
                'sometimes',
                'required',
                'numeric',
                'gt:0',
                'max:99999999.99',
            ],

            'minimum_order_amount' => [
                'sometimes',
                'nullable',
                'numeric',
                'min:0',
            ],

            'maximum_discount' => [
                'sometimes',
                'nullable',
                'numeric',
                'gt:0',
            ],

            'usage_limit' => [
                'sometimes',
                'nullable',
                'integer',
                'min:1',
            ],

            'per_user_limit' => [
                'sometimes',
                'nullable',
                'integer',
                'min:1',
            ],

            'starts_at' => [
                'sometimes',
                'nullable',
                'date',
            ],

            'expires_at' => [
                'sometimes',
                'nullable',
                'date',
                'after:starts_at',
            ],

            'status' => [
                'sometimes',
                'boolean',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'code.unique' => 'This coupon code already exists.',
            'discount_type.in' => 'Discount type must be percentage or fixed.',
            'discount_value.gt' => 'Discount value must be greater than zero.',
            'expires_at.after' => 'Expiry date must be after the start date.',
        ];
    }
}