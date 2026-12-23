<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim($this->code ?? '')),
        ]);
    }

    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:100',
                'alpha_dash',
                'unique:coupons,code',
            ],

            'discount_type' => [
                'required',
                Rule::in(['percentage', 'fixed']),
            ],

            'discount_value' => [
                'required',
                'numeric',
                'gt:0',
                'max:99999999.99',
            ],

            'minimum_order_amount' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'maximum_discount' => [
                'nullable',
                'required_if:discount_type,percentage',
                'numeric',
                'gt:0',
            ],

            'usage_limit' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'per_user_limit' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'starts_at' => [
                'nullable',
                'date',
            ],

            'expires_at' => [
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
            'code.required' => 'Coupon code is required.',
            'code.unique' => 'This coupon code already exists.',
            'code.alpha_dash' => 'Coupon code can only contain letters, numbers, dashes and underscores.',

            'discount_type.required' => 'Discount type is required.',
            'discount_type.in' => 'Discount type must be percentage or fixed.',

            'discount_value.required' => 'Discount value is required.',
            'discount_value.gt' => 'Discount value must be greater than zero.',

            'maximum_discount.required_if' => 'Maximum discount is required for percentage coupons.',

            'usage_limit.min' => 'Usage limit must be at least 1.',
            'per_user_limit.min' => 'Per user limit must be at least 1.',

            'expires_at.after' => 'Expiry date must be after the start date.',
        ];
    }
}