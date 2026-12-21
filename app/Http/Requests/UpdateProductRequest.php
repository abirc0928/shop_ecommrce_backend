<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->existing_image_ids)) {
            $this->merge([
                'existing_image_ids' => json_decode(
                    $this->existing_image_ids,
                    true
                ) ?? [],
            ]);
        }
    }

    public function rules(): array
    {
        $product = $this->route('product');

        $productId = $product instanceof \App\Models\Product
            ? $product->id
            : $product;

        $variants = $this->input('variants', []);

        $skuRules = [];

        $discountValueRules = [
            'sometimes',
            'nullable',
            'numeric',
            'min:0',
            'required_with:discount_type',
        ];

        if ($this->input('discount_type') === 'percentage') {
            $discountValueRules[] = 'max:100';
        }

        if (is_array($variants)) {
            foreach ($variants as $index => $variant) {

                $uniqueRule = Rule::unique('product_variants', 'sku');

                if (!empty($variant['id'])) {
                    $uniqueRule->ignore($variant['id']);
                }

                $skuRules["variants.{$index}.sku"] = [
                    'required',
                    'string',
                    'max:100',
                    'distinct',
                    $uniqueRule,
                ];
            }
        }

        $rules = [
            'category_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:categories,id',
            ],

            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],

            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('products', 'slug')->ignore($productId),
            ],

            'description' => [
                'sometimes',
                'nullable',
                'string',
            ],

            'status' => [
                'sometimes',
                'boolean',
            ],
            'discount_type' => [
                'sometimes',
                'nullable',
                'in:percentage,fixed',
                'required_with:discount_value',
            ],
            'discount_value' => $discountValueRules,

            'variants' => [
                'sometimes',
                'array',
                'min:1',
            ],

            'variants.*.id' => [
                'sometimes',
                'integer',
                'distinct',
                Rule::exists('product_variants', 'id')
                    ->where('product_id', $productId),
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

            'existing_image_ids' => [
                'sometimes',
                'array',
            ],

            'existing_image_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('product_images', 'id')
                    ->where('product_id', $productId),
            ],
        ];

        return array_merge($rules, $skuRules);
    }
}
