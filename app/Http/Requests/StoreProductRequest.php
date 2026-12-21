<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $discountValueRules = [
            'nullable',
            'numeric',
            'min:0',
            'required_with:discount_type',
        ];

        if ($this->input('discount_type') === 'percentage') {
            $discountValueRules[] = 'max:100';
        }

        return [
            'category_id' => [
                'nullable',
                'integer',
                'exists:categories,id',
            ],

            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'slug' => [
                'required',
                'string',
                'max:255',
                'alpha_dash',
                'unique:products,slug',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'status' => [
                'sometimes',
                'boolean',
            ],

            'discount_type' => [
                'nullable',
                'in:percentage,fixed',
                'required_with:discount_value',
            ],

            // Discount value validation
            'discount_value' => $discountValueRules,

            'variants' => [
                'required',
                'array',
                'min:1',
            ],

            'variants.*.size' => [
                'nullable',
                'string',
                'max:50',
            ],

            'variants.*.color' => [
                'nullable',
                'string',
                'max:50',
            ],

            'variants.*.sku' => [
                'required',
                'string',
                'max:100',
                'distinct',
                'unique:product_variants,sku',
            ],

            'variants.*.price' => [
                'required',
                'numeric',
                'min:0',
            ],

            'variants.*.stock' => [
                'required',
                'integer',
                'min:0',
            ],

            'images' => [
                'sometimes',
                'array',
                'max:5',
            ],

            'images.*' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],
        ];
    }
}
