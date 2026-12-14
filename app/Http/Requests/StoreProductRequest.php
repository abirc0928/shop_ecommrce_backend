<?php

namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            //
            'category_id' => [
                'nullable',
                'integer',
                'exists:categories,id',
            ],
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                'alpha_dash',
                'unique:products,slug',
            ],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'boolean'],

            'variants' => ['required', 'array', 'min:1'],

            'variants.*.size' => ['nullable', 'string', 'max:50'],

            'variants.*.color' => ['nullable', 'string', 'max:50'],

            'variants.*.sku' => [
                'required',
                'string',
                'max:100',
                'distinct',
                'unique:product_variants,sku',
            ],

            'variants.*.price' => ['required', 'numeric', 'min:0'],

            'variants.*.stock' => ['required', 'integer', 'min:0'],

            'images' => ['sometimes', 'array', 'max:5'],

            'images.*' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],
        ];
    }
}
