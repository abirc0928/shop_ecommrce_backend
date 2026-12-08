<?php

namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $categoryId = $this->route('category');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],

            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('categories', 'slug')->ignore($categoryId),
            ],

            'parent_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:categories,id',
            ],

            'description' => ['sometimes', 'nullable', 'string'],

            'image' => [
                'sometimes',
                'nullable',
                'image',
                'mimes:jpeg,png,jpg,webp',
                'max:2048',
            ],

            'status' => ['sometimes', 'boolean'],
            'remove_image' => ['sometimes', 'boolean'],
        ];
    }
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {

            if ($validator->errors()->has('parent_id')) {
                return;
            }

            if (!$this->has('parent_id') || $this->input('parent_id') === null) {
                return;
            }

            $category = $this->route('category');
            $parent = Category::find($this->input('parent_id'));

            while ($parent) {

                if ($parent->id === $category->id) {
                    $validator->errors()->add(
                        'parent_id',
                        'A category cannot be assigned to itself or its descendants.'
                    );

                    return;
                }

                $parent = $parent->parent;
            }
        });
    }
}